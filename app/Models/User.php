<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\AssignmentRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable // implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, HasRoles, Notifiable;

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
        ];
    }

    /**
     * Scope a query to only include active users.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Locations assigned to this user.
     */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class);
    }

    /**
     * Stock movements recorded by this user.
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Query locations accessible by this user based on role and assignments.
     *
     * @return Builder<Location>
     */
    public function accessibleLocations(bool $onlyActive = false): Builder
    {
        $query = Location::query();

        if (! $this->hasRole('super-admin')) {
            $query->whereHas('users', fn (Builder $subQuery) => $subQuery->whereKey($this->id));
        }

        if ($onlyActive) {
            $query->active();
        }

        return $query;
    }

    /**
     * Get the IDs of locations accessible by this user.
     *
     * @return Collection<int, int>
     */
    public function accessibleLocationIds(bool $onlyActive = false): Collection
    {
        return $this->accessibleLocations($onlyActive)->pluck('locations.id');
    }

    /**
     * Determine whether this user can access the given location.
     */
    public function hasAccessToLocation(int|Location $location, bool $onlyActive = false): bool
    {
        $locationId = $location instanceof Location ? $location->id : $location;

        return $this->accessibleLocations($onlyActive)->whereKey($locationId)->exists();
    }

    /**
     * Event location assignments for this user.
     */
    public function eventLocationAssignments(): HasMany
    {
        return $this->hasMany(EventLocationAssignment::class);
    }

    /**
     * Event locations assigned to this user.
     */
    public function assignedEventLocations(): BelongsToMany
    {
        return $this->belongsToMany(EventLocation::class, 'event_location_assignments')
            ->withPivot('assignment_role')
            ->withTimestamps();
    }

    /**
     * Field members created by this user.
     */
    public function fieldMembersCreated(): HasMany
    {
        return $this->hasMany(FieldMember::class, 'created_by_user_id');
    }

    /**
     * Query event locations accessible by this user based on role and assignments.
     *
     * @return Builder<EventLocation>
     */
    public function accessibleEventLocations(?AssignmentRole $asRole = null): Builder
    {
        $query = EventLocation::query();

        if ($asRole !== null) {
            return $query->whereHas('assignments', function (Builder $subQuery) use ($asRole): void {
                $subQuery->where('user_id', $this->id)
                    ->where('assignment_role', $asRole->value);
            });
        }

        if (! $this->hasAnyRole(['administrator', 'pimpinan-bkn', 'inspektorat', 'ppk'])) {
            $query->whereHas('assignments', fn (Builder $subQuery) => $subQuery->where('user_id', $this->id));
        }

        return $query;
    }

    /**
     * Get IDs of event locations accessible by this user.
     *
     * @return Collection<int, int>
     */
    public function accessibleEventLocationIds(?AssignmentRole $asRole = null): Collection
    {
        return $this->accessibleEventLocations($asRole)->pluck('event_locations.id');
    }

    /**
     * Determine whether this user can access the given event location.
     */
    public function hasAccessToEventLocation(int|EventLocation $eventLocation, ?AssignmentRole $asRole = null): bool
    {
        $locationId = $eventLocation instanceof EventLocation ? $eventLocation->id : $eventLocation;

        return $this->accessibleEventLocations($asRole)->whereKey($locationId)->exists();
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->map(fn (string $name) => Str::of($name)->substr(0, 1))
            ->implode('');
    }
}
