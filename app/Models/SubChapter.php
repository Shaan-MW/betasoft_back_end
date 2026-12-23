<?php

namespace App\Models;

use App\Models\Concerns\HasPublicThumbnail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubChapter extends Model
{
    use HasPublicThumbnail;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'chapter_id',
        'title',
        'description',
        'thumbnail_url',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    public function videos(): HasMany
    {
        return $this->hasMany(SubChapterVideo::class)->orderBy('sort_order')->orderBy('id');
    }
}
