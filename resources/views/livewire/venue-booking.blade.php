<div>
    <h1 class="h3">Book a room for {{ $tenant->tenant }}</h1>

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error) <div>{{ $error }}</div> @endforeach
        </div>
    @endif

    @if ($step === 1)
        <label class="form-label">Room</label>
        <select class="form-select mb-2" wire:model.live="venue_id">
            <option value="">Choose a room</option>
            @foreach ($venues as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
        </select>

        <label class="form-label">Date (first date if repeating)</label>
        <input type="date" class="form-control mb-2" wire:model.live="date">
        @if ($busy)
            <div class="alert alert-warning">Already taken that day: {{ implode(', ', $busy) }}</div>
        @endif

        <div class="row mb-2">
            <div class="col"><label class="form-label">Start</label><input type="time" class="form-control" wire:model="start_time"></div>
            <div class="col"><label class="form-label">End</label><input type="time" class="form-control" wire:model="end_time"></div>
        </div>

        <label class="form-label">Repeats</label>
        <select class="form-select mb-2" wire:model.live="frequency">
            <option value="once">Does not repeat</option>
            <option value="weekly">Weekly</option>
            <option value="fortnightly">Fortnightly</option>
            <option value="monthly">Monthly, same weekday</option>
        </select>

        @if ($frequency !== 'once')
            <label class="form-label">Last date</label>
            <input type="date" class="form-control mb-2" wire:model="until">
        @endif

        <button class="btn btn-primary" wire:click="next">Next</button>
    @elseif ($step === 2)
        <label class="form-label">What is the booking for?</label>
        <input type="text" class="form-control mb-2" maxlength="191" wire:model="purpose">

        <label class="form-label">Expected number of people</label>
        <input type="number" class="form-control mb-2" min="1" wire:model="attendees">

        @foreach (config('booking.needs') as $need)
            <label class="form-check d-block"><input type="checkbox" class="form-check-input" value="{{ $need }}" wire:model="needs"> {{ $need }}</label>
        @endforeach

        <label class="form-label mt-2">Anything else?</label>
        <textarea class="form-control mb-2" wire:model="notes"></textarea>

        <button class="btn btn-secondary" wire:click="back">Back</button>
        <button class="btn btn-primary" wire:click="next">Next</button>
    @elseif ($step === 3)
        <p><strong>{{ $venues[$venue_id] ?? '' }}</strong>, {{ $start_time }} - {{ $end_time }}: {{ $purpose }}</p>

        <ul>
            @foreach ($review['free'] as $day) <li>{{ \Carbon\Carbon::parse($day)->format('D j M Y') }}</li> @endforeach
        </ul>

        @if ($review['taken'])
            <div class="alert alert-warning">
                Already taken, so these will not be requested:
                {{ collect($review['taken'])->map(fn ($day) => \Carbon\Carbon::parse($day)->format('j M Y'))->implode(', ') }}
            </div>
        @endif

        @if ($needsTerms)
            <label class="form-check d-block mb-2">
                <input type="checkbox" class="form-check-input" wire:model="acceptTerms">
                I accept the <a href="{{ config('booking.terms_url') }}" target="_blank">terms and conditions</a>
            </label>
        @endif

        <button class="btn btn-secondary" wire:click="back">Back</button>
        <button class="btn btn-primary" wire:click="submit" wire:loading.attr="disabled">Send request</button>
    @else
        <div class="alert alert-success">Your request has been sent. It is not confirmed until the office approves it.</div>
    @endif
</div>