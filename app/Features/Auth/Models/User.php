<?php

namespace App\Features\Auth\Models;

use App\Features\Auth\Enums\RoleCode;
use App\Features\Location\Enums\LocationType;
use App\Features\Location\Models\Location;
use App\Shared\Traits\HasRolesAndPermissions;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @mixin Builder
 */
#[Fillable(['name', 'username', 'email', 'password', 'is_active', 'last_login_at', 'last_login_ip'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRolesAndPermissions, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    public function locations()
    {
        return $this->belongsToMany(Location::class, 'user_locations');
    }

    public function hasGlobalLocationAccess(): bool
    {
        return $this->hasRole(RoleCode::ADMIN);
    }

    public function getAllowedLocationIds(): array
    {
        if ($this->hasGlobalLocationAccess()) {
            return Location::query()->where('is_active', true)->pluck('id')->toArray();
        }

        $assignedIds = $this->locations()
            ->where('locations.is_active', true)
            ->pluck('locations.id')
            ->toArray();

        if (! empty($assignedIds)) {
            return $assignedIds;
        }

        $personalLocationIds = Location::query()
            ->where('is_active', true)
            ->where('user_id', $this->id)
            ->pluck('id')
            ->toArray();

        if (! empty($personalLocationIds)) {
            $mainWarehouseIds = Location::query()
                ->where('is_active', true)
                ->where('type', 'MAIN_WAREHOUSE')
                ->pluck('id')
                ->toArray();

            return array_values(array_unique(array_merge($personalLocationIds, $mainWarehouseIds)));
        }

        return [];
    }

    /**
     * Active location IDs this user is authorized to use as Transfer Origin.
     * Personal locations (locations.user_id IS NOT NULL) are strictly restricted to their owner.
     *
     * @return array<int, int>
     */
    public function getTransferOriginLocationIds(): array
    {
        $personalIds = Location::query()
            ->where('is_active', true)
            ->where('user_id', $this->id)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $assignedIds = $this->locations()
            ->where('locations.is_active', true)
            ->where(function ($q) {
                $q->whereNull('locations.user_id')
                    ->orWhere('locations.user_id', $this->id);
            })
            ->pluck('locations.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $originIds = array_values(array_unique(array_merge($personalIds, $assignedIds)));

        if (! empty($originIds)) {
            return $originIds;
        }

        if ($this->hasGlobalLocationAccess()) {
            return Location::query()
                ->where('is_active', true)
                ->whereNull('user_id')
                ->where('type', '!=', LocationType::FIELD_PERSONNEL->value)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return [];
    }

    public function canTransferFromLocation(int $locationId): bool
    {
        return in_array($locationId, $this->getTransferOriginLocationIds(), true);
    }
}
