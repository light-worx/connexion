<?php

namespace App\Filament\Clusters\People\Resources\Groups\RelationManagers;

use Filament\Actions\AssociateAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\DissociateAction;
use Filament\Actions\DissociateBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use App\Models\Groupmember;
use App\Models\Individual;
use Illuminate\Validation\Rules\Unique;
use Ysfkaya\FilamentPhoneInput\Tables\PhoneColumn;

class GroupmembersRelationManager extends RelationManager
{
    protected static string $relationship = 'groupmembers';

    protected static ?string $title = 'Group members';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('individual_id')
                ->label('Group member')
                ->relationship('individual', 'surname')
                ->getOptionLabelFromRecordUsing(fn ($record) => $record->fullname)
                ->searchable(['firstname', 'surname'])
                ->preload()
                ->required()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('group_id', $this->getOwnerRecord()->getKey()))
                ->validationMessages(['unique' => 'This person is already in the group.']),
            Select::make('categories')
                ->label('Service times')
                ->multiple()
                ->options(fn () => array_combine(setting('services'), setting('services')))
                ->visible(fn () => $this->getOwnerRecord()->grouptype === 'service'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->whereHas('individual'))
            ->columns([
                TextColumn::make('individual.fullname')->label('Name'),
                TextColumn::make('individual.cellphone')->label('Cellphone'),
                PhoneColumn::make('individual.cellphone'),
                TextColumn::make('categories')->label('Service times')->badge()
                    ->visible(fn () => $this->getOwnerRecord()->grouptype === 'service'),
            ])
            ->headerActions([CreateAction::make()->label('Add group member')])
            ->recordActions([EditAction::make(), DeleteAction::make()->label('Remove')])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()->label('Remove')])]);
    }
}
