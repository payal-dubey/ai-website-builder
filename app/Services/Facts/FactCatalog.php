<?php

namespace App\Services\Facts;

/**
 * The closed vocabulary of facts the app knows about. Anything that ends up on a website
 * must come from one of these facts, which in turn trace back to a source (or the owner).
 */
class FactCatalog
{
    // key => [title, conflict-checked?]
    public const KEYS = [
        'business_name'    => ['Business name', true],
        'phone'            => ['Phone', true],
        'whatsapp'         => ['WhatsApp', true],
        'email'            => ['Email', true],
        'address'          => ['Address', true],
        'hours'            => ['Opening hours', true],
        'established_year' => ['Year established', true],
        'price'            => ['Price', true],     // label = item name
        'service'          => ['Service / product', false], // label = name, value = description (may be empty)
        'about'            => ['About statement', false],
        'testimonial'      => ['Testimonial', false],       // label = author
        'social'           => ['Social / listing link', false], // label = platform
        'website'          => ['Website', false],
        'category'         => ['Business category', false],
    ];

    public static function keys(): array { return array_keys(self::KEYS); }

    public static function title(string $key): string { return self::KEYS[$key][0] ?? $key; }

    public static function checksConflicts(string $key): bool { return self::KEYS[$key][1] ?? false; }

    /** Canonical form used to decide whether two values are "the same". */
    public static function normalize(string $key, string $value): string
    {
        $v = mb_strtolower(trim($value));
        return match ($key) {
            'phone', 'whatsapp' => (function () use ($v) {
                $d = preg_replace('/\D/', '', $v);
                return strlen($d) > 10 ? substr($d, -10) : $d;
            })(),
            'price' => preg_replace('/[^\d.]/', '', $v) ?: $v,
            'email', 'website', 'social' => rtrim(preg_replace('#^https?://(www\.)?#', '', $v), '/'),
            default => preg_replace('/[^\p{L}\p{N}]+/u', ' ', $v),
        };
    }

    public static function groupKey(string $key, ?string $label): string
    {
        return $key.'|'.mb_strtolower(trim((string) $label));
    }

    /** Questions we ask when nothing is known. 'multi' answers are one item per line. */
    public const QUESTIONS = [
        'phone'   => ['What phone number should customers call?', false],
        'email'   => ['What email address should customers use?', false],
        'address' => ['What is the business address (leave out if you are online-only)?', false],
        'hours'   => ['What are your opening hours?', false],
        'service' => ['What do you offer? (one product/service per line)', true],
        'about'   => ['In a sentence or two, what does your business do and who is it for?', false],
    ];
}
