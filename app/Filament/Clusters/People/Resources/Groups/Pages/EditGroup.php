<?php

namespace App\Filament\Clusters\People\Resources\Groups\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\EditRecord;
use App\Filament\Clusters\People\Resources\Groups\GroupResource;
use Filament\Resources\Pages\Enums\ContentTabPosition;
use App\Jobs\SendSMS;
use App\Mail\GroupMail;
use App\Models\Individual;
use App\Services\BulksmsService;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

class EditGroup extends EditRecord
{
    protected static string $resource = GroupResource::class;

    public ?string $activeRelationManager = '1';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('groupSms')->label('Group SMS')
                ->modalDescription(fn () => $this->members()->filter(fn ($p) => $this->cell($p))->count()
                    . ' of ' . $this->members()->count() . ' members have a usable cellphone number.')
                ->schema([Textarea::make('message')->required()->maxLength(480)])
                ->modalSubmitActionLabel('Send')
                ->action(fn (array $data) => $this->sendSms($data)),
            Action::make('groupEmail')->label('Group email')
                ->modalDescription(fn () => $this->members()->filter(fn ($p) => filled($p->email))->count()
                    . ' of ' . $this->members()->count() . ' members have an email address.')
                ->schema([
                    TextInput::make('subject')->required(),
                    FileUpload::make('attachment')->disk('local')->directory('attachments')
                        ->storeFileNamesIn('attachment_name')->maxSize(10240),
                    MarkdownEditor::make('body')->required(),
                ])
                ->modalSubmitActionLabel('Send')
                ->action(fn (array $data) => $this->sendEmail($data)),
            Action::make('Group report')->url(fn (): string => route('reports.group', ['id' => $this->record])),
            DeleteAction::make()
                ->hidden(fn () => $this->record->rostergroups()->exists()),
        ];
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabPosition(): ?ContentTabPosition
    {
        return ContentTabPosition::After;
    }

    private function members(): Collection
    {
        return $this->record->groupmembers()->whereHas('individual')->with('individual')->get()->pluck('individual');
    }

    private function cell(Individual $person): ?string
    {
        return (new BulksmsService(null, null))->normaliseCell((string) $person->cellphone);
    }

    private function sendSms(array $data): void
    {
        $messages = $this->members()
            ->map(fn ($p) => $this->cell($p))
            ->filter()
            ->mapWithKeys(fn ($number) => [$number => $data['message']])
            ->all();

        if ($messages) {
            SendSMS::dispatch($messages);
        }

        Notification::make()->title('SMS queued for ' . count($messages) . ' number(s)')->success()->send();
    }

    private function sendEmail(array $data): void
    {
        $emails = $this->members()->pluck('email')->filter()->unique();

        foreach ($emails as $email) {
            Mail::to($email)->queue(new GroupMail(
                $data['subject'], $data['body'], auth()->user()->email,
                $data['attachment'] ?? null, $data['attachment_name'] ?? null,
            ));
        }

        Notification::make()->title('Email queued for ' . $emails->count() . ' address(es)')->success()->send();
    }
}
