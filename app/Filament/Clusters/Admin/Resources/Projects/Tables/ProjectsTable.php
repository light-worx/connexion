<?php

namespace App\Filament\Clusters\Admin\Resources\Projects\Tables;

use App\Models\Project;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProjectsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount([
                'tasks as open_tasks_count' => fn ($t) => $t->where('status', '!=', 'done'),
                'tasks as overdue_tasks_count' => fn ($t) => $t->where('status', '!=', 'done')->whereDate('due_date', '<', today()),
            ]))
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => Project::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'active' => 'success', 'planning' => 'info', 'on_hold' => 'warning',
                        'completed' => 'gray', default => 'danger',
                    }),
                TextColumn::make('leads.surname')->label('Leads')->badge(),
                TextColumn::make('group.groupname')->label('Team'),
                TextColumn::make('open_tasks_count')->label('Open'),
                TextColumn::make('overdue_tasks_count')->label('Overdue')
                    ->color(fn ($state) => $state > 0 ? 'danger' : null),
                TextColumn::make('target_date')->date('j M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(Project::STATUSES),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
            ]);
    }
}
