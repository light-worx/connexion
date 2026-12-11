<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];
    protected $casts = ['target_date' => 'date'];

    public const STATUSES = [
        'planning' => 'Planning', 'active' => 'Active', 'on_hold' => 'On hold',
        'completed' => 'Completed', 'cancelled' => 'Cancelled',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function leads(): BelongsToMany
    {
        return $this->belongsToMany(Individual::class, 'project_leads');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** Leads are always members of the team group. */
    public function syncLeadsToGroup(): void
    {
        if ($this->group) {
            $this->group->individuals()->syncWithoutDetaching($this->leads()->pluck('individuals.id'));
        }
    }

    public function isLedBy(?Individual $individual): bool
    {
        return $individual && $this->leads()->whereKey($individual->id)->exists();
    }

    public function hasMember(?Individual $individual): bool
    {
        return $individual && $this->group
            && $this->group->individuals()->whereKey($individual->id)->exists();
    }
}