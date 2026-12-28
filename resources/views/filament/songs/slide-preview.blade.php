{{--
    Presenter preview for a song.
    Mirrors go/connexion-present/web/output.html: a 1920x1080 stage (scaled to fit),
    the same margins and type, and the same "shrink until it fits" rule.
    If you change the styling there, change it here too.

    Variables: $slides, $unknown, $unused
--}}
<div
    wire:key="song-preview-{{ md5(json_encode([$slides, $unknown, $unused])) }}"
    x-data="{
        look: $persist({ font: 'Segoe UI', size: 80, bg: '#000000', fg: '#ffffff' }).as('song-preview-look'),

        draw(card) {
            const frame = card.querySelector('.sp-frame');
            const stage = card.querySelector('.sp-stage');
            const box = card.querySelector('.sp-box');
            const text = card.querySelector('.sp-text');

            stage.style.transform = `scale(${frame.clientWidth / 1920})`;
            stage.style.background = this.look.bg;
            stage.style.color = this.look.fg;
            stage.style.fontFamily = `${this.look.font}, system-ui, -apple-system, 'Helvetica Neue', Arial, sans-serif`;

            if (! box.clientHeight) return;

            const max = Math.max(Number(this.look.size) || 80, 8);
            let lo = 8, hi = max;
            for (let i = 0; i < 12; i++) {
                const mid = (lo + hi) / 2;
                text.style.fontSize = mid + 'px';
                if (text.scrollHeight <= box.clientHeight && text.scrollWidth <= box.clientWidth) lo = mid;
                else hi = mid;
            }
            text.style.fontSize = lo + 'px';

            const shrunk = lo < max - 1;
            const wraps = [...text.querySelectorAll('.sp-line')].some(line => line.offsetHeight > lo * 1.22 * 1.5);
            const notes = [];
            if (shrunk) notes.push('shrunk to ' + Math.round(lo) + 'px');
            if (wraps) notes.push('a line wraps');

            const info = card.querySelector('.sp-info');
            info.textContent = notes.join(', ');
        },

        redraw() {
            this.$root.querySelectorAll('.sp-card').forEach(card => this.draw(card));
        },
    }"
    class="sp"
>
    <style>
        .sp-controls { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; font-size: .8rem; margin-bottom: .75rem; }
        .sp-controls label { display: flex; gap: .35rem; align-items: center; }
        .sp-controls input[type=text], .sp-controls input[type=number] { background: transparent; border: 1px solid rgb(127 127 127 / .4); border-radius: .375rem; padding: .25rem .5rem; font-size: .8rem; }
        .sp-controls input[type=text] { width: 9rem; }
        .sp-controls input[type=number] { width: 5rem; }
        .sp-controls input[type=color] { width: 2rem; height: 1.75rem; }
        .sp-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(14rem, 1fr)); gap: .75rem; max-height: 36rem; overflow-y: auto; align-content: start; }
        .sp-card { min-width: 0; }
        .sp-card.sp-large { grid-column: 1 / -1; }
        .sp-frame { display: block; width: 100%; aspect-ratio: 16 / 9; position: relative; overflow: hidden; border-radius: .375rem; border: 1px solid rgb(127 127 127 / .4); cursor: zoom-in; }
        .sp-large .sp-frame { cursor: zoom-out; }
        .sp-stage { display: block; position: absolute; top: 0; left: 0; width: 1920px; height: 1080px; transform-origin: top left; }
        .sp-box { position: absolute; top: 54px; bottom: 54px; left: 115.2px; right: 115.2px; display: flex; align-items: center; justify-content: center; }
        .sp-text { display: block; width: 100%; text-align: center; font-weight: 600; line-height: 1.22; text-shadow: 0 .04em .1em rgb(0 0 0 / .55); overflow-wrap: break-word; }
        .sp-text.sp-title { font-weight: 700; }
        .sp-line { display: block; }
        .sp-caption { display: flex; justify-content: space-between; gap: .5rem; font-size: .75rem; margin-top: .25rem; }
        .sp-info, .sp-warning { color: rgb(217 119 6); }
        .sp-warning { font-size: .8rem; margin-bottom: .5rem; }
    </style>

    <div class="sp-controls" x-on:input.stop="$nextTick(() => redraw())" x-on:change.stop>
        <strong>{{ count($slides) }} {{ \Illuminate\Support\Str::plural('slide', count($slides)) }}</strong>
        <label>Font <input type="text" x-model.lazy="look.font" x-on:change="$nextTick(() => redraw())"></label>
        <label>Largest text <input type="number" min="20" max="300" step="2" x-model.number="look.size"></label>
        <label>Background <input type="color" x-model="look.bg"></label>
        <label>Text <input type="color" x-model="look.fg"></label>
    </div>

    @if ($unknown)
        <p class="sp-warning">Verse order mentions {{ implode(', ', $unknown) }}, but the lyrics have no section with that name, so it is skipped.</p>
    @endif
    @if ($unused)
        <p class="sp-warning">{{ implode(', ', $unused) }} {{ count($unused) === 1 ? 'is' : 'are' }} not in the verse order, so will not be shown.</p>
    @endif

    <div class="sp-grid">
        @foreach ($slides as $slide)
            <div
                class="sp-card"
                x-data="{ large: false }"
                x-bind:class="{ 'sp-large': large }"
                x-init="new ResizeObserver(() => draw($root)).observe($root)"
            >
                <button type="button" class="sp-frame" x-on:click="large = ! large" aria-label="Enlarge or shrink slide {{ $loop->iteration }}">
                    <span class="sp-stage">
                        <span class="sp-box">
                            <span @class(['sp-text', 'sp-title' => $slide['kind'] === 'title'])>
                                @foreach ($slide['lines'] as $line)
                                    <span class="sp-line">{{ $line === '' ? "\u{00A0}" : $line }}</span>
                                @endforeach
                            </span>
                        </span>
                    </span>
                </button>
                <div class="sp-caption">
                    <span>{{ $loop->iteration }}. {{ $slide['label'] }}</span>
                    <span class="sp-info" wire:ignore></span>
                </div>
            </div>
        @endforeach
    </div>
</div>