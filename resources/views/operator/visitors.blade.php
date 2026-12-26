{{-- The Visitors tab. The two totals are also the switch: the chart and both lists
     describe whichever is picked, so every number below a total adds up to it. --}}
@php
    $share = function (int $n) use ($visitors) {
        $percent = $n / max(1, $visitors['total']) * 100;

        return $percent < 1 ? '<1%' : round($percent).'%';
    };
    $dayLabel = fn (string $day) => \Illuminate\Support\Carbon::parse($day)->isoFormat('MMM D');
@endphp

<div class="grid gap-3 sm:grid-cols-2" role="group" aria-label="Which visits to show">
    @foreach ($visitors['scopes'] as $key => $scope)
        @php $picked = $key === $visitors['scope']; @endphp
        <a href="{{ route('operator.dashboard', array_filter(['tab' => 'visitors', 'of' => $key === 'boards' ? null : $key])) }}"
           @if ($picked) aria-current="true" @endif
           class="op-card op-press block px-5 py-4 {{ $picked ? '!border-neon' : 'hover:bg-sky/20' }}">
            <span class="block text-[13px] font-medium {{ $picked ? 'text-ink' : 'text-muted' }}">{{ $scope['label'] }}</span>
            <span class="mt-1 block text-[34px] font-semibold leading-none tracking-tight {{ $picked ? 'text-ink' : 'text-muted' }}">{{ number_format($scope['total']) }}</span>
            <span class="mt-2 block text-[12px] text-muted">
                @if ($scope['before'] === null)
                    Last {{ $visitors['days'] }} days
                @elseif ($scope['before'] === $scope['total'])
                    Same as the {{ $visitors['days'] }} days before
                @else
                    {{ $scope['total'] > $scope['before'] ? 'Up' : 'Down' }} from {{ number_format($scope['before']) }} in the {{ $visitors['days'] }} days before
                @endif
            </span>
        </a>
    @endforeach
</div>

@if (($visitors['funnel']['created'] ?? 0) > 0)
    <ul class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-[13px] tabular-nums text-muted">
        <li>Last {{ $visitors['days'] }} days: <strong class="font-semibold text-ink">{{ number_format($visitors['funnel']['created']) }}</strong> {{ Str::plural('board', $visitors['funnel']['created']) }} created</li>
        <li><strong class="font-semibold text-ink">{{ number_format($visitors['funnel']['with_files']) }}</strong> with files</li>
        <li><strong class="font-semibold text-ink">{{ number_format($visitors['funnel']['shared']) }}</strong> opened by classmates</li>
    </ul>
@endif

@if ($visitors['total'] === 0)
    <div class="op-card mt-5 px-5 py-4">
        <p class="text-[14px] text-muted">No visits here in the last {{ $visitors['days'] }} days.</p>
    </div>
@else
    @php $peak = max($visitors['daily']); $peakDay = array_search($peak, $visitors['daily'], true); @endphp
    <section class="op-card mt-5 px-4 pb-3 pt-4 sm:px-5">
        <h2 class="text-[13px] font-medium text-muted">Visits a day, last {{ $visitors['days'] }} days</h2>
        <div class="group/chart mt-7 flex h-28 items-end gap-0.5 border-b border-sky" aria-hidden="true">
            @foreach ($visitors['daily'] as $day => $count)
                {{-- The whole column answers to the pointer, not just the painted bar. --}}
                <div class="group relative flex h-full min-w-0 flex-1 items-end justify-center">
                    @if ($count > 0)
                        <div class="min-h-0.5 w-full max-w-6 rounded-t bg-neon group-hover:opacity-70" style="height: {{ round($count / $peak * 100, 1) }}%"></div>
                    @endif
                    @if ($day === $peakDay)
                        <span class="absolute bottom-full mb-1 text-[11px] font-semibold tabular-nums text-ink group-hover/chart:hidden">{{ number_format($count) }}</span>
                    @endif
                    <span class="pointer-events-none absolute bottom-full z-10 mb-1 hidden whitespace-nowrap rounded-lg border border-sky bg-surface px-2.5 py-1.5 text-[12px] text-muted shadow-lg group-hover:block {{ $loop->index < 4 ? 'left-0' : ($loop->remaining < 4 ? 'right-0' : '') }}"><span class="font-semibold tabular-nums text-ink">{{ number_format($count) }}</span> {{ $dayLabel($day) }}</span>
                </div>
            @endforeach
        </div>
        <div class="mt-1.5 flex justify-between text-[11px] text-muted" aria-hidden="true">
            <span>{{ $dayLabel(array_key_first($visitors['daily'])) }}</span>
            <span>Today</span>
        </div>
        <details class="group/more mt-1">
            <summary class="inline-flex min-h-11 cursor-pointer list-none items-center text-[12px] font-semibold text-muted hover:text-ink sm:min-h-8 [&::-webkit-details-marker]:hidden">Every day’s number <x-icon name="chevron-down" class="ml-1.5 size-3 transition-transform group-open/more:rotate-180 motion-reduce:transition-none" /></summary>
            <table class="mb-2 w-full max-w-xs text-[13px]">
                <thead class="sr-only"><tr><th scope="col">Day</th><th scope="col">Visits</th></tr></thead>
                <tbody>
                    @foreach (array_reverse($visitors['daily'], true) as $day => $count)
                        <tr><th scope="row" class="py-1 text-left font-normal text-muted">{{ $dayLabel($day) }}</th><td class="py-1 text-right tabular-nums text-ink">{{ number_format($count) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </details>
    </section>

    <div class="mt-5 grid items-start gap-x-3 gap-y-5 sm:grid-cols-2">
        @foreach (['countries' => ['Countries', 'countries'], 'sources' => ['How they found it', 'sources']] as $list => [$title, $many])
            {{-- Five and a fold, but never a fold that hides a single row. --}}
            @php $rows = $visitors[$list]; $top = $rows->count() > 6 ? 5 : 6; $rest = $rows->slice($top); @endphp
            <section>
                <h2 class="mb-2 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">{{ $title }}</h2>
                @if ($list === 'countries' && $rows->count() === 1 && $rows->first()['label'] === 'Unknown')
                    <div class="op-card px-4 py-3">
                        <p class="text-[13px] text-muted"><span class="font-semibold text-ink">Not known yet.</span> Countries come from Cloudflare, and are only believed once its ranges are in TRUSTED_PROXIES.</p>
                    </div>
                @else
                    <div class="op-card px-4 py-2 sm:px-5">
                        @foreach ($rows->take($top) as $row)
                            @include('operator.visitor-row')
                        @endforeach
                        @if ($rest->isNotEmpty())
                            <details class="group/more">
                                <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 text-[13px] font-semibold text-muted hover:text-ink [&::-webkit-details-marker]:hidden">
                                    <span>{{ $rest->count() }} more {{ $many }} <x-icon name="chevron-down" class="ml-1 inline size-3 transition-transform group-open/more:rotate-180 motion-reduce:transition-none" /></span>
                                    <span class="font-normal tabular-nums">{{ number_format($rest->sum('total')) }} · {{ $share($rest->sum('total')) }}</span>
                                </summary>
                                {{-- No bars or shares: each is a visit or two, too few to compare. --}}
                                <ul class="grid gap-x-6 pb-2 {{ $list === 'countries' ? 'grid-cols-[repeat(auto-fill,minmax(10.5rem,1fr))]' : '' }}">
                                    @foreach ($rest as $row)
                                        <li class="flex min-w-0 items-baseline justify-between gap-3 py-1 text-[13px]">
                                            <span class="truncate text-muted" title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                                            <span class="shrink-0 tabular-nums text-ink">{{ number_format($row['total']) }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </div>
                @endif
                @if ($list === 'sources' && $rows->contains('label', 'Direct'))
                    <p class="mt-2 text-[12px] text-muted">“Direct” is a typed link, a QR scan, or an app that hides itself, often WhatsApp.</p>
                @endif
            </section>
        @endforeach
    </div>
@endif

@if ($visitors['bots'] > 0)
    <p class="mt-5 text-[12px] text-muted">
        Left out: {{ number_format($visitors['bots']) }} {{ Str::plural('visit', $visitors['bots']) }} across both totals, probably bots. They came from a bare IP address, a test machine or a known spam site.
    </p>
@endif
@if ($visitors['first_day'] > array_key_first($visitors['daily']))
    <p class="mt-2 text-[12px] text-muted">Counting since {{ $dayLabel($visitors['first_day']) }}.</p>
@endif
