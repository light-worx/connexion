<?php

namespace App\Filament\Clusters\Admin\Resources\Tasks;

use App\Filament\Clusters\Admin\AdminCluster;
use App\Filament\Clusters\Admin\Resources\Tasks\Pages\CreateTask;
use App\Filament\Clusters\Admin\Resources\Tasks\Pages\EditTask;
use App\Filament\Clusters\Admin\Resources\Tasks\Pages\ListTasks;
use App\Filament\Clusters\Admin\Resources\Tasks\Schemas\TaskForm;
use App\Filament\Clusters\Admin\Resources\Tasks\Tables\TasksTable;
use App\Models\Individual;
use App\Models\Task;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::CheckCircle;

    protected static ?string $cluster = AdminCluster::class;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return TaskForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TasksTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTasks::route('/'),
            'create' => CreateTask::route('/create'),
            'edit' => EditTask::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    // TaskResource
    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery();
        $user = auth()->user();
        if ($user->can('ViewAny:Task') && $user->can('Update:Task')) {
            return $q; // admins see all
        }
        // Everyone else: tasks in projects they lead or belong to
        $individual = Individual::where('user_id', $user->id)->first();
        if (! $individual) return $q->whereRaw('1 = 0');
        return $q->where(fn ($w) => $w
            ->whereHas('assignees', fn ($a) => $a->whereKey($individual->id))
            ->orWhereHas('project', fn ($p) => $p
                ->whereHas('leads', fn ($l) => $l->whereKey($individual->id))
                ->orWhereHas('group.individuals', fn ($g) => $g->whereKey($individual->id))));
    }
}
