<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Individual extends Model
{
    use SoftDeletes;

    protected $dates = ['deleted_at'];
    public $table = 'individuals';
    protected $guarded = ['id'];
    protected $casts = ['app'=>'array'];

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function getFullNameAttribute()
    {
        return $this->firstname . ' ' . $this->surname;
    }

    public function getNameAttribute()
    {
        return $this->firstname . ' ' . $this->surname;
    }

    public function getLastseenAttribute() {
        $attend=Attendance::where('individual_id',$this->id)->orderBy('attendancedate','DESC')->first();
        if ($attend){
            return date('d M Y',strtotime($attend->attendancedate)) . " (" . $attend->service . ")";
        }
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class,'group_individual')->withPivot('categories');
    }

    public function groupmember(): BelongsTo
    {
        return $this->belongsTo(Groupmember::class);
    }

    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_individual');
    }
    public function ledProjects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_leads');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
