<?php

namespace App\Models;

use App\Models\Concerns\HasPublicThumbnail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Chapter extends Model
{
    use HasPublicThumbnail;

    public const MEDIUMS = ['sinhala', 'tamil', 'english'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'grade_id',
        'medium',
        'chapter_name',
        'slug',
        'description',
        'thumbnail_url',
        'video_url',
        'sort_order',
        'price',
        'is_published',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_published' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function subChapters(): HasMany
    {
        return $this->hasMany(SubChapter::class)->orderBy('sort_order')->orderBy('id');
    }

    public function videos(): HasManyThrough
    {
        return $this->hasManyThrough(SubChapterVideo::class, SubChapter::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(CoursePurchase::class);
    }
}
