<?php

namespace App\Filament\Clusters\Admin\Resources\Projects;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use App\Filament\Clusters\Admin\AdminCluster;
use App\Filament\Clusters\Admin\Resources\Projects\Pages\CreateProject;
use App\Filament\Clusters\Admin\Resources\Projects\Pages\EditProject;
use App\Filament\Clusters\Admin\Resources\Projects\Pages\ListProjects;
use App\Filament\Clusters\Admin\Resources\Projects\Schemas\ProjectForm;
use App\Filament\Clusters\Admin\Resources\Projects\Tables\ProjectsTable;
use App\Models\Project;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Folder;

    protected static ?string $cluster = AdminCluster::class;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'Projectname';

    public static function canAccess(): bool
    {
        return setting('people_module');
    }

    public static function form(Schema $schema): Schema
    {
        return ProjectForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProjectsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ProjectmembersRelationManager::class
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProjects::route('/'),
            'create' => CreateProject::route('/create'),
            'edit' => EditProject::route('/{record}/edit'),
        ];
    }
}
