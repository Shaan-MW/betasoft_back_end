<?php

namespace App\Models;

use App\Models\Concerns\HasPublicThumbnail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubChapterVideo extends Model
{
    use HasPublicThumbnail;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'sub_chapter_id',
        'title',
        'description',
        'thumbnail_url',
        'video_path',
        'duration_seconds',
        'is_free_preview',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration_seconds' => 'integer',
            'is_free_preview' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function subChapter(): BelongsTo
    {
        return $this->belongsTo(SubChapter::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(VideoComment::class);
    }
}
