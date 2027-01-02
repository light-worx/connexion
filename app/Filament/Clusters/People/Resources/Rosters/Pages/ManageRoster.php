<?php

namespace App\Filament\Clusters\People\Resources\Rosters\Pages;

use App\Filament\Clusters\People\Resources\Rosters\RosterResource;
use App\Models\Group;
use App\Models\Individual;
use App\Models\Roster;
use App\Models\Rostergroup;
use App\Models\Rosteritem;
use App\Models\Service;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Illuminate\Support\Facades\DB;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\HtmlString;
use Filament\Notifications\Notification;
use App\Jobs\SendSMS;
use App\Mail\ChurchMail;
use App\Mail\RosterMail;
use App\Models\Video;
use App\Reports\RosterReport;
use App\Services\BulksmsService;
use Filament\Actions\ActionGroup;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class ManageRoster extends Page implements HasForms
{
    use InteractsWithRecord, InteractsWithForms;

    protected static string $resource = RosterResource::class;

    protected string $view = 'filament.pages.manage-roster';

    protected ?string $subheading = 'Subtitle';

    public ?array $data;

    public $rostermonth;

    public $midweeks;

    public $count;

    public $credits, $smss;

    public function mount(int | string $record, $rostermonth): void
    {
        $this->record = $this->resolveRecord($record);
        $this->rostermonth = $rostermonth;
        $this->form->fill();
    }

    protected function getHeaderActions(): array
    {
        $schema = $this->constructPreviewSchema();
        if (intval(date('n')) & 1){
            $monthadd="+1 month";
            $rosterlabel = date('M') . ' and ' . date('M',strtotime($monthadd));
            $firstdate = date('Y-m-01');
            $nextrosterlabel = date('M', strtotime('+2 months')) . ' and ' . date('M',strtotime('+3 months'));
            $nextfirstdate = date('Y-m-01',strtotime('+2 months'));
        } else {
            $monthadd="-1 month";
            $rosterlabel = date('M',strtotime($monthadd)) . ' and ' . date('M');
            $firstdate = date('Y-m-01',strtotime('-1 month'));
            $nextrosterlabel = date('M',strtotime('+1 month')) . ' and ' . date('M',strtotime('+2 months'));
            $nextfirstdate = date('Y-m-01',strtotime('+1 month'));
        }
        return [
            Action::make('prev')
                ->action(fn () => self::changeMonth('prev'))
                ->icon('heroicon-m-backward')
                ->iconButton()
                ->url(function (Roster $record){
                    return route('filament.admin.people.resources.rosters.manage', [$record, date('Y-m-d',strtotime($this->rostermonth . ' - 1 month'))]);
                }),
            Action::make('next')
                ->action(fn () => self::changeMonth('next'))
                ->icon('heroicon-m-forward')
                ->iconButton()
                ->url(function (Roster $record){
                    return route('filament.admin.people.resources.rosters.manage', [$record, date('Y-m-d',strtotime($this->rostermonth . ' + 1 month'))]);
                }),
            ActionGroup::make([
                Action::make('emails')->label('Email ' . $rosterlabel . ' rosters')
                    ->requiresConfirmation()
                    ->action(fn () => self::sendRosterEmails($firstdate)),
                Action::make('nextemails')->label('Email ' . $nextrosterlabel . ' rosters')
                    ->requiresConfirmation()
                    ->action(fn () => self::sendRosterEmails($nextfirstdate))
                ])
                ->label('Email roster')
                ->icon('heroicon-m-envelope')
                ->color('primary')
                ->button(),
            Action::make('Preview messages')->label('Preview messages (' . date('j M',strtotime('next ' . $this->record->dayofweek)) . ')')
                ->modalHeading($this->record->roster . ": Preview messages")
                ->form($schema)
                ->modalSubmitActionLabel('Send messages')
                ->action(fn () => self::sendMessages()),
            Action::make('report')->label('View Roster')
                ->url(fn (): string => route('reports.roster', [
                    'roster' => $this->record,
                    'rosteryear' => date('Y',strtotime($this->data['firstofmonth'])), 
                    'rostermonth' => date('m',strtotime($this->data['firstofmonth']))
                ]))
        ];
    }

    protected function constructPreviewSchema(){
        $record=$this->record;
        $rosterdate =date('Y-m-d',strtotime('next ' . $record->dayofweek));
        $schema=[TextEntry::make('PreviewDate')->state(new HtmlString('<b>' . date('l d F Y',strtotime($rosterdate)) . '</b>'))->label('')];
        $rosteritems = Rosteritem::with('individuals','rostergroup.group')->where('rosterdate',$rosterdate)->whereHas('rostergroup', function ($q) use ($record) {
            $q->where('roster_id',$record->id);
        })->get();
        $data['ridata']=array();
        $messages = "";
        foreach ($rosteritems as $ri){
            foreach ($ri->individuals as $indiv){
                if ($indiv->cellphone){
                    $msg = $indiv->firstname . ", " . $record->message . " (" . $ri->rostergroup->group->groupname . ")";
                    if ($ri->rostergroup->extrainfo=="reading"){
                        $reading = Service::where('servicedate',$rosterdate)->where('servicetime',$record->sundayservice)->first();
                        if (isset($reading->reading)){
                            $msg = $msg . " Reading: " . $reading->reading;
                        }
                    }
                    $this->data['ridata'][$ri->rostergroup->group->groupname][$indiv->cellphone]=$msg;
                    $this->data['allmessages'][$indiv->cellphone]=$msg;
                    $messages = $messages . $indiv->cellphone . ": " . $msg . "<br>";
                }
            }
        }
        $schema[] = TextEntry::make('Bulksms Credits')->label('')->state(function (){
            $this->smss = new BulksmsService(setting('services.bulksms_clientid'), setting('services.bulksms_api_secret'));
            $this->credits = $this->smss->get_credits();
            return "Available BulkSMS credits: " . $this->credits;
        });
        $schema[] = TextEntry::make('Preview')->state(new HtmlString($messages))->label('');
        return $schema;
    }

    public function sendMessages() {
        if ($this->credits >= count($this->data['allmessages'])) {
            SendSMS::dispatch($this->data['allmessages']);
            if (count($this->data['allmessages']) > 1){
                Notification::make('SMS sent')->title('SMSes sent to ' . count($this->data['allmessages']) . ' individuals')->send();
            } elseif (count($this->data['allmessages'])==1) {
                Notification::make('SMS sent')->title('SMS sent to 1 individual')->send();
            }
        } else {
            Notification::make('failurenote')->title('Insufficient credits - please top up your BulkSMS account')->send();
        }
    }
    
    public function sendRosterEmails($firstday): void
    {
        $start = \Carbon\Carbon::parse($firstday)->startOfMonth();
        $title = $start->format('F') . ' and ' . $start->copy()->addMonth()->format('F Y');

        $pdfs = [];
        foreach ([$start, $start->copy()->addMonth()] as $month) {
            $report = (new RosterReport())->setRoster($this->record, $month->year, $month->month);
            $report->generate();
            $pdfs["Roster {$month->format('F Y')}.pdf"] = base64_encode($report->Output('S'));
        }

        $rostergroups = Rostergroup::with('group.individuals')->where('roster_id', $this->record->id)->get();
        $groups = $rostergroups->pluck('group')->filter();
        $people = $groups->flatMap->individuals->unique('id');
        $sent = 0;

        foreach ($people->filter(fn ($p) => filled($p->email)) as $person) {
            $body = "Hi {$person->firstname},\n\nThank you for your willingness to serve. Attached is the roster for {$title}.\n";

            foreach ($groups->filter(fn ($g) => $g->individuals->contains('id', $person->id)) as $group) {
                $body .= "\n**{$group->groupname}**\n\nIf you can't serve on a day, please arrange a swap with a team member:\n\n";

                foreach ($group->individuals->where('id', '!=', $person->id) as $mate) {
                    $body .= "* {$mate->fullname} {$mate->cellphone}\n";
                }
            }

            $videoIds = $rostergroups->where('group_id', $group->id)->pluck('videos')->flatten()->filter();
            $videos = Video::whereIn('id', $videoIds)->get();

            if ($videos->isNotEmpty()) {
                $body .= "\nIf you're new to the team, or haven't seen them yet, these training videos may help:\n\n";

                foreach ($videos as $video) {
                    $body .= "* [{$video->title}]({$video->url})\n";
                }
            }

            $body .= "\nMay God bless you as you serve. Thank you!";

            Mail::to($person->email)->queue(new RosterMail("{$title} Roster: {$this->record->roster}", $body, $pdfs));
            $sent++;
        }

        Notification::make()
            ->title("Emails queued: {$sent}, no address: " . ($people->count() - $sent))
            ->success()->send();
    }

    protected function getWeeks($firstofmonth)
    {
        $weeks=array();
        $thismonth=date('Y-m',strtotime($firstofmonth));
        $this->data['prev']=date('M Y',strtotime($thismonth . '-01 -1 month'));
        $this->data['next']=date('M Y',strtotime($thismonth . '-01 +1 month'));
        for ($i=1;$i<=7;$i++){
            if (date('l',strtotime($thismonth . "-" . $i)) == $this->record->dayofweek) {
                $weeks[]=date('Y-m-d',strtotime($thismonth . "-" . $i));
            }
        }
        for ($j=1;$j<=4;$j++){
            if ((count($weeks)) && ($thismonth==date('Y-m',strtotime($weeks[0] . ' + ' . $j . ' week')))){
                $weeks[]=date('Y-m-d',strtotime($weeks[0] . ' + ' . $j . ' week'));
            }
        }

        $url = "https://methodist.church.net.za/api/public/societies/" . setting('society_id') . "/midweeks/" . date('Y',strtotime($thismonth));
        $response = Http::timeout(10)->get($url);
        $this->midweeks = $response->json('midweeks', []);
        $monthYear = isset($weeks[0]) ? substr($weeks[0], 0, 7) : null; // e.g. "2026-06"
        if ($monthYear) {
            foreach ($this->midweeks as $name => $date) {
                if (substr($date, 0, 7) === $monthYear) {
                    $weeks[] = $date;
                }
            }
            
            // Re-sort chronologically after inserting
            sort($weeks);
        }
        $this->data['columns']=1+count($weeks);
        return array_values($weeks);
    }

    private static function updateIndivs($state, $rosterdate, $rostergroup){
        $ri = Rosteritem::where('rosterdate',$rosterdate)->where('rostergroup_id',$rostergroup)->first();
        if (isset($ri->id)){
            DB::table('individual_rosteritem')->where('rosteritem_id',$ri->id)->delete();
        } else {
            $ri = Rosteritem::create([
                'rostergroup_id' => $rostergroup,
                'rosterdate' => $rosterdate
            ]);
        }
        if (is_array($state)){
            foreach ($state as $indiv){
                DB::table('individual_rosteritem')->insert([
                    'individual_id' => $indiv,
                    'rosteritem_id' => $ri->id
                ]);
            }
        } else {
            if (isset($state)){
                DB::table('individual_rosteritem')->insert([
                    'individual_id' => $state,
                    'rosteritem_id' => $ri->id
                ]);
            }
        }
    }

    public function getIndivs($rg, $wk){
        $rosteritem=Rosteritem::with('individuals')->where('rosterdate',$wk)->where('rostergroup_id',$rg)->first();
        $ridat=array();
        if ($rosteritem){
            if (isset($rosteritem->individuals)){
                foreach ($rosteritem->individuals as $indiv){
                    $ridat[]=$indiv->id;
                }
            }
        }
        return $ridat;
    }

    public function form(Schema $form): Schema
    {
        $schema = array();
        $roster=Roster::find($this->record->id);
        if (!isset($this->data['firstofmonth'])){
            $this->data['firstofmonth'] = date('Y-m-01',strtotime($this->rostermonth));
        }
        $this->subheading = $this->record->roster;
        $rostergroups = Rostergroup::with('group.individuals')->where('roster_id',$this->record->id)->get()->sortBy('group.groupname');
        $weeks=$this->getWeeks($this->data['firstofmonth']);
        $rosterday=Roster::find($this->record->id)->dayofweek;
        foreach ($weeks as $ndx=>$label){
            if ($ndx==0){
                $schema[] = TextEntry::make('blank')->hiddenLabel(true);
            }
            $this->data['week' . $ndx] = $label;
            if (date('l',strtotime($label))<>$rosterday){
                $schema[] = TextInput::make('week' . $ndx)
                    ->label(array_flip($this->midweeks)[$label])
                    ->live()
                    ->default($label)
                    ->readonly();    
            } else {
                $schema[] = TextInput::make('week' . $ndx)->hiddenLabel(true)
                            ->live()
                            ->default($label)
                            ->readonly();
            }
            
        }
        foreach ($rostergroups as $ndx=>$rg) {
            $this->data['rgs'][]=$rg->id;
            $schema[] = TextEntry::make($rg->group->groupname)->state($rg->group->groupname)->hiddenLabel(true);
            $members=[];
            foreach ($rg->group->individuals as $indiv){
                if ($roster->sundayservice){
                    if (($indiv->pivot->categories) and (in_array($roster->sundayservice,json_decode($indiv->pivot->categories)))){
                        $members[$indiv->id] = $indiv->firstname . " " . $indiv->surname;        
                    }
                } else {
                    $members[$indiv->id] = $indiv->firstname . " " . $indiv->surname;
                }
            }
            foreach ($weeks as $wno=>$week){
                $onduty=array();
                $onduty=$this->getIndivs($rg->id,$week);
                if ($rg->maxpeople==1){
                    if ((isset($onduty)) && count($onduty)){
                        $ind = $onduty[0];
                    } else {
                        $ind=0;
                    }
                    $schema[] = Select::make('select_' . $wno . "_" . $rg->id)
                        ->hiddenLabel(true)
                        ->options($members)
                        ->default($ind)
                        ->live()
                        ->placeholder('')
                        ->afterStateUpdated(fn ($state) => self::updateIndivs($state, $week, $rg->id));
                } else {
                    if (isset($onduty)){
                        $ind = $onduty;
                    } else {
                        $ind=[];
                    }
                    $schema[] = Select::make('select_' . $wno . "_" . $rg->id)
                        ->hiddenLabel(true)
                        ->multiple()
                        ->options($members)
                        ->maxItems($rg->maxpeople)
                        ->default($ind)
                        ->live()
                        ->placeholder('')
                        ->afterStateUpdated(fn ($state) => self::updateIndivs($state, $week, $rg->id));
                }
            }
        }
        return $form
            ->schema($schema)
            ->columns($this->data['columns'])
            ->statePath('data');
    }

}