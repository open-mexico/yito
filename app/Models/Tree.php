<?php

namespace App\Models;

use App\Enums\TreeStatus;
use App\Observers\TreeObserver;
use Clickbar\Magellan\Data\Geometries\Point;
use Database\Factories\TreeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string|null $specie
 * @property int $trunk_width
 * @property float|null $height
 * @property TreeStatus $status
 * @property mixed $location
 * @property string $h3_index_8
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User $creator
 * @property-read Collection<int, TreeHistory> $history
 * @property-read bool $deletable
 */
#[ObservedBy(TreeObserver::class)]
#[Fillable(['user_id', 'specie', 'trunk_width', 'height', 'status', 'location', 'h3_index_8'])]
class Tree extends Model
{
    /** @use HasFactory<TreeFactory> */
    use HasFactory, HasUlids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'location' => Point::class,
            'trunk_width' => 'integer',
            'height' => 'float',
            'status' => TreeStatus::class,
        ];
    }

    /**
     * Check if tree can be deleted (within 5 days of creation).
     */
    public function getDeletableAttribute(): bool
    {
        return $this->created_at?->diffInDays(now()) < 5;
    }

    /**
     * Get the user that created the tree record.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the maintenance history records for this tree.
     *
     * @return HasMany<TreeHistory, $this>
     */
    public function history(): HasMany
    {
        return $this->hasMany(TreeHistory::class);
    }

    /**
     * Scope query to trees within given H3 cells.
     *
     * @param  Builder<self>  $query
     * @param  array<string>  $cells
     * @return Builder<self>
     */
    public function scopeWithinH3Cells(Builder $query, array $cells, int $limit = 5000): Builder
    {
        return $query->whereIn('h3_index_8', $cells)->limit($limit);
    }
}
