<?php

namespace App\Filament\Clusters\Admin\Resources\Tasks\Schemas;

use App\Models\Project;
use App\Models\Task;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class TaskForm
{
    public static function configure(Schema $schema, bool $withProject = true): Schema
    {
        // Assignees can only change status and add a progress note
        $limited = fn (?Task $record) => $record && ! $record->canBeManagedBy(auth()->user());

        return $schema->components([
            TextInput::make('title')->required()->maxLength(255)
                ->disabled($limited)->columnSpanFull(),
            Select::make('project_id')
                ->relationship('project', 'name')->searchable()->preload()
                ->visible($withProject)->disabled($limited)
                ->live()
                ->afterStateUpdated(fn (Set $set, $state) =>
                    $set('group_id', Project::find($state)?->group_id)),
            Select::make('group_id')->label('Group (if no project)')
                ->relationship('group', 'groupname')->searchable()->preload()
                ->visible($withProject)->disabled($limited),
            Select::make('assignees')
                ->relationship('assignees', 'surname')
                ->getOptionLabelFromRecordUsing(fn ($r) => $r->fullname)
                ->multiple()->searchable()->preload()->disabled($limited),
            DatePicker::make('due_date')->native(false)->displayFormat('Y-m-d')->disabled($limited),
            Select::make('status')->options(Task::STATUSES)->default('todo')->required(),
            Textarea::make('notes')->rows(3)->disabled($limited)->columnSpanFull(),
            Textarea::make('progress_note')->label('Progress note')
                ->helperText('Recorded in the task history')
                ->visibleOn('edit')->dehydrated(false)->columnSpanFull(),
            Toggle::make('discuss_next_meeting')->label('Discuss at next meeting'),
        ])->columns(2);
    }
}