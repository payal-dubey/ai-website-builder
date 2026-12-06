<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Source;
use Illuminate\Support\Facades\Storage;

class SiteController extends Controller
{
    /** Frozen copy of the draft that the public URL serves until the owner publishes again. */
    public static function snapshot(Project $p): array
    {
        return [
            'name' => $p->sections->firstWhere('type', 'hero')->content['business_name'] ?? $p->name,
            'city' => $p->city,
            'theme' => $p->theme,
            'uuid' => $p->uuid,
            'sections' => $p->sections->map(fn ($s) => ['type' => $s->type, 'content' => $s->content])->values()->all(),
        ];
    }

    public function show(string $slug)
    {
        $p = Project::where('slug', $slug)->whereNotNull('published_at')->firstOrFail();
        return view('site', ['site' => json_decode($p->published_json, true), 'preview' => false]);
    }

    public function preview(Project $project)
    {
        $project->load('sections');
        abort_if($project->sections->isEmpty(), 404);
        return view('site', ['site' => self::snapshot($project), 'preview' => true]);
    }

    /** Photos only. Uploaded documents (price lists, PDFs) are never exposed publicly. */
    public function media(Project $project, Source $source)
    {
        abort_unless($source->type === 'image' && ! ($source->meta['is_document'] ?? false) && $source->path, 404);
        $path = Storage::disk('local')->path($source->path);
        abort_unless(is_file($path), 404);
        return response()->file($path, ['Content-Type' => $source->mime ?: 'image/jpeg', 'Cache-Control' => 'public, max-age=3600']);
    }
}
