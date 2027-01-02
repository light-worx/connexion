<?php

namespace App\Filament\Clusters\People\Resources\Individuals\Schemas;

use App\Filament\Clusters\People\Resources\Individuals\IndividualResource;
use App\Models\Individual;
use App\Models\User;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Ysfkaya\FilamentPhoneInput\Forms\PhoneInput;

class IndividualForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Tabs')
                    ->columnSpanFull()
                    ->persistTabInQueryString()
                    ->columns(2)
                    ->tabs([
                        Tab::make('Personal')
                            ->dense()
                            ->schema([
                                Grid::make(1) 
                                    ->schema([
                                        Select::make('title')
                                            ->inlineLabel()
                                            ->selectablePlaceholder(false)
                                            ->options([
                                                '' => '',
                                                'Mr' => 'Mr',
                                                'Mrs' => 'Mrs',
                                                'Ms' => 'Ms',
                                                'Dr' => 'Dr',
                                                'Rev' => 'Rev',
                                            ]),
                                        TextInput::make('firstname')
                                            ->inlineLabel()
                                            ->label('First name')
                                            ->required(),
                                        TextInput::make('surname')
                                            ->inlineLabel()
                                            ->required(),
                                        Select::make('sex')
                                            ->inlineLabel()
                                            ->selectablePlaceholder(false)
                                            ->options([
                                                '' => '',
                                                'Female' => 'Female',
                                                'Male' => 'Male'
                                            ]),
                                    ]),
                                Grid::make(1) 
                                    ->schema([
                                        Grid::make(3) // internal layout
                                            ->extraAttributes(['class' => 'max-w-md']) // constrain width
                                            ->schema([
                                                Select::make('birth_month')
                                                    ->label('Birthday (month)')
                                                    ->options([
                                                        1 => 'Jan', 2 => 'Feb', 3 => 'Mar',
                                                        4 => 'Apr', 5 => 'May', 6 => 'Jun',
                                                        7 => 'Jul', 8 => 'Aug', 9 => 'Sep',
                                                        10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
                                                    ])
                                                    ->placeholder('Month')
                                                    ->live() // triggers reactivity
                                                    ->afterStateUpdated(fn ($set) => $set('birth_day', null)),
                                                Select::make('birth_day')
                                                    ->label('Birthday (day)')
                                                    ->placeholder('Day')
                                                    ->options(function (Get $get) {
                                                        $month = (int) $get('birth_month');

                                                        if (!$month) {
                                                            return [];
                                                        }

                                                        $days = match ($month) {
                                                            2 => 29, // allow Feb 29 (no year validation here)
                                                            4, 6, 9, 11 => 30,
                                                            default => 31,
                                                        };

                                                        return array_combine(range(1, $days), range(1, $days));
                                                    }),
                                                TextInput::make('birth_year')
                                                    ->label('Birthday (year)')
                                                    ->numeric()
                                                    ->placeholder('Year')
                                                    ->minValue(1900)
                                                    ->maxValue(now()->year)
                                                    ->nullable(), // allows blank
                                            ]),
                                            FileUpload::make('image')
                                                ->image()
                                                ->avatar()
                                                ->imageEditor(),
                                    ]),
                            ]),
                        Tab::make('Contact')
                            ->dense()
                            ->inlineLabel()
                            ->schema([
                                Grid::make(1)
                                    ->schema([
                                        TextInput::make('email')
                                            ->label('Email address')
                                            ->prefixIcon('heroicon-m-envelope')
                                            ->email(),                                            
                                        PhoneInput::make('officephone')
                                            ->defaultCountry('ZA')
                                            ->strictMode(true)
                                            ->placeholder('031 123 4567')
                                            ->i18n(["searchPlaceholder" => ''])
                                            ->label('Office landline'),
                                        PhoneInput::make('cellphone')
                                            ->placeholder('082 123 4567')
                                            ->defaultCountry('ZA')
                                            ->strictMode(true)
                                            ->i18n(["searchPlaceholder" => ''])
                                    ]),
                                Grid::make(1)
                                    ->schema([
                                        Select::make('household_id')
                                            ->label('Household')
                                            ->required()
                                            ->relationship('household', 'surname')
                                            ->getOptionLabelFromRecordUsing(fn ($record) => $record->name)
                                            ->searchable(['surname', 'address1'])
                                            ->preload()
                                            ->createOptionForm(fn (Get $get) => self::householdFields($get('surname')))
                                            ->editOptionForm(self::householdFields())
                                            ->editOptionModalHeading('Edit household (applies to everyone in it)'),
                                        TextEntry::make('family')
                                            ->label('Others in this household')
                                            ->state(function (Individual $record): HtmlString {
                                                $links = Individual::where('household_id', $record->household_id)
                                                    ->whereKeyNot($record->getKey())
                                                    ->orderBy('firstname')
                                                    ->get()
                                                    ->map(fn (Individual $person) => '<a class="underline" href="'
                                                        . e(IndividualResource::getUrl('edit', ['record' => $person])) . '">'
                                                        . e($person->fullname) . '</a>'
                                                        . ($person->cellphone ? ' · ' . e($person->cellphone) : ''));

                                                return new HtmlString($links->implode('<br>') ?: 'No one else');
                                            })
                                            ->hiddenOn('create'),
                                    ]),
                            ]),
                        Tab::make('Pastoral')
                            ->schema([
                                TextInput::make('groupleader')
                                    ->label('Group leader')
                                    ->numeric(),
                                TextInput::make('welcome_email')
                                    ->email(),                
                            ]),
                        Tab::make('Groups')
                            ->schema([
                                Select::make('groups')
                                    ->columnSpanFull()
                                    ->multiple()
                                    ->relationship('groups','groupname'),
                                    ]),
                        Tab::make('Admin')
                            ->schema([
                                Select::make('memberstatus')->label('Member status')
                                    ->selectablePlaceholder(false)
                                    ->options([
                                        '' => '',
                                        'member' => 'Member',
                                        'child' => 'Child',
                                        'non-member' => 'Non-member'
                                    ]),
                                TextInput::make('giving')
                                    ->label('Planned giving number')
                                    ->visible(fn (): bool => auth()->user()->can('Manage:Giving')),
                                TextEntry::make('giving_status')
                                    ->label('Planned giving status')
                                    ->state(fn (?Individual $record): string => filled($record?->giving) ? 'Recorded' : 'Blank')
                                    ->hidden(fn (): bool => auth()->user()->can('Manage:Giving')),
                                Textarea::make('notes')
                                    ->columnSpanFull(),            
                                Select::make('user_id')
                                    ->label('Login account')
                                    ->relationship('user', 'name')
                                    ->getOptionLabelFromRecordUsing(fn (User $record) => "{$record->name} ({$record->email})")
                                    ->searchable(['name', 'email'])
                                    ->preload()
                                    ->unique(ignoreRecord: true)
                                    ->validationMessages(['unique' => 'This login is already linked to another person.'])
                                    ->visible(fn (): bool => auth()->user()->hasRole('super_admin')),
                                TextInput::make('online')
                                    ->numeric(),
                                TextInput::make('nametag_exclude')
                                    ->numeric()                 
                            ])
                    ])
            ]);
    }

    private static function householdFields(?string $surname = null): array
    {
        return [
            TextInput::make('surname')
                ->label('Surname (used for sorting and to describe household)')
                ->default($surname)
                ->required(),
            TextInput::make('address1')->label('Address 1'),
            TextInput::make('address2')->label('Address 2'),
            TextInput::make('address3')->label('Address 3'),
            TextInput::make('homephone')->label('Phone'),
        ];
    }
}
