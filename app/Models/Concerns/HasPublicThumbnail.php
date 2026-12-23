<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Storage;

trait HasPublicThumbnail
{
    /**
     * Thumbnails are stored as absolute URLs, so rebuild them against the
     * current public disk URL in case APP_URL changed since upload.
     */
    protected function thumbnailUrl(): Attribute
    {
        return Attribute::get(function (?string $value): ?string {
            if ($value === null || $value === '') {
                return $value;
            }

            $marker = '/storage/';
            $position = strpos($value, $marker);
            if ($position === false) {
                return $value;
            }

            return Storage::disk('public')->url(substr($value, $position + strlen($marker)));
        });
    }
}
