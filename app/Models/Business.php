<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Business extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'social_links' => 'array',
        'other_links' => 'array',
        'published_at' => 'datetime',
    ];

    public function uploads(): HasMany { return $this->hasMany(Upload::class); }
    public function sources(): HasMany { return $this->hasMany(Source::class); }
    public function facts(): HasMany { return $this->hasMany(Fact::class); }
    public function questions(): HasMany { return $this->hasMany(Question::class); }
    public function sections(): HasMany { return $this->hasMany(SiteSection::class)->orderBy('position'); }
    public function publications(): HasMany { return $this->hasMany(Publication::class)->latest('id'); }

    public function openQuestions(): HasMany
    {
        return $this->questions()->where('status', 'open');
    }

    /** Facts the owner has confirmed — the only facts the generator may use. */
    public function confirmedFacts()
    {
        return $this->facts()->where('status', 'confirmed')->orderBy('key')->get();
    }

    public function ensureSlug(): string
    {
        if (! $this->slug) {
            $base = Str::slug($this->name.' '.($this->city ?? '')) ?: 'site';
            $slug = $base;
            $i = 2;
            while (static::where('slug', $slug)->where('id', '!=', $this->id)->exists()) {
                $slug = $base.'-'.$i++;
            }
            $this->slug = $slug;
            $this->save();
        }

        return $this->slug;
    }

    public function publicUrl(): ?string
    {
        return $this->slug && $this->published_at ? route('site.show', $this->slug) : null;
    }
}
