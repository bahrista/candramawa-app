<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// brand_id and created_by are intentionally NOT mass assignable.
#[Fillable(['platform', 'username', 'url', 'note'])]
class BrandDigitalAsset extends Model
{
    /** key => label. The key picks the icon in the UI. */
    public const PLATFORMS = [
        'instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'youtube' => 'YouTube',
        'twitter' => 'Twitter / X', 'threads' => 'Threads', 'linkedin' => 'LinkedIn', 'whatsapp' => 'WhatsApp',
        'telegram' => 'Telegram', 'pinterest' => 'Pinterest', 'website' => 'Website', 'other' => 'Other',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
