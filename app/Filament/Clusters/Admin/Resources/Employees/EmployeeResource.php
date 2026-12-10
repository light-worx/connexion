<?php

namespace App\Filament\Clusters\Admin\Resources\Employees;

use App\Models\Employee;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use App\Filament\Clusters\Admin\AdminCluster;
use App\Filament\Clusters\Admin\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Clusters\Admin\Resources\Employees\Pages\EditEmployee;
use App\Filament\Clusters\Admin\Resources\Employees\Pages\ListEmployees;
use App\Filament\Clusters\Admin\Resources\Employees\Schemas\EmployeeForm;
use App\Filament\Clusters\Admin\Resources\Employees\Tables\EmployeesTable;

class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::UserGroup;

    protected static ?string $cluster = AdminCluster::class;

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Employee';

    protected static ?string $pluralModelLabel = 'Staff';

    protected static ?string $navigationLabel = 'Staff';

    protected static ?string $recordTitleAttribute = 'individual_id';

    public static function canAccess(): bool
    {
        return setting('admin_module');
    }

    public static function form(Schema $schema): Schema
    {
        return EmployeeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EmployeesTable::configure($table);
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
            'index' => ListEmployees::route('/'),
            'create' => CreateEmployee::route('/create'),
            'edit' => EditEmployee::route('/{record}/edit'),
        ];
    }
}
