<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Whole pipeline with the network faked: ingest -> disagreements -> review -> generate -> edit -> publish.
 */
class BuilderFlowTest extends TestCase
{
    use RefreshDatabase;

    private function gem(array|string $payload): array
    {
        return ['candidates' => [['content' => ['parts' => [['text' => is_array($payload) ? json_encode($payload) : $payload]]]]]];
    }

    private function fakeNetwork(): void
    {
        config(['services.gemini.key' => 'test-key']);
        Storage::fake('local');

        Http::fake([
            'generativelanguage.googleapis.com/*' => function ($req) {
                $prompt = $req->data()['contents'][0]['parts'][0]['text'];
                if (str_contains($prompt, 'Use web search')) {
                    // Two different businesses share the name: the app must ask.
                    return Http::response($this->gem(['candidates' => [
                        ['name' => 'Glow Salon', 'category' => 'Hair salon', 'address' => '12 MG Road, Pune', 'phone' => '+91 99999 11111', 'email' => null, 'website' => null, 'summary' => 'Unisex salon', 'source_urls' => ['https://example.org/a']],
                        ['name' => 'Glow Salon', 'category' => 'Beauty parlour', 'address' => '4 FC Road, Pune', 'phone' => '+91 88888 22222', 'email' => null, 'website' => null, 'summary' => null, 'source_urls' => []],
                    ]]));
                }
                if (str_contains($prompt, 'Extract facts')) {
                    $src = [];
                    preg_match_all('/=== SOURCE (\d+) \((\w+): ([^)]*)\)/', $prompt, $m, PREG_SET_ORDER);
                    foreach ($m as $x) $src[$x[2]][] = (int) $x[1];
                    $facts = [];
                    // two different phone numbers from two different sources
                    $facts[] = ['key' => 'phone', 'label' => null, 'value' => '98765 43210', 'source_id' => $src['manual'][0], 'quote' => 'Call 98765 43210'];
                    $facts[] = ['key' => 'phone', 'label' => null, 'value' => '91234 56789', 'source_id' => $src['file'][0], 'quote' => 'Phone: 91234 56789'];
                    $facts[] = ['key' => 'service', 'label' => 'Haircut', 'value' => '', 'source_id' => $src['file'][0], 'quote' => 'Haircut'];
                    $facts[] = ['key' => 'price', 'label' => 'Haircut', 'value' => '₹500', 'source_id' => $src['file'][0], 'quote' => 'Haircut ₹500'];
                    // hallucination: quote not present in source
                    $facts[] = ['key' => 'email', 'label' => null, 'value' => 'invented@glow.com', 'source_id' => $src['manual'][0], 'quote' => 'mail invented@glow.com'];
                    return Http::response($this->gem(['facts' => $facts]));
                }
                if (str_contains($prompt, 'You write website copy')) {
                    return Http::response($this->gem([
                        'theme' => 'rose',
                        'hero' => ['headline' => 'Glow Salon', 'subheadline' => 'Award-winning salon with 15 years of experience', 'cta_label' => 'Call us'],
                        'about' => ['title' => 'About', 'body' => 'A salon in Pune.'],
                        'services' => ['title' => 'Services', 'intro' => 'Our menu', 'items' => [['name' => 'Haircut', 'description' => 'A haircut.']]],
                    ]));
                }
                return Http::response(['error' => ['message' => 'unexpected prompt']], 400);
            },
            // a public-IP "site" that blocks bots, like Instagram does
            '93.184.216.35/*' => Http::response('<html><title>Login</title>Log in to continue</html>', 403),
            '*' => Http::response('', 404),
        ]);
    }

    public function test_full_flow_never_invents_and_asks_on_conflicts(): void
    {
        $this->fakeNetwork();

        // ---- create
        $res = $this->post('/projects', [
            'name' => 'Glow Salon', 'city' => 'Pune',
            'links' => 'http://93.184.216.35/glow',
            'notes' => 'Call 98765 43210 for bookings',
            'files' => [UploadedFile::fake()->createWithContent('prices.txt', "Phone: 91234 56789\nHaircut ₹500\n")],
        ])->assertRedirect();
        $p = Project::first();
        $this->assertSame(3, $p->sources()->count());

        // ---- analyze
        $this->post("/p/{$p->uuid}/analyze")->assertRedirect();
        $p->refresh();
        $this->assertSame('blocked', $p->sources()->where('type', 'url')->first()->status, 'bot-blocking site is flagged, not guessed');
        $this->assertCount(2, $p->candidates, 'same-name businesses are listed separately');
        $this->assertNull($p->selected_candidate);
        $this->assertSame('unverified', $p->facts()->where('key', 'email')->first()->status, 'quote not in source -> unverified');

        $this->get("/p/{$p->uuid}")->assertOk()->assertSee('Which business is yours?')->assertSee('Your sources disagree');

        // ---- cannot generate while ambiguity is unresolved
        $this->post("/p/{$p->uuid}/generate")->assertSessionHas('error');
        $this->assertSame(0, $p->sections()->count());

        // ---- resolve: choose "none", pick the notes phone
        $this->post("/p/{$p->uuid}/candidate", ['index' => -1]);
        $conflicts = app(\App\Services\Facts\FactService::class)->conflicts($p);
        $this->assertCount(1, $conflicts);
        $keep = $conflicts[0]['facts']->firstWhere('value', '98765 43210');
        $this->post("/p/{$p->uuid}/facts/resolve", ['ids' => $conflicts[0]['facts']->pluck('id')->all(), 'keep' => (string) $keep->id]);

        // ---- generate
        $this->post("/p/{$p->uuid}/generate")->assertSessionHasNoErrors();
        $p->refresh();
        $types = $p->sections->pluck('type')->all();
        $this->assertContains('contact', $types);
        $contact = $p->sections->firstWhere('type', 'contact')->content;
        $this->assertSame(['98765 43210'], $contact['phones'], 'only the owner-chosen phone appears');
        $this->assertSame([], $contact['emails'], 'unverified email never reaches the site');
        $this->assertSame('rose', $p->theme);

        $this->get("/p/{$p->uuid}")->assertOk()->assertSee('Live preview')->assertSee('Regenerate');
        $hero = $p->sections->firstWhere('type', 'hero');
        $this->assertNotEmpty($hero->warnings, 'invented "15 years"/"award-winning" is flagged');
        $services = $p->sections->firstWhere('type', 'services')->content;
        $this->assertSame('₹500', $services['items'][0]['price']);

        // ---- publishing blocked until the flagged claim is dealt with
        $this->post("/p/{$p->uuid}/publish")->assertSessionHas('error');
        $this->put("/p/{$p->uuid}/sections/{$hero->id}", ['f' => ['business_name' => 'Glow Salon', 'headline' => 'Glow Salon', 'subheadline' => 'Hair care in Pune', 'cta_label' => 'Call us']]);
        $this->assertEmpty($hero->fresh()->warnings);

        // ---- publish and view publicly
        $this->post("/p/{$p->uuid}/publish")->assertSessionHas('ok');
        $p->refresh();
        $this->assertSame('glow-salon-pune', $p->slug);
        $this->get('/s/glow-salon-pune')->assertOk()->assertSee('98765 43210')->assertDontSee('91234 56789')->assertDontSee('15 years');

        // draft edits don't leak until republished
        $this->put("/p/{$p->uuid}/sections/{$hero->id}", ['f' => ['business_name' => 'Glow Salon', 'headline' => 'NEW DRAFT HEADLINE', 'subheadline' => 'x', 'cta_label' => 'Call']]);
        $this->get('/s/glow-salon-pune')->assertDontSee('NEW DRAFT HEADLINE');
        $this->get("/p/{$p->uuid}/preview")->assertSee('NEW DRAFT HEADLINE');

        // unpublish
        $this->post("/p/{$p->uuid}/unpublish");
        $this->get('/s/glow-salon-pune')->assertNotFound();
    }

    public function test_section_regeneration_replaces_only_that_section(): void
    {
        $this->fakeNetwork();
        $p = Project::create(['name' => 'Glow Salon', 'city' => 'Pune']);
        $f = app(\App\Services\Facts\FactService::class);
        $f->add($p, 'business_name', null, 'Glow Salon', 'x', null, 'user', 'confirmed');
        $f->add($p, 'phone', null, '98765 43210', 'x', null, 'user', 'confirmed');
        $f->add($p, 'about', null, 'A salon in Pune.', 'x', null, 'user', 'confirmed');

        app(\App\Services\Site\SiteGenerator::class)->generateAll($p);
        $contactBefore = $p->sections()->where('type', 'contact')->first()->updated_at;
        $about = $p->sections()->where('type', 'about')->first();
        $this->post("/p/{$p->uuid}/sections/{$about->id}/regenerate", ['instruction' => 'shorter'])->assertSessionHasNoErrors()->assertSessionHas('ok');
        $this->assertEquals($contactBefore, $p->sections()->where('type', 'contact')->first()->updated_at);
    }

    public function test_grounding_guard_flags_unsupported_claims(): void
    {
        $g = new \App\Services\Site\GroundingGuard();
        $this->assertSame([], $g->check('Friendly salon in Pune. Open 9 to 6.', 'Glow Salon Pune hours 9 to 6'));
        $w = $g->check('Over 20 years of experience, the best salon. Email hi@x.com', 'Glow Salon');
        $this->assertGreaterThanOrEqual(3, count($w));
    }

    public function test_url_fetcher_refuses_private_addresses(): void
    {
        Http::fake();
        $p = Project::create(['name' => 'A', 'city' => 'B']);
        $s = $p->sources()->create(['type' => 'url', 'label' => 'x', 'url' => 'http://127.0.0.1/admin']);
        app(\App\Services\Ingest\UrlFetcher::class)->fetch($s);
        $this->assertSame('failed', $s->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_phone_conflict_ignores_formatting_differences(): void
    {
        $p = Project::create(['name' => 'A', 'city' => 'B']);
        $f = app(\App\Services\Facts\FactService::class);
        $f->add($p, 'phone', null, '+91 98765-43210', 'q', null);
        $f->add($p, 'phone', null, '098765 43210', 'q', null);
        $this->assertCount(1, $p->facts);
        $this->assertSame([], $f->conflicts($p));
    }
}
