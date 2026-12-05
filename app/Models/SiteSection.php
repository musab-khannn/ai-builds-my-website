<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteSection extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'content' => 'array',
        'warnings' => 'array',
        'visible' => 'boolean',
        'edited_by_user' => 'boolean',
    ];

    public const TYPES = ['hero', 'about', 'services', 'pricing', 'gallery', 'hours', 'contact', 'faq'];

    public function business(): BelongsTo { return $this->belongsTo(Business::class); }
}
