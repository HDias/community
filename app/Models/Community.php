<?php

namespace App\Models;

use App\Concerns\GeneratesUniqueSlugs;
use Database\Factories\CommunityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $address
 * @property string|null $city
 * @property string|null $state
 * @property int $created_by
 * @property int|null $current_administration_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'slug', 'description', 'address', 'city', 'state', 'created_by', 'current_administration_id'])]
class Community extends Model
{
    /** @use HasFactory<CommunityFactory> */
    use GeneratesUniqueSlugs, HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('role', 'joined_at', 'total_monthly', 'total_donations')
            ->withTimestamps();
    }

    /**
     * @return HasMany<Position, $this>
     */
    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    /**
     * @return HasMany<Administration, $this>
     */
    public function administrations(): HasMany
    {
        return $this->hasMany(Administration::class);
    }

    /**
     * @return BelongsTo<Administration, $this>
     */
    public function currentAdministration(): BelongsTo
    {
        return $this->belongsTo(Administration::class, 'current_administration_id');
    }

    /**
     * @return HasMany<ContributionSetting, $this>
     */
    public function contributionSettings(): HasMany
    {
        return $this->hasMany(ContributionSetting::class);
    }

    /**
     * @return HasMany<Contribution, $this>
     */
    public function contributions(): HasMany
    {
        return $this->hasMany(Contribution::class);
    }

    /**
     * @return HasMany<ContributionReport, $this>
     */
    public function contributionReports(): HasMany
    {
        return $this->hasMany(ContributionReport::class);
    }
}
