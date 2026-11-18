<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Announcement extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'class_id',
        'title',
        'description',
        'posted_by',
    ];

    /**
     * @return BelongsTo<classes, $this>
     */
    public function class(): BelongsTo
    {
        return $this->belongsTo(classes::class, 'class_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * Restrict a query to announcements a student in the given class may
     * see: general announcements plus announcements for their own class.
     * The global TenantScope still applies to the caller's query.
     *
     * @param  Builder<Announcement>  $query
     */
    public function scopeVisibleToStudentClass(Builder $query, int $classId): void
    {
        $query->where(function (Builder $query) use ($classId): void {
            $query->whereNull('class_id')
                ->orWhere('class_id', $classId);
        });
    }

    /**
     * Whether this single announcement is visible to a student in the
     * given class.
     */
    public function isVisibleToStudentClass(int $classId): bool
    {
        return $this->class_id === null || (int) $this->class_id === $classId;
    }
}
