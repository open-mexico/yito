<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tree_id
 * @property string $user_id
 * @property string $action_type
 * @property string|null $notes
 * @property string $date
 * @property Carbon $created_at
 * @property-read Tree $tree
 * @property-read User $user
 */
#[Fillable(['tree_id', 'user_id', 'action_type', 'notes', 'date'])]
class TreeHistory extends Model
{
    use HasUlids;

    /**
     * Indicates if the model should be timestamped.
     *
     * Only created_at — history records are immutable.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * Get the tree this history record belongs to.
     *
     * @return BelongsTo<Tree, $this>
     */
    public function tree(): BelongsTo
    {
        return $this->belongsTo(Tree::class);
    }

    /**
     * Get the user who reported this history record.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
