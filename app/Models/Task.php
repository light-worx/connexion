<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Task extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];
    protected $casts = [
        'due_date' => 'date',
        'completed_at' => 'datetime',
        'discuss_next_meeting' => 'boolean',
    ];

    public const STATUSES = ['todo' => 'To do', 'in_progress' => 'In progress', 'done' => 'Done'];

    /** Set by the UI when a progress note or meeting is attached to a status change. */
    public ?string $pendingNote = null;
    public ?int $pendingMeetingId = null;

    protected static function booted(): void
    {
        static::saving(function (Task $task) {
            if ($task->project_id && ! $task->group_id) {
                $task->group_id = $task->project?->group_id;
            }
            if ($task->isDirty('status')) {
                $task->completed_at = $task->status === 'done' ? now() : null;
            }
            if (! $task->exists && ! $task->created_by) {
                $task->created_by = auth()->id();
            }
        });

        static::updated(function (Task $task) {
            if ($task->wasChanged('status') || $task->pendingNote) {
                $task->updates()->create([
                    'individual_id' => Individual::where('user_id', auth()->id())->value('id'),
                    'note' => $task->pendingNote,
                    'old_status' => $task->getOriginal('status'),
                    'new_status' => $task->status,
                    'meeting_id' => $task->pendingMeetingId,
                ]);
                $task->pendingNote = $task->pendingMeetingId = null;
            }
        });
    }

    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function group(): BelongsTo { return $this->belongsTo(Group::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function updates(): HasMany { return $this->hasMany(TaskUpdate::class)->latest('created_at'); }

    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(Individual::class, 'task_individual');
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'done' && $this->due_date && $this->due_date->isPast();
    }

    public function scopeOpen(Builder $q): Builder { return $q->where('status', '!=', 'done'); }

    public function scopeOverdue(Builder $q): Builder
    {
        return $q->open()->whereDate('due_date', '<', today());
    }

    public function scopeAssignedTo(Builder $q, Individual $i): Builder
    {
        return $q->whereHas('assignees', fn ($a) => $a->whereKey($i->id));
    }

    /** Full edit: admins, project leads. Members can only update their own. */
    public function canBeManagedBy(?User $user): bool
    {
        if (! $user) return false;
        if ($user->can('Update:Task')) return true;
        $individual = Individual::where('user_id', $user->id)->first();
        return (bool) ($this->project?->isLedBy($individual));
    }

    public function canBeUpdatedBy(?User $user): bool
    {
        if ($this->canBeManagedBy($user)) return true;
        $individual = $user ? Individual::where('user_id', $user->id)->first() : null;
        return $individual && $this->assignees()->whereKey($individual->id)->exists();
    }
}