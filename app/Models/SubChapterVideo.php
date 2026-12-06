<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubChapterVideo extends Model
{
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
}
