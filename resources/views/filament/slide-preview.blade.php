{{--
    Presenter preview for songs and prayers.
    Mirrors go/connexion-present/web/output.html: a 1920x1080 stage scaled to fit.
    If you change the styling there, change it here too.

    Livewire only updates the hidden data-preview attribute. Everything visible is
    wire:ignore and drawn here, so a Livewire update cannot wipe the sizing.

    Variables: $preview (slides, unknown, unused), $withChords
--}}
<div
    x-data="{
        look: $persist({ font: 'Segoe UI', size: 80, bg: '#000000', fg: '#ffffff' }).as('song-preview-look'),
        chords: $persist(false).as('song-preview-chords'),
        offerChords: {{ ($withChords ?? false) ? 'true' : 'false' }},
        large: [],
        last: null,
        width: 0,

        init() {
            this.$nextTick(() => {
                this.load();
                new MutationObserver(() => this.load()).observe(this.$root, {
                    subtree: true, childList: true, attributes: true, attributeFilter: ['data-preview'],
                });
                new ResizeObserver(() => {
                    if (this.$root.clientWidth === this.width) return;
                    this.width = this.$root.clientWidth;
                    this.render();
                }).observe(this.$root);
            });
        },

        load() {
            const raw = this.$root.querySelector('[data-preview]').dataset.preview;
            if (raw === this.last) return;
            this.last = raw;
            this.render();
        },

        el(tag, className, text) {
            const node = document.createElement(tag);
            node.className = className;
            if (text !== undefined) node.textContent = text;
            return node;
        },

        buildLine(source, showChords) {
            const line = this.el('span', 'sp-line');
            source.split(/\s+/).filter(Boolean).forEach((word, i) => {
                if (i) line.append(' ');
                const box = this.el('span', 'sp-word');
                if (showChords) {
                    let chord = '';
                    word.split(/(\[[^\]]*\])/).filter(Boolean).forEach(part => {
                        if (part.startsWith('[')) {
                            if (chord) box.append(this.segment(chord, ''));
                            chord = part.slice(1, -1);
                        } else {
                            box.append(this.segment(chord, part));
                            chord = '';
                        }
                    });
                    if (chord) box.append(this.segment(chord, ''));
                } else {
                    box.textContent = word;
                }
                line.append(box);
            });
            if (! line.childNodes.length) line.textContent = '\u00a0';
            return line;
        },

        segment(chord, lyric) {
            const seg = this.el('span', 'sp-seg');
            seg.append(this.el('span', 'sp-chord', chord || '\u00a0'), this.el('span', 'sp-lyric', lyric || '\u00a0'));
            return seg;
        },

        render() {
            if (this.last === null) return;
            const data = JSON.parse(this.last);
            const grid = this.$refs.grid;
            const scroll = grid.scrollTop;
            const showChords = this.offerChords && this.chords;

            const warnings = [];
            if (data.unknown?.length) warnings.push('Verse order mentions ' + data.unknown.join(', ') + ', which has no matching section.');
            if (data.unused?.length) warnings.push('Not in the verse order, so not shown: ' + data.unused.join(', ') + '.');
            this.$refs.warnings.textContent = warnings.join(' ');
            this.$refs.count.textContent = data.slides.length + (data.slides.length === 1 ? ' slide' : ' slides');

            const cards = data.slides.map((slide, i) => {
                const card = this.el('div', 'sp-card' + (this.large.includes(i) ? ' sp-large' : ''));
                const frame = this.el('button', 'sp-frame');
                frame.type = 'button';
                frame.setAttribute('aria-label', 'Enlarge or shrink slide ' + (i + 1));
                frame.onclick = () => {
                    this.large = this.large.includes(i) ? this.large.filter(n => n !== i) : [...this.large, i];
                    this.render();
                };

                const stage = this.el('span', 'sp-stage');
                const box = this.el('span', 'sp-box');
                const text = this.el('span', 'sp-text' + (slide.kind === 'title' ? ' sp-title' : ''));
                const lines = showChords && slide.chords ? slide.chords : slide.lines;
                lines.forEach((source, n) => {
                    if (slide.flow === 'paragraphs') {
                        const para = this.el('span', 'sp-para');
                        const runs = slide.runs?.[n] ?? [{ text: source, bold: false }];
                        runs.forEach(run => para.append(run.bold ? this.el('strong', 'sp-all', run.text) : run.text));
                        if (slide.runs) text.classList.add('sp-prayer');
                        text.append(para);
                    } else {
                        text.append(this.buildLine(source, showChords));
                    }
                });
                box.append(text);
                stage.append(box);
                frame.append(stage);

                const caption = this.el('div', 'sp-caption');
                caption.append(this.el('span', '', (i + 1) + '. ' + slide.label), this.el('span', 'sp-info'));
                card.append(frame, caption);
                return card;
            });

            grid.replaceChildren(...cards);
            cards.forEach(card => this.fit(card));
            grid.scrollTop = scroll;
        },

        fit(card) {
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

            const notes = [];
            if (lo < max - 1) notes.push('shrunk to ' + Math.round(lo) + 'px');
            const wraps = [...text.querySelectorAll('.sp-line')].filter(line => ! line.closest('.sp-para')).some(line => {
                const tops = [...line.querySelectorAll('.sp-word')].map(word => word.offsetTop);
                return tops.length && Math.max(...tops) - Math.min(...tops) > lo * 0.6;
            });
            if (wraps) notes.push('a line wraps');
            card.querySelector('.sp-info').textContent = notes.join(', ');
        },
    }"
>
    <div hidden data-preview="{{ json_encode($preview) }}"></div>

    <div wire:ignore>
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
            .sp-frame { display: block; width: 100%; aspect-ratio: 16 / 9; position: relative; overflow: hidden; border-radius: .375rem; border: 1px solid rgb(127 127 127 / .4); }
            .sp-stage { display: block; position: absolute; top: 0; left: 0; width: 1920px; height: 1080px; transform-origin: top left; }
            .sp-box { position: absolute; top: 54px; bottom: 54px; left: 115.2px; right: 115.2px; display: flex; align-items: center; justify-content: center; }
            .sp-text { display: block; width: 100%; text-align: center; font-weight: 600; line-height: 1.22; text-shadow: 0 .04em .1em rgb(0 0 0 / .55); overflow-wrap: break-word; }
            .sp-text.sp-title { font-weight: 700; }
            .sp-text.sp-prayer { font-weight: 400; }
            .sp-all { font-weight: 800; }
            .sp-line { display: block; }
            .sp-para { display: block; margin-bottom: .55em; white-space: pre-line; }
            .sp-para:last-child { margin-bottom: 0; }
            .sp-word { display: inline-block; }
            .sp-seg { display: inline-flex; flex-direction: column; align-items: flex-start; vertical-align: bottom; }
            .sp-chord { font-size: .6em; line-height: 1.2; color: #fbbf24; padding-right: .25em; }
            .sp-caption { display: flex; justify-content: space-between; gap: .5rem; font-size: .75rem; margin-top: .25rem; }
            .sp-info, .sp-warning { color: rgb(217 119 6); }
            .sp-warning { font-size: .8rem; margin-bottom: .5rem; }
        </style>

        <div class="sp-controls" x-on:keydown.enter.prevent>
            <strong x-ref="count"></strong>
            <label>Font <input type="text" x-model.lazy="look.font" x-on:change="$nextTick(() => render())"></label>
            <label>Largest text <input type="number" min="20" max="300" step="2" x-model.number="look.size" x-on:input="$nextTick(() => render())"></label>
            <label>Background <input type="color" x-model="look.bg" x-on:input="$nextTick(() => render())"></label>
            <label>Text <input type="color" x-model="look.fg" x-on:input="$nextTick(() => render())"></label>
            <label x-show="offerChords"><input type="checkbox" x-model="chords" x-on:change="$nextTick(() => render())"> Show chords</label>
        </div>

        <p class="sp-warning" x-ref="warnings"></p>
        <div class="sp-grid" x-ref="grid"></div>
    </div>
</div>