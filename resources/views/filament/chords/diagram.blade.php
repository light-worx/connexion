@php
    $strings = collect(['s6', 's5', 's4', 's3', 's2', 's1'])->map(fn ($s) => (string) $get($s));
    $fret = (int) $get('fret');
    $rows = 4;
@endphp

<svg viewBox="0 0 140 {{ 35 + $rows * 24 }}" width="200" style="margin: auto"
     fill="currentColor" stroke="currentColor">
    @foreach (range(0, $rows) as $row)
        <line x1="30" x2="120" y1="{{ 25 + $row * 24 }}" y2="{{ 25 + $row * 24 }}"
              stroke-width="{{ $row === 0 && $fret === 0 ? 4 : 1 }}" />
    @endforeach

    @if ($fret > 0)
        <text x="8" y="41" font-size="12" stroke="none">{{ $fret }}</text>
    @endif

    @foreach ($strings as $i => $value)
        @php $x = 30 + $i * 18; @endphp
        <line x1="{{ $x }}" x2="{{ $x }}" y1="25" y2="{{ 25 + $rows * 24 }}" />

        @if ($value === 'x')
            <text x="{{ $x }}" y="17" font-size="13" text-anchor="middle" stroke="none">×</text>
        @elseif ($value === '0')
            <circle cx="{{ $x }}" cy="13" r="4" fill="none" />
        @elseif (is_numeric($value))
            @php $position = $fret > 0 ? $value - $fret + 1 : $value; @endphp
            @if ($position > 0)
                <circle cx="{{ $x }}" cy="{{ 13 + $position * 24 }}" r="7" />
            @endif
        @endif
    @endforeach
</svg>