<?php

namespace App\Filament\Clusters\People\Resources\Rosters\RelationManagers;

use App\Models\Video;
use Filament\Actions\AssociateAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\DissociateAction;
use Filament\Actions\DissociateBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RostergroupsRelationManager extends RelationManager
{
    protected static string $relationship = 'rostergroups';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('group_id')
                    ->relationship('group', 'groupname')
                    ->required(),
                TextInput::make('maxpeople')
                    ->required()
                    ->numeric(),
                TextInput::make('extrainfo'),
                TextInput::make('extraoptions'),
                Toggle::make('editable'),
                Select::make('videos')
                    ->label('Training videos')
                    ->multiple()
                    ->options(fn () => Video::orderBy('title')->pluck('title', 'id'))
                    ->createOptionForm([
                        TextInput::make('title')->required(),
                        TextInput::make('url')->url()->required(),
                    ])
                    ->createOptionUsing(fn (array $data) => Video::create($data)->getKey()),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('rostergroup')
            ->columns([
                TextColumn::make('group.groupname')
                    ->searchable(),
                TextColumn::make('maxpeople')->label('Maximum people')
                    ->numeric()
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                CreateAction::make()->label('Add group to roster'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DissociateBulkAction::make(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
