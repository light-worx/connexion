{{-- Run-through of a whole service. Variables: $items (from ServicePreview) --}}
<div>
    <style>
        .sv-list { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: 1.5rem; }
        .sv-list button { border: 1px solid rgb(127 127 127 / .4); border-radius: .375rem; padding: .25rem .6rem; font-size: .8rem; }
        .sv-list button.sv-flag { border-color: rgb(217 119 6); color: rgb(217 119 6); }
        .sv-item { margin-bottom: 2rem; scroll-margin-top: 1rem; }
        .sv-head { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: .5rem; }
        .sv-head h3 { font-weight: 700; }
        .sv-problem { color: rgb(217 119 6); font-size: .8rem; margin-bottom: .5rem; }
        .sv-item .sp-grid { max-height: none; overflow: visible; }
    </style>

    @if (empty($items))
        <p>This service has no items yet. Add set items, then preview again.</p>
    @else
        <nav class="sv-list" aria-label="Order of service">
            @foreach ($items as $item)
                <button type="button" @class(['sv-flag' => $item['problems']])
                    x-on:click="document.getElementById('sv-{{ $item['id'] }}').scrollIntoView({ behavior: 'smooth' })">
                    {{ $item['title'] }}@if ($item['problems']) (check) @endif
                </button>
            @endforeach
        </nav>

        @foreach ($items as $item)
            <section class="sv-item" id="sv-{{ $item['id'] }}" wire:key="sv-{{ $item['id'] }}">
                <div class="sv-head">
                    <h3>{{ $item['title'] }}</h3>
                    @if ($item['editUrl'])
                        <x-filament::link :href="$item['editUrl']" target="_blank" icon="heroicon-o-pencil-square">
                            Edit
                        </x-filament::link>
                    @endif
                </div>

                @foreach ($item['problems'] as $problem)
                    <p class="sv-problem">{{ $problem }}</p>
                @endforeach

                @include('filament.slide-preview', ['preview' => $item['preview'], 'withChords' => false])
            </section>
        @endforeach
    @endif
</div>