<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Project extends Model
{
    protected $guarded = [];

    protected $casts = [
        'social_links' => 'array',
        'candidates' => 'array',
        'skipped_keys' => 'array',
        'log' => 'array',
        'published_at' => 'datetime',
        'analyzed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(fn ($p) => $p->uuid ??= (string) Str::uuid());
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function sources(): HasMany { return $this->hasMany(Source::class); }
    public function facts(): HasMany { return $this->hasMany(Fact::class); }
    public function sections(): HasMany { return $this->hasMany(Section::class)->orderBy('position'); }

    public function log(string $msg): void
    {
        $l = $this->log ?? [];
        $l[] = ['t' => now()->format('H:i:s'), 'm' => $msg];
        $this->log = $l;
        $this->save();
    }

    public function publicUrl(): ?string
    {
        return $this->slug && $this->published_at ? url('/s/'.$this->slug) : null;
    }

    public function makeSlug(): string
    {
        if ($this->slug) return $this->slug;
        $base = Str::slug($this->name.' '.$this->city) ?: 'site';
        $slug = $base; $i = 2;
        while (static::where('slug', $slug)->exists()) $slug = $base.'-'.$i++;
        return $slug;
    }
}
