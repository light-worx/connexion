<?php

namespace App\Filament\Clusters\Property\Resources\BookingRequests\Tables;

use App\Models\BookingRequest;
use App\Models\BookingRequestDate;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class BookingRequestsTable
{
    private const STATUSES = [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'declined' => 'Declined',
        'cancelled' => 'Cancelled',
    ];

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('tenant.tenant')->label('Venue user')->searchable(),
                TextColumn::make('venue.venue'),
                TextColumn::make('dates_min_date')->label('First date')->min('dates', 'date')->date('j M Y')->sortable(),
                TextColumn::make('dates_count')->label('Dates')->counts('dates'),
                TextColumn::make('start_time')->label('Time')
                    ->formatStateUsing(fn (BookingRequest $record) => substr($record->start_time, 0, 5).' - '.substr($record->end_time, 0, 5)),
                TextColumn::make('purpose')->wrap(),
                TextColumn::make('status')->badge()
                    ->color(fn (string $state) => match ($state) {
                        'pending' => 'warning', 'approved' => 'success', 'declined' => 'danger', default => 'gray',
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options(self::STATUSES)->default('pending'),
            ])
            ->recordActions([
                Action::make('details')
                    ->icon('heroicon-o-eye')
                    ->schema([
                        TextEntry::make('contact')
                            ->state(fn (BookingRequest $record) => trim($record->tenant->contact.' '.$record->tenant->phone.' '.$record->tenant->email)),
                        TextEntry::make('attendees')->state(fn (BookingRequest $record) => $record->attendees ?? '-'),
                        TextEntry::make('requirements')
                            ->state(fn (BookingRequest $record) => implode(', ', Arr::flatten($record->requirements ?? [])) ?: '-'),
                        TextEntry::make('dates')->listWithLineBreaks()
                            ->state(fn (BookingRequest $record) => $record->dates
                                ->map(fn (BookingRequestDate $row) => $row->date->format('D j M Y').' ('.$row->status.')')->all()),
                    ])
                    ->modalSubmitAction(false),

                Action::make('approve')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->authorize('update')
                    ->visible(fn (BookingRequest $record) => $record->status === 'pending')
                    ->schema([
                        CheckboxList::make('skip')
                            ->label('Dates to leave out')
                            ->helperText('Clashing dates are already ticked.')
                            ->options(fn (BookingRequest $record) => self::dateOptions($record, 'pending'))
                            ->default(fn (BookingRequest $record) => self::clashingIds($record))
                            ->columns(2),
                    ])
                    ->action(fn (BookingRequest $record, array $data, Action $action) => self::attempt(
                        $action,
                        'Request reviewed',
                        fn () => app(BookingService::class)->approve($record, auth()->user(), $data['skip'] ?? []),
                    )),

                Action::make('decline')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->authorize('update')
                    ->visible(fn (BookingRequest $record) => $record->status === 'pending')
                    ->schema([Textarea::make('reason')->required()])
                    ->action(fn (BookingRequest $record, array $data, Action $action) => self::attempt(
                        $action,
                        'Request declined',
                        fn () => app(BookingService::class)->decline($record, auth()->user(), $data['reason']),
                    )),

                Action::make('cancelDates')
                    ->label('Cancel dates')
                    ->icon('heroicon-o-trash')
                    ->color('gray')
                    ->authorize('update')
                    ->visible(fn (BookingRequest $record) => $record->status === 'approved')
                    ->schema([
                        CheckboxList::make('dates')
                            ->options(fn (BookingRequest $record) => self::dateOptions($record, 'approved'))
                            ->bulkToggleable()
                            ->required()
                            ->columns(2),
                    ])
                    ->action(fn (BookingRequest $record, array $data, Action $action) => self::attempt(
                        $action,
                        'Dates cancelled',
                        fn () => $record->dates()->whereKey($data['dates'])->get()
                            ->each(fn (BookingRequestDate $row) => app(BookingService::class)->cancelDate($row)),
                    )),
            ]);
    }

    /** Upcoming dates only for cancelling; all pending dates for approval. */
    private static function dateOptions(BookingRequest $record, string $status): array
    {
        return $record->dates()->where('status', $status)
            ->when($status === 'approved', fn ($query) => $query->whereDate('date', '>=', today()))
            ->get()
            ->mapWithKeys(fn (BookingRequestDate $row) => [$row->id => $row->date->format('D j M Y')])
            ->all();
    }

    private static function clashingIds(BookingRequest $record): array
    {
        $rows = $record->dates()->where('status', 'pending')->get();

        $clashes = app(AvailabilityService::class)->clashes(
            $record->venue_id,
            $rows->map(fn (BookingRequestDate $row) => $row->date->toDateString())->all(),
            $record->start_time,
            $record->end_time,
            includePending: false,
        );

        return $rows->filter(fn (BookingRequestDate $row) => in_array($row->date->toDateString(), $clashes))
            ->pluck('id')->all();
    }

    private static function attempt(Action $action, string $success, Closure $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            $action->halt();
        }

        Notification::make()->title($success)->success()->send();
    }
}