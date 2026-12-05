<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Upload extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['use_in_gallery' => 'boolean'];

    public function business(): BelongsTo { return $this->belongsTo(Business::class); }

    public function publicUrl(): string
    {
        return route('uploads.show', $this);
    }
}
