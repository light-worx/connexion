<?php

namespace App\Filament\Clusters\Admin\Resources\Projects\Schemas;

use App\Models\Project;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ProjectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
        //->relationship('group', 'groupname', fn (Builder $query) => $query->where('grouptype', 'project'))
        ->components([
            TextInput::make('name')->required()->maxLength(255),
            Select::make('status')->options(Project::STATUSES)->default('planning')->required(),
            Textarea::make('goal')->rows(3)->columnSpanFull(),
            Select::make('leads')
                ->relationship('leads', 'firstname')
                ->getOptionLabelFromRecordUsing(
                    fn ($record) => $record?->firstname . ' ' . $record?->surname ?? 'Unknown'
                )
                ->multiple()
                ->searchable()
                ->preload()
                ->required(),
            Select::make('group_id')
                ->label('Project team')
                ->relationship('group', 'groupname', fn (Builder $q) => $q->where('grouptype', 'project'))
                ->searchable()->preload()
                ->createOptionForm([
                    TextInput::make('groupname')->required()->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set, ?string $state) => $set('slug', Str::slug($state))),
                    TextInput::make('slug')->required(),
                    TextInput::make('grouptype')->default('project')->readOnly()->required(),
                ]),
            DatePicker::make('target_date')->native(false)->displayFormat('Y-m-d'),
        ]);
    }
}