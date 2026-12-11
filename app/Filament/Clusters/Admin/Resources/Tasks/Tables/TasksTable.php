<?php

namespace App\Filament\Clusters\Admin\Resources\Tasks\Tables;

use App\Models\Individual;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TasksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable()->wrap(),
                TextColumn::make('project.name')->sortable(),
                TextColumn::make('assignees.firstname')->label('Assigned to')->badge(),
                TextColumn::make('due_date')->date('j M')->sortable()
                    ->color(fn (Task $record) => $record->isOverdue() ? 'danger' : null),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => Task::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'done' => 'success', 'in_progress' => 'info', default => 'gray',
                    }),
            ])
            ->defaultSort('due_date')
            ->filters([
                SelectFilter::make('status')->options(Task::STATUSES),
                SelectFilter::make('project')->relationship('project', 'name'),
                Filter::make('mine')->label('Assigned to me')->query(function (Builder $query) {
                    $i = Individual::where('user_id', auth()->id())->first();
                    return $i ? $query->assignedTo($i) : $query->whereRaw('1 = 0');
                }),
                Filter::make('overdue')->query(fn (Builder $query) => $query->overdue()),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('done')->icon('heroicon-o-check')->iconButton()
                    ->visible(fn (Task $record) => $record->status !== 'done' && $record->canBeUpdatedBy(auth()->user()))
                    ->action(fn (Task $record) => $record->update(['status' => 'done'])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
