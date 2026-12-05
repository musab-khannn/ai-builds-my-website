<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Fact extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['verified_quote' => 'boolean'];

    /** Keys where a business can only have one true value. Two different values = conflict. */
    public const SINGLE_VALUED = ['business_name', 'phone', 'whatsapp', 'email', 'address', 'opening_hours', 'website', 'founded_year'];

    public const LABELS = [
        'business_name' => 'Business name',
        'category' => 'Type of business',
        'tagline' => 'Tagline / slogan',
        'description' => 'Description',
        'phone' => 'Phone',
        'whatsapp' => 'WhatsApp',
        'email' => 'Email',
        'address' => 'Address',
        'opening_hours' => 'Opening hours',
        'service' => 'Service / product',
        'price' => 'Price',
        'social_profile' => 'Social profile',
        'website' => 'Website',
        'founded_year' => 'Founded',
        'highlight' => 'Highlight',
        'review' => 'Customer review',
    ];

    public function business(): BelongsTo { return $this->belongsTo(Business::class); }
    public function source(): BelongsTo { return $this->belongsTo(Source::class); }

    public function label(): string
    {
        return self::LABELS[$this->key] ?? ucfirst(str_replace('_', ' ', $this->key));
    }
}
