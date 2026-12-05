<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Akun login. Data kepegawaian berada di model Employee.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property bool $is_active
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
        'deactivated_at',
        'deactivation_reason',
        'last_login_at',
        'last_login_ip',
        'preferences',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Nilai bawaan atribut (selaras dengan default kolom database).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Permission efektif yang sudah dihitung pada request ini.
     *
     * @var list<string>|null
     */
    protected ?array $resolvedPermissionNames = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
            'last_login_at' => 'datetime',
            'preferences' => 'array',
        ];
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /**
     * Permission langsung (di luar role).
     *
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function isHospitalUser(): bool
    {
        return $this->hospital_id !== null;
    }

    /**
     * @return BelongsTo<Hospital, $this>
     */
    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    /**
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * @param  Builder<User>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->roles->contains('is_super_admin', true);
    }

    /**
     * Gabungan permission dari seluruh role dan permission langsung.
     *
     * @return list<string>
     */
    public function permissionNames(): array
    {
        if ($this->resolvedPermissionNames !== null) {
            return $this->resolvedPermissionNames;
        }

        $this->loadMissing(['roles.permissions:id,name', 'permissions:id,name']);

        return $this->resolvedPermissionNames = $this->roles
            ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
            ->merge($this->permissions->pluck('name'))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    public function hasPermission(string $permission): bool
    {
        return $this->isSuperAdmin() || in_array($permission, $this->permissionNames(), true);
    }

    /**
     * Hapus cache permission setelah role/permission diubah.
     */
    public function flushPermissionCache(): void
    {
        $this->resolvedPermissionNames = null;
        $this->unsetRelation('roles');
        $this->unsetRelation('permissions');
    }
}
