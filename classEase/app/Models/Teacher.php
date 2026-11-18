<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class Teacher extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'tenant_id',
        'email',
        'first_name',
        'middle_name',
        'surname',
        'contact',
        'designation',
        'monthly_salary',
    ];

    protected $hidden = [
        'user_id',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $casts = [
        'first_name' => 'string',
        'middle_name' => 'string',
        'surname' => 'string',
        'contact' => 'string',
        'designation' => 'string',
        'monthly_salary' => 'integer',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<classes, $this>
     */
    public function classes(): HasMany
    {
        return $this->hasMany(classes::class, 'class_teacher');
    }

    /**
     * @return HasMany<Subject, $this>
     */
    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class, 'teacherId');
    }

    /**
     * Class IDs this teacher may access: classes where they are the
     * class teacher plus classes where they teach at least one subject.
     * Both underlying relations inherit TenantScope automatically.
     *
     * @return Collection<int, int>
     */
    public function authorizedClassIds(): Collection
    {
        return $this->classes()
            ->pluck('classes.id')
            ->merge($this->subjects()->pluck('subjects.classId'))
            ->filter(fn ($id): bool => $id !== null)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();
    }
}
