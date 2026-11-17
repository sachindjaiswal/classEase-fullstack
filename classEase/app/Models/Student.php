<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'tenant_id',
        'classId',
        'firstName',
        'middleName',
        'surname',
        'email',
        'password',
        'contact',
        'parentContact',
        'address',
    ];

    protected $hidden = [
        'user_id',
        'password',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $casts = [
        'firstName' => 'string',
        'middleName' => 'string',
        'surname' => 'string',
        'contact' => 'string',
        'parentContact' => 'string',
        'address' => 'string',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<classes, $this>
     */
    public function class(): BelongsTo
    {
        return $this->belongsTo(classes::class, 'classId');
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendance(): HasMany
    {
        return $this->hasMany(Attendance::class, 'student_id');
    }
}
