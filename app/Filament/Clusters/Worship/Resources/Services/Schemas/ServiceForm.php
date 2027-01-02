<?php

namespace App\Filament\Clusters\Worship\Resources\Services\Schemas;

use App\Filament\Clusters\Worship\Resources\MediaFiles\MediaFileResource;
use App\Filament\Clusters\Worship\Resources\MediaGroups\MediaGroupResource;
use App\Models\BibleVersion;
use App\Models\MediaFile;
use App\Models\MediaGroup;
use App\Models\Person;
use App\Models\Prayer;
use App\Models\Service;
use App\Models\Setitem;
use App\Models\Song;
use App\Models\Tag;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Hugomyb\FilamentMediaAction\Actions\MediaAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ServiceForm
{
    /** The kinds of set item, shared by the "add" and "edit" dialogs. */
    private static function itemTypes(): array
    {
        return [
            'song' => 'Song',
            'prayer' => 'Liturgy',
            'bible' => 'Bible text',
            'media' => 'Single image or video',
            'mediagroup' => 'Slideshow',
            'sermon' => 'Sermon',
            'other' => 'Other',
        ];
    }

    /** Options for the "Select content" list, for the types that have one. */
    private static function contentOptions(?string $type): array
    {
        return match ($type) {
            'song' => Song::orderBy('title')->pluck('title', 'id')->toArray(),
            'prayer' => Prayer::orderBy('title')->pluck('title', 'id')->toArray(),
            'media' => MediaFile::orderBy('title')->pluck('title', 'id')->toArray(),
            'bible' => BibleVersion::orderBy('abbreviation')->pluck('abbreviation', 'id')->toArray(),
            default => [],
        };
    }

    public static function configure(Schema $schema): Schema
    {
        $isCreate = $schema->getOperation() === 'create';

        return $schema
            ->components([
                Tabs::make('Add New Service')->columnSpanFull()->tabs([
                    Tab::make('Order of service')->columns(2)->schema([
                        DatePicker::make('servicedate')
                            ->native(false)
                            ->displayFormat('Y-m-d')
                            ->format('Y-m-d')
                            ->label('Service date')
                            ->default(date('Y-m-d', strtotime('Sunday')))
                            ->live(onBlur: true)
                            ->required(),
                        Select::make('servicetime')
                            ->required()
                            ->label('Service time')
                            ->options(function (Get $get) use ($isCreate) {
                                $sd = substr($get('servicedate'), 0, 10);
                                $servicetimes = setting('services');
                                if ($get('add_extra_service_times')) {
                                    $servicetimes = array_merge($servicetimes, setting('custom_service_times'));
                                }
                                if ($isCreate) {
                                    $services = Service::where('servicedate', $sd)->get();
                                    foreach ($services as $service) {
                                        if (($key = array_search($service->servicetime, $servicetimes)) !== false) {
                                            unset($servicetimes[$key]);
                                        }
                                    }
                                }
                                $sarray = [];
                                foreach ($servicetimes as $st) {
                                    $sarray[$st] = $st;
                                }
                                asort($sarray);
                                return $sarray;
                            })
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get, $state) {
                                $url = 'https://methodist.church.net.za/preacher/'.setting('services.society_id').'/'.$state.'/'.substr($get('servicedate'), 0, 10);
                                $response = Http::get($url);
                                $fullname = $response->body();
                                $preacher = Person::where(DB::raw('concat(firstname," ",surname)'), '=', $fullname)->first();
                                if ($preacher) {
                                    $set('person_id', $preacher->id);
                                }
                            })
                            ->placeholder(''),
                        TextInput::make('reading')
                            ->default(function (Get $get) {
                                $sd = substr($get('servicedate'), 0, 10);
                                $service = Service::where('servicedate', $sd)->first();
                                if ($service) {
                                    return $service->reading;
                                }
                            })
                            ->required()
                            ->maxLength(191),
                        Select::make('series_id')
                            ->placeholder('')
                            ->relationship(name: 'series', titleAttribute: 'series')
                            ->default(function (Get $get) {
                                $sd = substr($get('servicedate'), 0, 10);
                                $service = Service::where('servicedate', $sd)->first();
                                if ($service) {
                                    return $service->series_id;
                                }
                            }),
                        Checkbox::make('add_extra_service_times')->label('Use non-standard service time')
                            ->live()
                            ->afterStateHydrated(function ($component, $record) {
                                if (is_null($record)) {
                                    $component->state(false);
                                } else {
                                    if (in_array($record->servicetime, setting('services'))) {
                                        $component->state(false);
                                    } else {
                                        $component->state(true);
                                    }
                                }
                            }),
                        Checkbox::make('include_planner_items')
                            ->label('Include planner items for this date')
                            ->hiddenOn('edit')
                            ->default(true),
                        Actions::make([
                            Action::make('addSetItem')
                                ->label('Add new set item')
                                ->icon('heroicon-o-plus')
                                ->schema([
                                    Select::make('content_type')
                                        ->label('Type')
                                        ->options(self::itemTypes())
                                        ->default('song')
                                        ->required()
                                        ->live()
                                        ->afterStateUpdated(function ($state, Set $set, $record) {
                                            // A different type means a different kind of content: start afresh.
                                            $set('content_id', $state === 'bible'
                                                ? BibleVersion::where('is_default', true)->value('id')
                                                : null);
                                            $set('subtitle', null);
                                            $set('song_version_id', null);
                                            if ($state === 'sermon') {
                                                $set('subtitle', 'Michael Bishop');
                                            }
                                        }),
                                    // Songs, prayers, single media and Bible versions
                                    Select::make('content_id')
                                        ->label('Select content')
                                        ->searchable()
                                        ->live()
                                        ->options(fn (Get $get) => self::contentOptions($get('content_type')))
                                        ->visible(fn (Get $get) => in_array($get('content_type'), ['song', 'prayer', 'media', 'bible']))
                                        ->hintAction(fn (Get $get) => $get('content_type') === 'media'
                                            ? Action::make('manageMedia')
                                                ->label('Upload or manage media')
                                                ->icon('heroicon-o-arrow-up-tray')
                                                ->url(MediaFileResource::getUrl('index'))
                                                ->openUrlInNewTab()
                                            : null)
                                        ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                            if ($get('content_type') === 'song' && $state) {
                                                $song = Song::find($state);
                                                $set('subtitle', $song?->firstline);
                                                $set('song_version_id', null);
                                            }
                                        }),
                                    SongVersionSelect::make(),
                                    // Media groups: choose, create or edit (including the images and clips in it)
                                    MediaGroupResource::picker('content_id')
                                        ->visible(fn (Get $get) => $get('content_type') === 'mediagroup'),
                                    TextInput::make('title')
                                        ->label(fn (Get $get) => $get('content_type') === 'bible' ? 'Reference (e.g. John 1:1-10)' : 'Title')
                                        ->required(fn (Get $get) => $get('content_type') === 'bible')
                                        ->visible(fn (Get $get) => in_array($get('content_type'), ['other', 'bible']))
                                        ->default(''),
                                    Hidden::make('service_id')->default(fn ($record) => $record->id),
                                    TextInput::make('subtitle')->label('Optional note'),
                                ])
                                ->action(function (array $data, $livewire) {
                                    // Create new Setitem
                                    if (isset($data['title'])) {
                                        $title = $data['title'];
                                    } elseif ($data['content_type'] == 'sermon') {
                                        $title = 'Sermon';
                                    } else {
                                        $title = null;
                                    }
                                    $setitem = Setitem::create([
                                        'service_id' => $data['service_id'],
                                        'content_type' => $data['content_type'],
                                        'title' => $title,
                                        'content_id' => $data['content_id'] ?? null,
                                        'song_version_id' => ($data['content_type'] ?? null) === 'song' ? ($data['song_version_id'] ?? null) : null,
                                        'subtitle' => $data['subtitle'] ?? null,
                                        'sort_order' => Setitem::where('service_id', $data['service_id'])->count(),
                                    ]);
                                    $livewire->refreshFormData(['setitems']);
                                }),
                        ]),
                        Repeater::make('setitems')
                            ->relationship('setitems')
                            ->hiddenLabel(true)
                            ->columnSpan(2)
                            ->live()
                            ->orderColumn('sort_order')
                            ->defaultItems(0)
                            ->addable(false)
                            ->table([
                                TableColumn::make('title')->hiddenHeaderLabel(),
                                TableColumn::make('Extra details'),
                            ])
                            ->schema([
                                TextEntry::make('title')
                                    ->icon(function ($record) {
                                        if ($record) {
                                            switch ($record->content_type) {
                                                case 'song':
                                                    return 'heroicon-o-musical-note';
                                                case 'bible':
                                                    return 'heroicon-o-book-open';
                                                case 'prayer':
                                                    return 'heroicon-o-microphone';
                                                case 'media':
                                                    return 'heroicon-o-photo';
                                                case 'mediagroup':
                                                    return 'heroicon-o-video-camera';
                                                default:
                                                    return '';
                                            }
                                        }
                                        return '';
                                    })
                                    ->state(function (Setitem $record) {
                                        if ($record) {
                                            switch ($record->content_type) {
                                                case 'song':
                                                    $song = Song::find($record->content_id);
                                                    return $song
                                                        ? $song->title.($record->songVersion ? " ({$record->songVersion->name})" : '')
                                                        : 'Unknown song';
                                                case 'prayer':
                                                    $prayer = Prayer::find($record->content_id);
                                                    return $prayer ? $prayer->title : 'Unknown liturgy';
                                                case 'media':
                                                    $file = MediaFile::find($record->content_id);
                                                    return $file ? $file->title : 'Unknown media';
                                                case 'mediagroup':
                                                    $group = MediaGroup::withCount('items')->find($record->content_id);
                                                    return $group ? $group->title.' ('.$group->items_count.')' : 'Unknown group';
                                                default:
                                                    return $record->title;
                                            }
                                        }
                                        return '';
                                    })
                                    ->hiddenLabel(),
                                TextEntry::make('subtitle')->hiddenLabel(),
                                Hidden::make('id'),
                            ])
                            ->deleteAction(
                                fn (Action $action) => $action
                                    ->after(function (array $arguments) {
                                        $id = str_replace('record-', '', $arguments['item']);
                                        Setitem::find($id)?->delete();
                                    })
                            )
                            ->extraItemActions([
                                // View linked content if it exists
                                Action::make('viewItem')
                                    ->icon('heroicon-o-link')
                                    ->visible(function (array $arguments, Repeater $component) {
                                        $itemData = $component->getRawItemState($arguments['item']);
                                        $type = $itemData['content_type'] ?? null;
                                        if (! $type || empty($itemData['content_id'])) {
                                            return false;
                                        }

                                        return in_array($type, ['song', 'prayer', 'media', 'mediagroup']);
                                    })
                                    ->url(function (array $arguments, Repeater $component) {
                                        $itemData = $component->getRawItemState($arguments['item']);

                                        return match ($itemData['content_type']) {
                                            'song' => route('filament.admin.worship.resources.songs.edit', ['record' => $itemData['content_id']]),
                                            'prayer' => route('filament.admin.worship.resources.prayers.edit', ['record' => $itemData['content_id']]),
                                            'media' => MediaFileResource::getUrl('index'),
                                            'mediagroup' => MediaGroupResource::getUrl('index'),
                                            default => null,
                                        };
                                    })
                                    ->openUrlInNewTab(),

                                // Edit note / type / content
                                Action::make('editSetitem')
                                    ->icon('heroicon-o-pencil-square')
                                    ->fillForm(function (array $arguments, Repeater $component) {
                                        $row = $component->getRawItemState($arguments['item']);
                                        $setitem = Setitem::find($row['id']);
                                        if (! $setitem) {
                                            return [];
                                        }

                                        return [
                                            'id' => $setitem->id,
                                            'content_type' => $setitem->content_type,
                                            'content_id' => $setitem->content_id,
                                            'title' => $setitem->title,
                                            'subtitle' => $setitem->subtitle,
                                            'song_version_id' => $setitem->song_version_id,
                                        ];
                                    })
                                    ->schema([
                                        Select::make('content_type')
                                            ->label('Type')
                                            ->options(self::itemTypes())
                                            ->live()
                                            ->afterStateUpdated(function (Set $set) { 
                                                $set('song_version_id', null);
                                                $set('content_id', null); 
                                            }),

                                        Select::make('content_id')
                                            ->label('Select content')
                                            ->searchable()
                                            ->live()
                                            ->options(fn (Get $get) => self::contentOptions($get('content_type')))
                                            ->visible(fn (Get $get) => in_array($get('content_type'), ['song', 'prayer', 'media', 'bible']))
                                            ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                                if ($get('content_type') == 'song' && $state) {
                                                    $song = Song::find($state);
                                                    $set('subtitle', $song->firstline ?? '');
                                                    $set('song_version_id', null);
                                                }
                                            }),
                                        SongVersionSelect::make(),
                                        MediaGroupResource::picker('content_id')
                                            ->visible(fn (Get $get) => $get('content_type') === 'mediagroup'),
                                        TextInput::make('title')
                                            ->label(fn (Get $get) => $get('content_type') === 'bible' ? 'Reference (e.g. John 1:1-10)' : 'Title')
                                            ->required(fn (Get $get) => $get('content_type') === 'bible')
                                            ->visible(fn (Get $get) => in_array($get('content_type'), ['other', 'bible'])),
                                        Hidden::make('id')->default(fn (Get $get) => $get('id')),
                                        TextInput::make('subtitle')->label('Optional note'),
                                    ])
                                    ->action(function (array $data, callable $set) {
                                        $type = $data['content_type'] ?? null;
                                        $update = [
                                            'subtitle' => $data['subtitle'] ?? null,
                                            'content_type' => $type,
                                            'content_id' => $data['content_id'] ?? null,
                                            'song_version_id' => ($data['content_type'] ?? null) === 'song' ? ($data['song_version_id'] ?? null) : null,
                                        ];
                                        // Songs, prayers, media and groups take their title from the content itself.
                                        $update['title'] = match ($type) {
                                            'other', 'bible' => $data['title'] ?? null,
                                            'sermon' => 'Sermon',
                                            default => null,
                                        };
                                        Setitem::whereKey($data['id'])->update($update);

                                        // Update repeater state so UI refreshes
                                        $set('subtitle', $data['subtitle'] ?? null);
                                    }),

                            ]),
                    ]),
                    Tab::make('Sermon')->columns(2)->schema([
                        Select::make('person_id')
                            ->label('Preacher')
                            ->relationship(
                                name: 'person',
                                modifyQueryUsing: fn (Builder $query) => $query->orderBy('firstname')->orderBy('surname'),
                            )
                            ->getOptionLabelFromRecordUsing(fn (Model $record) => "{$record->firstname} {$record->surname}")
                            ->createOptionForm([
                                TextInput::make('slug')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('firstname')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('surname')
                                    ->required()
                                    ->maxLength(255),
                                Textarea::make('bio')
                                    ->columnSpanFull(),
                                FileUpload::make('image')
                                    ->image(),
                                TextInput::make('role')
                                    ->required()
                                    ->maxLength(255),
                                Toggle::make('active'),
                            ]),
                        TextInput::make('sermon_title')
                            ->label('Sermon title')
                            ->maxLength(255),
                        TextInput::make('video')
                            ->suffixAction(MediaAction::make('showVideo')
                                ->icon('heroicon-m-video-camera')
                                ->media(function (Get $get) {
                                    return 'https://youtube.com/watch?v='.$get('video');
                                })
                            ),
                        TextInput::make('audio')
                            ->suffixAction(MediaAction::make('playAudio')
                                    ->icon('heroicon-m-musical-note')
                                    ->media(fn (Get $get) => $get('audio'))
                            ),
                        Select::make('tags')
                            ->multiple()
                            ->options(fn () => Tag::where('type', 'service')->pluck('name', 'id'))
                            ->preload()
                            ->searchable()
                            ->createOptionForm([
                                    Grid::make()
                                        ->columns(2)
                                        ->schema([
                                            TextInput::make('name')
                                                ->live(onBlur: true)
                                                ->afterStateUpdated(fn (Set $set, ?string $state) => $set('slug', Str::slug($state)))
                                                ->required(),
                                            TextInput::make('type')
                                                ->default('service')
                                                ->readonly()
                                                ->required(),
                                            TextInput::make('slug')
                                                ->required(),
                                        ]),
                                ])
                            ->createOptionUsing(function (array $data): int {
                                $tag = Tag::create($data);

                                return $tag->id;
                            })
                            ->saveRelationshipsUsing(function ($component, $state, $record) {
                                $record->tags()->sync($state ?? []);
                            })
                            ->dehydrated(false),
                    ]),
                ]),
            ]);
    }
}
