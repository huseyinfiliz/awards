<?php

namespace HuseyinFiliz\Awards\Models;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;
use Flarum\Database\ScopeVisibilityTrait;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int         $id
 * @property string      $name
 * @property string      $slug
 * @property string|null $description
 * @property int         $year
 * @property string      $status
 * @property string|null $starts_at
 * @property string|null $ends_at
 * @property bool        $show_live_votes
 * @property string|null $image_url
 * @property int         $category_count
 * @property int         $nominee_count
 * @property int         $vote_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Category> $categories
 */
class Award extends AbstractModel
{
    use ScopeVisibilityTrait;
    protected $table = 'awards';

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'created_at' => 'datetime', 'updated_at' => 'datetime'];

    protected $fillable = [
        'name',
        'slug',
        'description',
        'year',
        'starts_at',
        'ends_at',
        'status',
        'show_live_votes',
        'image_url',
    ];

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class)->orderBy('sort_order')->withCount(['nominees', 'votes']);
    }

    public function getCategoryCountAttribute(): int
    {
        // Use pre-loaded count from withCount('categories') if available
        if (isset($this->attributes['categories_count'])) {
            return (int) $this->attributes['categories_count'];
        }
        if ($this->relationLoaded('categories')) {
            return $this->categories->count();
        }

        return $this->categories()->count();
    }

    public function getNomineeCountAttribute(): int
    {
        // If categories are already loaded, calculate from them to avoid N+1
        if ($this->relationLoaded('categories')) {
            $total = 0;
            foreach ($this->categories as $category) {
                /** @var Category $category */
                $total += (int) ($category->nominees_count ?? $category->nominee_count);
            }

            return $total;
        }

        return Nominee::whereIn('category_id', $this->categories()->pluck('id'))->count();
    }

    public function getVoteCountAttribute(): int
    {
        // If categories are already loaded, calculate from them to avoid N+1
        if ($this->relationLoaded('categories')) {
            $total = 0;
            foreach ($this->categories as $category) {
                /** @var Category $category */
                $total += (int) ($category->votes_count ?? $category->total_votes);
            }

            return $total;
        }

        return Vote::whereIn('category_id', $this->categories()->pluck('id'))->count();
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function hasEnded(): bool
    {
        return $this->status === 'ended';
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function isVotingOpen(): bool
    {
        $now = Carbon::now();

        return $this->isActive() &&
               (!$this->starts_at || $now->gte($this->starts_at)) &&
               (!$this->ends_at || $now->lte($this->ends_at));
    }

    public function canShowVotes(): bool
    {
        return $this->isPublished() || ($this->isActive() && $this->show_live_votes);
    }

    public function hasStarted(): bool
    {
        return !$this->starts_at || Carbon::now()->gte($this->starts_at);
    }

    /**
     * Get effective status based on current date.
     * If active but end date passed, treat as ended.
     */
    public function getEffectiveStatus(): string
    {
        // If manually set to ended or published, respect that
        if (in_array($this->status, ['ended', 'published'])) {
            return $this->status;
        }

        // If active but end date passed, treat as ended
        if ($this->status === 'active' && $this->ends_at && Carbon::now()->gt($this->ends_at)) {
            return 'ended';
        }

        return $this->status;
    }
}
