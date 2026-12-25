<?php

namespace App\Models;

use App\Enums\EmployeePermission;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\BelongsToShop;
use Database\Factories\ShopEmployeeFactory;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** @property Collection<int, EmployeePermission> $permissions */
class ShopEmployee extends Model
{
    use BelongsToShop, HasPublicId;

    /** @use HasFactory<ShopEmployeeFactory> */
    use HasFactory;

    protected $fillable = [
        'job_title',
    ];

    protected function casts(): array
    {
        return [
            'permissions' => AsEnumCollection::of(EmployeePermission::class),
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ShopBranch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(ShopBranch::class, 'branch_id');
    }

    public function hasPermission(EmployeePermission $permission): bool
    {
        return $this->is_active && $this->permissions->contains($permission);
    }
}
