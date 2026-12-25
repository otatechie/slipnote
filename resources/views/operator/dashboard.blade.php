<x-layouts.operator title="Operator">
<div class="op op-compact mx-auto w-full max-w-5xl flex-1 px-5 pb-12">
    <header class="mb-4 flex items-center justify-between gap-4 pb-1 pt-6 sm:pt-8">
        <div class="min-w-0">
            <a href="/" class="-my-2.5 inline-flex min-h-11 items-center gap-1.5 text-[13px] font-bold text-muted transition hover:text-ink sm:my-0 sm:mb-1 sm:min-h-0">
                <img src="/logo-mark.png" alt="" class="size-4">
                SlipNote
            </a>
            <h1 class="op-title text-[1.85rem] font-bold text-ink sm:text-[2.15rem]">Operator</h1>
        </div>
        <form method="POST" action="{{ route('operator.logout') }}">
            @csrf
            <button type="submit" class="op-press inline-flex h-11 shrink-0 cursor-pointer items-center rounded-full border border-sky/50 bg-surface/80 px-3.5 text-[13px] font-semibold text-muted sm:h-8">Log out</button>
        </form>
    </header>

    @if (session('done') || $undo)
        <div class="op-toast mb-5 text-sm font-medium text-ink">
            <p>{{ session('done') ?? 'You can still undo the last action.' }}</p>
            @if ($undo)
                <div class="flex items-center justify-between gap-1 max-sm:w-full">
                <form method="POST" action="{{ route('operator.undo') }}">
                    @csrf
                    <button type="submit" class="op-press inline-flex min-h-11 cursor-pointer items-center text-[13px] font-semibold text-neon sm:min-h-0">
                        Undo{{ ! empty($undo['label']) ? ' “'.$undo['label'].'”' : '' }}
                    </button>
                </form>
                <form method="POST" action="{{ route('operator.undo.close') }}" class="-my-2 -mr-2">
                    @csrf
                    <button type="submit" aria-label="Close and keep the change" title="Close and keep the change"
                            class="op-press flex size-11 cursor-pointer items-center justify-center rounded-full text-muted hover:bg-sky/40 hover:text-ink sm:size-8">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"><path d="M5 5l10 10M15 5L5 15" /></svg>
                    </button>
                </form>
                </div>
            @endif
        </div>
    @endif
    @error('undo')
        <div class="op-toast mb-5 text-sm font-medium text-danger" role="alert">{{ $message }}</div>
    @enderror

    @if ($setupWarnings && $tab === 'reported')
        {{-- One line, on the tab you land on; the rest is a tap away. --}}
        <details class="op-card group mb-5">
            <summary class="flex min-h-11 cursor-pointer list-none items-center gap-2 px-4 py-2 text-[13px] marker:hidden sm:min-h-10">
                <span class="shrink-0 font-semibold text-danger">Fix in .env</span>
                <span class="min-w-0 flex-1 truncate text-muted">{{ $setupWarnings[0] }}</span>
                @if (count($setupWarnings) > 1)
                    <span class="shrink-0 font-medium text-ink">+{{ count($setupWarnings) - 1 }} more</span>
                @endif
                <svg aria-hidden="true" class="size-3.5 shrink-0 text-muted transition-transform duration-150 group-open:rotate-180 motion-reduce:transition-none" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 8l4 4 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </summary>
            <div class="border-t border-sky/40 px-4 py-3">
                <ul class="list-disc space-y-1.5 pl-5 text-[13px] leading-relaxed text-ink/80">
                    @foreach ($setupWarnings as $warning)
                        <li>{{ $warning }}</li>
                    @endforeach
                </ul>
                @if ($telegramFailed)
                    <form method="POST" action="{{ route('operator.telegram-test') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="op-pill op-press inline-flex h-11 cursor-pointer items-center rounded-full px-3.5 text-[13px] font-semibold text-ink sm:h-8">Send a Telegram test message</button>
                    </form>
                @endif
            </div>
        </details>
    @endif

    <div class="op-seg mb-5" role="tablist">
        <a href="{{ route('operator.dashboard') }}"
           @if ($tab === 'reported') aria-current="page" @endif
           class="op-press">
            Reports
            @if ($reportedTotal > 0)
                <span class="rounded-full bg-base px-1.5 text-[11px] font-semibold tabular-nums text-danger">{{ $reportedTotal }}</span>
            @endif
        </a>
        <a href="{{ route('operator.dashboard', ['tab' => 'boards']) }}"
           @if ($tab === 'boards') aria-current="page" @endif
           class="op-press">
            Boards
        </a>
        <a href="{{ route('operator.dashboard', ['tab' => 'visitors']) }}"
           @if ($tab === 'visitors') aria-current="page" @endif
           class="op-press">
            Visits
        </a>
        <a href="{{ route('operator.dashboard', ['tab' => 'suggestions']) }}"
           @if ($tab === 'suggestions') aria-current="page" @endif
           class="op-press">
            Inbox
            @if ($inboxCount > 0)
                <span class="rounded-full bg-base/80 px-1.5 text-[11px] font-semibold tabular-nums text-muted max-sm:hidden">{{ number_format($inboxCount) }}</span>
            @endif
        </a>
        <a href="{{ route('operator.dashboard', ['tab' => 'ambassadors']) }}"
           @if ($tab === 'ambassadors') aria-current="page" @endif
           class="op-press">
            {{-- Five tabs fit a 320px phone only with short labels and the Reports count alone. --}}
            <span class="sm:hidden">Refs</span><span class="hidden sm:inline">Ambassadors</span>
        </a>
    </div>

    @if ($tab === 'ambassadors')
    @if ($ambassadorRows->isEmpty())
        <p class="mb-6 text-[13px] text-muted">No ambassadors yet. Add one below and send them their link.</p>
    @else
    {{-- Clipped for its tinted group headings, but not while a menu hangs past the edge. --}}
    <div class="op-card overflow-hidden has-[.op-menu[open]]:overflow-visible">
        @php
            $group = null;
            $currency = config('noteshare.ambassador_currency');
        @endphp
        @foreach ($ambassadorRows as $row)
            @php
                $amb = $row['ambassador'];
                $thisGroup = $amb !== null ? ($amb->isRetired() ? 'retired' : 'live')
                    : (\App\Models\Ambassador::isChannel($row['slug']) ? 'channel' : 'unknown');
            @endphp
            @if ($thisGroup !== $group && $thisGroup !== 'live')
                <p class="bg-base/60 px-4 py-1.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">
                    {{ ['channel' => 'Your channels', 'unknown' => 'Refs nobody owns', 'retired' => 'Retired'][$thisGroup] }}
                </p>
            @elseif (! $loop->first)
                <hr class="border-sky/40">
            @endif
            @php
                $group = $thisGroup;
            @endphp
            {{-- Laid out like a board's row: who, then the numbers, then the details. --}}
            <div class="op-row relative flex flex-col gap-0.5 sm:grid sm:grid-cols-[minmax(0,1fr)_auto_2.25rem] sm:items-center sm:gap-x-3"
                 data-ref="{{ $row['slug'] }}" data-boards="{{ $row['boards'] }}" data-seeded="{{ $row['seeded'] }}" data-active="{{ $row['active'] }}" data-due="{{ $row['due'] }}">
                <div class="min-w-0 pr-12 sm:col-start-1 sm:row-start-1 sm:pr-0">
                    @if ($amb)
                        <p class="truncate text-[14px] font-semibold tracking-tight {{ $amb->isRetired() ? 'text-muted' : 'text-ink' }}">
                            {{ $amb->name }}
                            <span class="ml-1 font-mono text-[12px] font-normal text-muted">{{ $amb->slug }}</span>
                        </p>
                    @else
                        <p class="text-[14px] tracking-tight text-ink wrap-anywhere">
                            <span class="font-mono">{{ $row['slug'] }}</span>
                            @if ($thisGroup === 'unknown')
                                <span class="ml-1 whitespace-nowrap rounded-full bg-danger/10 px-1.5 py-0.5 text-[11px] font-semibold text-danger" title="No ambassador has this slug — a typo, or someone guessing">unknown ref</span>
                            @endif
                        </p>
                    @endif
                </div>
                @if ($row['boards'] > 0)
                    <div class="flex flex-wrap items-center gap-x-1.5 whitespace-nowrap text-[12px] tabular-nums text-muted sm:col-start-2 sm:row-span-2 sm:row-start-1 sm:block sm:text-right">
                        {{-- What's owed is the one thing to act on. --}}
                        @if ($amb && $row['due'] > 0)
                            <p class="text-[13px] font-semibold text-ink">{{ $currency }} {{ $row['due'] }} due</p>
                            <span aria-hidden="true" class="text-muted/60 sm:hidden">·</span>
                        @endif
                        <p class="sm:mt-0.5">{{ $row['active'] > 0 ? $row['active'].' '.Str::plural('board', $row['active']) : 'none' }} used in 30 days</p>
                    </div>
                @endif
                <p class="text-[12px] tabular-nums text-muted sm:col-start-1 sm:row-start-2 [&>span]:whitespace-nowrap">
                    @if ($row['boards'] > 0)
                        <span>{{ $row['boards'] }} made</span> · <span>{{ $row['seeded'] }} with files</span>
                    @else
                        <span>No boards yet</span>
                    @endif
                    @if ($amb?->campus)
                        · {{ $amb->campus }}
                    @endif
                    @if ($amb?->phone)
                        · <span>{{ $amb->phone }}@if ($amb->network) ({{ \App\Models\Ambassador::NETWORKS[$amb->network] ?? $amb->network }})@endif</span>
                    @endif
                </p>
                @if ($amb && ! $amb->isRetired())
                    <details class="op-menu absolute right-1.5 top-1.5 sm:relative sm:right-auto sm:top-auto sm:col-start-3 sm:row-span-2 sm:row-start-1">
                        <summary aria-label="Actions for {{ $amb->name }}"
                                 class="op-press flex size-11 cursor-pointer list-none items-center justify-center rounded-full text-muted marker:hidden hover:bg-sky/40 hover:text-ink sm:size-9">
                            <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="currentColor"><circle cx="4" cy="10" r="1.6"/><circle cx="10" cy="10" r="1.6"/><circle cx="16" cy="10" r="1.6"/></svg>
                        </summary>
                        <div class="absolute right-0 top-full z-20 mt-1 w-56 rounded-xl border border-sky bg-surface p-1 text-left shadow-xl">
                            <button type="button" data-copy="{{ $amb->link() }}"
                                    class="block min-h-11 w-full cursor-pointer rounded-lg px-3 py-2 text-left sm:min-h-0 text-[13px] font-semibold text-muted hover:bg-sky/30 hover:text-ink">Copy link</button>
                            <button type="button" data-copy="{{ $amb->inviteMessage() }}"
                                    class="block min-h-11 w-full cursor-pointer rounded-lg px-3 py-2 text-left sm:min-h-0 text-[13px] font-semibold text-muted hover:bg-sky/30 hover:text-ink">Copy invite message</button>
                            <span class="my-1 block h-px bg-sky/60"></span>
                            <button type="button" data-dialog-open="retire-{{ $amb->id }}"
                                    class="block min-h-11 w-full cursor-pointer rounded-lg px-3 py-2 text-left sm:min-h-0 text-[13px] font-semibold text-danger hover:bg-danger/10">Retire</button>
                        </div>
                    </details>
                    <dialog id="retire-{{ $amb->id }}" class="op-dialog m-auto w-[calc(100%-2rem)] max-w-sm rounded-2xl p-0 shadow-2xl">
                            <div class="px-6 py-6">
                                <h2 class="text-[16px] font-bold tracking-tight text-ink">Retire {{ $amb->name }}?</h2>
                                <p class="mt-3 text-[13px] leading-relaxed text-ink/80">They move to Retired on this page. Their link keeps working, and boards made through it still count. The link name <span class="font-mono">{{ $amb->slug }}</span> is never given to anyone else. This can’t be undone.</p>
                                <div class="mt-5 flex items-center justify-end gap-2">
                                    <button type="button" data-dialog-close
                                            class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[14px] font-semibold text-muted">Cancel</button>
                                    <form method="POST" action="{{ route('operator.ambassadors.retire', $amb) }}">
                                        @csrf
                                        <button type="submit" class="op-press btn-danger inline-flex min-h-11 cursor-pointer items-center rounded-full px-5 text-[14px] font-semibold">Retire</button>
                                    </form>
                                </div>
                            </div>
                    </dialog>
                @endif
            </div>
        @endforeach
    </div>
    @php
        $rate = (int) config('noteshare.ambassador_reward');
        $currency = config('noteshare.ambassador_currency');
        $owed = $ambassadorRows->filter(fn ($r) => $r['ambassador'] !== null && $r['due'] > 0);
    @endphp
    @if ($owed->count() > 1)
        <p class="mt-3 text-[13px] font-semibold text-ink">Total due: {{ $currency }} {{ number_format($owed->sum('due')) }}</p>
    @endif
    @endif
    {{-- Under the list: numbers are read often, people added rarely. Autofocus brings a rejected form back into view. --}}
    <details class="op-card group mt-5" @if ($ambassadors->isEmpty() || $errors->any()) open @endif>
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-4 marker:hidden">
            <span class="text-[15px] font-bold tracking-tight text-ink">Add an ambassador</span>
            <svg aria-hidden="true" class="size-4 shrink-0 text-muted transition-transform duration-150 group-open:rotate-180" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 8l4 4 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </summary>
    <form method="POST" action="{{ route('operator.ambassadors.store') }}" class="border-t border-sky/60 px-5 pb-5 pt-4">
        @csrf
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label for="amb-name" class="mb-1.5 block text-[13px] font-semibold text-ink">Name</label>
                <input id="amb-name" name="name" value="{{ old('name') }}" required maxlength="80"
                       @error('name') aria-invalid="true" autofocus @enderror
                       class="w-full rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[15px] text-ink shadow-sm">
                @error('name')<span role="alert" class="mt-1.5 block text-[13px] text-danger">{{ $message }}</span>@enderror
            </div>
            <div>
                <label for="amb-slug" class="mb-1.5 block text-[13px] font-semibold text-ink">Link name</label>
                <input id="amb-slug" name="slug" value="{{ old('slug') }}" required maxlength="40" placeholder="knust-kwame"
                       autocapitalize="none" spellcheck="false" aria-describedby="amb-slug-hint"
                       @error('slug') aria-invalid="true" autofocus @enderror
                       class="w-full rounded-xl border border-sky bg-base px-3.5 py-2.5 font-mono text-[15px] text-ink shadow-sm">
                <span id="amb-slug-hint" class="mt-1.5 block text-[13px] text-muted">Their link: <span class="font-mono text-[12px] wrap-anywhere">{{ url('/') }}/?ref=knust-kwame</span>. It can’t be changed or reused.</span>
                @error('slug')<span role="alert" class="mt-1.5 block text-[13px] text-danger">{{ $message }}</span>@enderror
            </div>
            <div>
                <label for="amb-campus" class="mb-1.5 block text-[13px] font-semibold text-ink">Campus <span class="font-normal text-muted">(optional)</span></label>
                <input id="amb-campus" name="campus" value="{{ old('campus') }}" maxlength="80"
                       class="w-full rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[15px] text-ink shadow-sm">
            </div>
            <div class="grid gap-3 sm:grid-cols-[1fr_auto] sm:gap-2">
                <div>
                    <label for="amb-phone" class="mb-1.5 block text-[13px] font-semibold text-ink">Phone <span class="font-normal text-muted">(optional, to send their reward)</span></label>
                    <input id="amb-phone" name="phone" value="{{ old('phone') }}" maxlength="30" inputmode="tel"
                           class="w-full rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[15px] text-ink shadow-sm">
                </div>
                <div>
                    <label for="amb-network" class="mb-1.5 block text-[13px] font-semibold text-ink">Network</label>
                    <select id="amb-network" name="network"
                            class="h-[46px] w-full rounded-xl border border-sky bg-surface px-3 text-[15px] sm:w-auto text-ink shadow-sm">
                        <option value="">Not set</option>
                        @foreach (\App\Models\Ambassador::NETWORKS as $key => $label)
                            <option value="{{ $key }}" @selected(old('network') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
        <button type="submit" class="op-press mt-4 inline-flex min-h-11 cursor-pointer items-center rounded-full bg-neon px-5 text-[14px] font-semibold text-white">Add ambassador</button>
    </form>
    </details>
    <details class="group mt-2 text-[13px] text-muted">
        <summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-1.5 font-semibold text-ink marker:hidden sm:min-h-8">
            How this works
            <svg aria-hidden="true" class="size-3.5 text-muted transition-transform duration-150 group-open:rotate-180 motion-reduce:transition-none" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 8l4 4 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </summary>
        <div class="space-y-2 pb-1">
            @if ($ambassadorRows->isNotEmpty())
                <p>
                    A board counts as used when someone other than its owner opens it or downloads from it on at least {{ \App\Models\Workspace::USED_MIN_DAYS }} of the last 30 days.
                    Each used board earns {{ $currency }} {{ $rate }} (<span class="font-mono">AMBASSADOR_REWARD</span>), which you pay by hand once a month.
                </p>
            @endif
            <p>
                For your own posts and posters, use a link name starting with <span class="font-mono">{{ \App\Models\Ambassador::CHANNEL_PREFIX }}</span>, e.g. <span class="font-mono wrap-anywhere">{{ route('schools', ['ref' => \App\Models\Ambassador::CHANNEL_PREFIX.'whatsapp']) }}</span>. Those boards show under Your channels and are never paid.
            </p>
        </div>
    </details>
    @endif

    @if ($tab === 'visitors')
    @if ($visitors['total'] === 0)
        <div class="op-card px-5 py-4">
            <p class="text-[14px] text-muted"><span class="font-semibold text-ink">No visits counted yet.</span> Counting starts with the next one.</p>
            <p class="mt-1 text-[12px] text-muted">Countries need Cloudflare in front of the site and its ranges in TRUSTED_PROXIES; without them every country reads Unknown.</p>
        </div>
    @else
        <p class="mb-4 text-[13px] text-muted">
            <span class="font-semibold text-ink">{{ number_format($visitors['total']) }} {{ Str::plural('visit', $visitors['total']) }}</span>
            in the last {{ $visitors['days'] }} days.
            @if ($visitors['first_day'] && $visitors['first_day'] > now()->subDays($visitors['days'])->toDateString())
                Counting since {{ \Illuminate\Support\Carbon::parse($visitors['first_day'])->isoFormat('MMM D') }}.
            @endif
        </p>

        @php
            $share = fn ($n) => max(1, (int) round($n / max(1, $visitors['total']) * 100)).'%';
        @endphp
        <div class="grid gap-5 sm:grid-cols-2">
            <section>
                <h2 class="mb-2 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">Countries</h2>
                @if ($visitors['countries']->count() === 1 && $visitors['countries']->first()['code'] === '')
                    <div class="op-card px-4 py-3">
                        <p class="text-[13px] text-muted"><span class="font-semibold text-ink">Not known yet.</span> Countries come from Cloudflare, and are only believed once its ranges are in TRUSTED_PROXIES.</p>
                    </div>
                @else
                    <div class="op-card overflow-hidden">
                        @foreach ($visitors['countries'] as $row)
                            @unless ($loop->first)
                                <hr class="border-sky/40">
                            @endunless
                            <div class="op-row flex items-center justify-between gap-3">
                                <span class="truncate text-[14px] text-ink">{{ $row['label'] }}</span>
                                <span class="shrink-0 text-[13px] tabular-nums text-muted"><span class="font-semibold text-ink">{{ number_format($row['total']) }}</span> · {{ $share($row['total']) }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
            <section>
                <h2 class="mb-2 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">How they found it</h2>
                <div class="op-card overflow-hidden">
                    @foreach ($visitors['sources'] as $row)
                        @unless ($loop->first)
                            <hr class="border-sky/40">
                        @endunless
                        <div class="op-row flex items-center justify-between gap-3">
                            <span class="truncate text-[14px] text-ink">{{ \App\Support\VisitTally::sourceLabel($row['source']) }}</span>
                            <span class="shrink-0 text-[13px] tabular-nums text-muted"><span class="font-semibold text-ink">{{ number_format($row['total']) }}</span> · {{ $share($row['total']) }}</span>
                        </div>
                    @endforeach
                </div>
                @if ($visitors['sources']->contains('source', 'direct') || $visitors['sources']->contains('source', 'other'))
                    <p class="mt-2 text-[12px] text-muted">
                        @if ($visitors['sources']->contains('source', 'direct')) “Direct” is a typed link, a QR scan, or an app that hides itself, often WhatsApp. @endif
                        @if ($visitors['sources']->contains('source', 'other')) “Other” came by the site’s own IP address. @endif
                    </p>
                @endif
            </section>
        </div>
    @endif
    @endif

    @php
        // "26m ago" and "2h ago" under a day; longer spans in words ("3 days ago").
        $ago = function (string $label, $time, string $title = ''): \Illuminate\Support\HtmlString {
            $title = $title !== '' ? ' title="'.e($title).'"' : '';
            $when = $time->diffForHumans(null, true, $time->gt(now()->subDay()));

            return new \Illuminate\Support\HtmlString('<span'.$title.'>'.e(trim("{$label} {$when} ago")).'</span>');
        };
    @endphp

    @if ($tab === 'suggestions')
    @if ($suggestions->isEmpty())
        <div class="op-card px-5 py-4">
            <p class="text-[14px] text-muted"><span class="font-semibold text-ink">No messages.</span> Ideas, school enquiries and replies to your notes land here.</p>
        </div>
    @else
        @if ($inboxCount > $suggestions->count())
            <p class="mb-3 text-[13px] text-muted">Showing the newest {{ $suggestions->count() }} of {{ number_format($inboxCount) }}; delete some to see the rest.</p>
        @endif
        @php
            // A school asking is a possible pilot, so it's never below an idea that came in later.
            $inbox = $suggestions->groupBy(fn ($s) => $s->schoolEnquiry() ? 'schools' : 'other');
        @endphp
        <div class="space-y-6">
        @foreach (['schools' => 'School enquiries', 'other' => 'Other messages'] as $sectionKey => $sectionTitle)
            @continue(! $inbox->has($sectionKey))
            <section>
            @if ($inbox->has('schools'))
                <h2 class="mb-2 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">{{ $sectionTitle }}</h2>
            @endif
            <div class="op-card divide-y divide-sky/40">
            @foreach ($inbox[$sectionKey] as $s)
                @php
                    $school = $s->schoolEnquiry();
                    $email = filter_var($s->reply_to, FILTER_VALIDATE_EMAIL) ?: null;
                    $phone = ! $email && preg_match('/^\+?[\d\s().-]{7,20}$/', (string) $s->reply_to) ? preg_replace('/[^\d+]/', '', $s->reply_to) : null;
                    $subject = $school && $school['school'] !== '' ? 'SlipNote for '.$school['school'] : 'Your message to SlipNote';
                @endphp
                <div class="flex flex-col gap-2.5 px-3.5 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-4.5">
                    <div class="min-w-0">
                        @if ($school)
                            {{-- Who it is first, then what they wrote. --}}
                            <p class="break-words text-[14px] font-semibold text-ink">{{ collect([$school['school'], $school['from'], $school['classes'] ? $school['classes'].' '.Str::plural('class', $school['classes']) : null])->filter()->implode(' · ') }}</p>
                            @if ($school['message'] !== '')
                                <p class="mt-0.5 whitespace-pre-line break-words text-[14px] text-ink">{{ $school['message'] }}</p>
                            @endif
                        @else
                            <p class="whitespace-pre-line break-words text-[14px] text-ink">{{ $s->message }}</p>
                        @endif
                        <p class="mt-1 text-[12px] text-muted wrap-anywhere [&>span]:whitespace-nowrap">
                            {{ $ago('', $s->created_at, $s->created_at->toDayDateTimeString()) }}
                            @if ($school)
                                @if ($school['ref'])
                                    · <span>via {{ \App\Models\Ambassador::refLabel($school['ref']) }}</span>
                                @endif
                            @elseif ($s->board)
                                · from <a href="{{ $s->course ? route('course.show', ['workspace' => $s->board->slug, 'slug' => $s->course->slug]) : route('courses.index', ['workspace' => $s->board->slug]) }}"
                                          class="py-2 font-medium text-ink hover:underline">{{ $s->board->name }}{{ $s->course ? ', '.$s->course->code : '' }}</a>
                            @elseif ($s->site_page)
                                · from {{ $s->site_page }}
                            @elseif ($s->page)
                                · from {{ $s->page }}
                            @endif
                            {{-- Still written out: the button needs a mail app, and an "@kofi" has no button. --}}
                            @if ($s->reply_to)
                                · {{ $email || $phone ? '' : 'reply to ' }}<b class="select-all font-medium text-ink">{{ $s->reply_to }}</b>
                            @endif
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2.5">
                        @if ($email || $phone)
                            <a href="{{ $email ? 'mailto:'.$email.'?subject='.rawurlencode($subject) : 'tel:'.$phone }}"
                               aria-label="{{ $email ? 'Reply to' : 'Call' }} {{ $s->reply_to }}"
                               class="op-press op-pill inline-flex h-11 items-center justify-center rounded-full px-5 text-[13px] font-semibold text-ink sm:h-8 sm:px-3.5 sm:text-[12px]">{{ $email ? 'Reply' : 'Call' }}</a>
                        @endif
                        <form method="POST" action="{{ route('operator.suggestions.delete', $s->id) }}" class="{{ $email || $phone ? '' : 'max-sm:-my-2.5 max-sm:-ml-3.5' }}">
                            @csrf
                            <button type="submit" aria-label="Delete this message"
                                    class="op-press inline-flex h-11 cursor-pointer items-center justify-center rounded-full px-3.5 text-[13px] font-semibold text-muted hover:bg-danger/10 hover:text-danger sm:h-8 sm:text-[12px]">Delete</button>
                        </form>
                    </div>
                </div>
            @endforeach
            </div>
            </section>
        @endforeach
        </div>
    @endif
    @endif

    @if ($tab === 'boards')
    @if ($boardSort !== 'archived')
    {{-- A line, not tiles, so the list still starts high on a phone. --}}
    <h2 class="sr-only">At a glance</h2>
    <ul class="mb-4 flex flex-wrap gap-x-5 gap-y-1 text-[13px] tabular-nums text-muted">
        <li><strong class="font-semibold text-ink">{{ number_format($stats['workspaces']) }}</strong> {{ Str::plural('board', $stats['workspaces']) }}@if ($stats['workspaces_week'] > 0), {{ $stats['workspaces_week'] }} new this week @endif</li>
        @if ($stats['tracking_started'])
            <li title="Opened by someone other than the owner in the last 7 days"><strong class="font-semibold text-ink">{{ number_format($stats['active_week']) }}</strong> active this week</li>
        @endif
        <li><strong class="font-semibold text-ink">{{ number_format($stats['files']) }}</strong> {{ Str::plural('file', $stats['files']) }}@if ($stats['files_week'] > 0), {{ $stats['files_week'] }} new this week @endif</li>
        <li><strong class="font-semibold text-ink">{{ number_format($stats['storage_mb'], 1) }} MB</strong> stored</li>
    </ul>
    @endif
    <form method="GET" action="{{ route('operator.dashboard') }}" class="mb-3 flex gap-2">
        <input type="hidden" name="tab" value="boards">
        @if ($boardSort !== $defaultSort)
            <input type="hidden" name="sort" value="{{ $boardSort }}">
        @endif
        @if ($showEmpty)
            <input type="hidden" name="empty" value="1">
        @endif
        <input type="search" name="q" value="{{ $boardQuery }}" aria-label="Find a board by name"
               placeholder="Find a board by name…"
               class="w-full min-w-0 flex-1 rounded-xl border border-sky bg-surface px-3.5 py-2.5 text-[15px] text-ink shadow-sm placeholder:text-muted">
        <button type="submit" class="op-press inline-flex min-h-11 shrink-0 cursor-pointer items-center rounded-full border border-muted/50 px-4 text-[14px] font-semibold text-ink hover:bg-sky/30">Find</button>
    </form>

    @php
        $shortSort = ['visited' => 'Visited', 'newest' => 'Newest', 'opened' => 'Opened', 'largest' => 'Largest'];
    @endphp
    @if ($boardSort === 'archived')
        <div class="mb-4 flex flex-wrap items-center justify-between gap-x-4">
            <h2 class="text-[14px] font-semibold text-ink">Archived boards</h2>
            <a href="{{ route('operator.dashboard', ['tab' => 'boards']) }}" class="inline-flex min-h-11 items-center text-[13px] font-semibold text-neon hover:underline sm:min-h-8">Back to all boards</a>
        </div>
    @else
    <nav aria-label="Sort boards" class="mb-4 flex flex-wrap items-center gap-0.5 text-[13px] sm:flex-nowrap sm:gap-1.5">
        <span class="mr-1 shrink-0 text-muted">Sort</span>
        @foreach ($boardSorts as $key => $label)
            {{-- A place, not an order: it's linked under the list. --}}
            @continue($key === 'archived')
            <a href="{{ route('operator.dashboard', array_filter(['tab' => 'boards', 'q' => $boardQuery, 'sort' => $key === $defaultSort ? null : $key, 'empty' => $showEmpty ? 1 : null])) }}"
               @if ($boardSort === $key) aria-current="true" @endif
               aria-label="{{ $label }}"
               class="op-press inline-flex min-h-11 shrink-0 items-center whitespace-nowrap rounded-full px-3 font-semibold sm:min-h-8 sm:px-3.5 {{ $boardSort === $key ? 'bg-sky/70 text-ink' : 'text-muted hover:text-ink' }}"><span class="sm:hidden">{{ $shortSort[$key] }}</span><span class="hidden sm:inline">{{ $label }}</span></a>
        @endforeach
    </nav>
    @endif

    <div class="op-card">
        @forelse ($recent as $ws)
            @php
                $bytes = (int) ($ws->materials_sum_file_size ?? 0);
                $size = $bytes >= 1_048_576
                    ? number_format($bytes / 1_048_576, 1).' MB'
                    : number_format($bytes / 1024).' KB';
                $storageCap = (int) config('noteshare.workspace_storage_bytes');
                $storagePct = $storageCap > 0 ? (int) round($bytes / $storageCap * 100) : 0;
                $storageTone = $storagePct >= 100 ? 'font-semibold text-danger' : ($storagePct >= 80 ? 'font-semibold text-amber-600' : 'text-muted');
                // Files but nobody besides the owner in 30 days: made and never shared.
                $unvisited = $ws->materials_count > 0 && (int) $ws->recent_arrivals === 0;
                $openedFact = $ws->last_accessed_at ? $ago('opened', $ws->last_accessed_at, 'Last opened '.$ws->last_accessed_at) : null;
                $sizeFact = new \Illuminate\Support\HtmlString('<span class="'.$storageTone.'" title="Share of the '.number_format($storageCap / 1_048_576).' MB board limit">'.$size.($storagePct >= 75 ? " · {$storagePct}% full" : '').'</span>');
                // Beside the visits goes whatever the list is sorted by, so the order explains itself.
                $sortedFact = match ($boardSort) {
                    'newest' => $ago('made', $ws->created_at),
                    'largest' => $ws->materials_count > 0 ? $sizeFact : null,
                    'archived' => $ws->archived_at ? $ago('archived', $ws->archived_at) : null,
                    'opened' => $openedFact,
                    default => $ws->materials_count > 0 ? $openedFact : null,
                };
            @endphp
            @unless ($loop->first)
                <hr class="border-sky/40">
            @endunless
            {{-- Name, then the numbers, then the details. On wider screens the numbers move to a right-aligned column, so they read down the page. --}}
            <div class="op-row relative flex flex-col gap-0.5 sm:grid sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-center sm:gap-x-3">
                {{-- A report is the one thing to act on, so it alone sits beside the name. --}}
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 pr-12 sm:col-start-1 sm:row-start-1 sm:pr-0">
                    <p class="min-w-0 max-w-full truncate text-[14px] font-semibold tracking-tight {{ $ws->materials_count === 0 || $unvisited ? 'text-muted' : 'text-ink' }}">
                        <a href="{{ route('courses.index', ['workspace' => $ws->slug]) }}" class="decoration-muted/60 underline-offset-4 after:absolute after:inset-y-0 after:left-0 after:right-14 hover:underline">{{ $ws->name }}</a>
                    </p>
                    @if ($ws->reported_count > 0)
                        <a href="{{ route('operator.dashboard') }}" class="relative z-10 -my-3 inline-flex min-h-11 shrink-0 items-center text-[12px] font-semibold text-danger underline-offset-4 hover:underline sm:my-0 sm:min-h-0">{{ $ws->reported_count }} reported</a>
                    @endif
                </div>
                @if ($ws->recent_arrivals > 0 || $unvisited || $sortedFact)
                <div class="flex flex-wrap items-center gap-x-1.5 whitespace-nowrap text-[12px] tabular-nums text-muted sm:col-start-2 sm:row-span-2 sm:row-start-1 sm:block sm:text-right">
                    @if ($ws->recent_arrivals > 0)
                        <p class="text-[13px] font-semibold text-ink" title="Visits in the last 30 days">{{ number_format($ws->recent_arrivals) }} {{ Str::plural('visit', $ws->recent_arrivals) }}</p>
                    @elseif ($unvisited)
                        <p class="font-semibold" title="Opened only by its owner, if at all">no visitors in 30 days</p>
                    @endif
                    @if ($sortedFact)
                        @if ($ws->recent_arrivals > 0 || $unvisited)
                            <span aria-hidden="true" class="text-muted/60 sm:hidden">·</span>
                        @endif
                        <p class="sm:mt-0.5">{{ $sortedFact }}</p>
                    @endif
                </div>
                @endif
                {{-- A line breaks between facts, never inside one. --}}
                <div class="text-[12px] text-muted sm:col-start-1 sm:row-start-2">
                    <p class="[&>a]:whitespace-nowrap [&>span]:whitespace-nowrap">
                        {{-- Courses only matter while there are no files. --}}
                        @if ($ws->materials_count > 0)
                            <span>{{ $ws->materials_count }} {{ Str::plural('file', $ws->materials_count) }}</span>
                            @if ($storagePct >= 75 && $boardSort !== 'largest')
                                · {{ $sizeFact }}
                            @endif
                            @if ($openedFact && $sortedFact !== $openedFact)
                                · {{ $openedFact }}
                            @endif
                        @elseif ($ws->courses_count > 0)
                            <span>{{ $ws->courses_count }} {{ Str::plural('course', $ws->courses_count) }}, no files yet</span>
                        @else
                            <span>Nothing added yet</span>
                        @endif
                        {{-- A search finds archived boards too, among the open ones. --}}
                        @if ($ws->archived_at && $boardSort !== 'archived')
                            · {{ $ago('archived', $ws->archived_at) }}
                        @endif
                        @if ($ws->message_count > 0)
                            · <a href="{{ route('operator.dashboard', ['tab' => 'suggestions']) }}" class="relative z-10 hover:underline">{{ $ws->message_count }} {{ Str::plural('message', $ws->message_count) }}</a>
                        @endif
                        @if ($ws->materials_count === 0)
                            @php $daysLeft = max(0, (int) ceil(now()->diffInDays($ws->removalDueAt(), false))); @endphp
                            · <span class="!whitespace-normal" title="Boards with no files are removed if nobody opens them for {{ $ws->abandonedAfterDays() }} days">{{ $daysLeft > 0 ? 'removed in '.$daysLeft.' '.Str::plural('day', $daysLeft) : 'removed at the next cleanup' }}{{ $ws->abandon_warned_at ? ', owner warned' : '' }}</span>
                        @endif
                        @if ($ws->top_country)
                            · <span title="Most visits in 30 days came from here">{{ $ws->top_country }}</span>
                        @endif
                        @if ($ws->referrer)
                            · <a href="{{ route('operator.dashboard', ['tab' => 'ambassadors']) }}" class="relative z-10 hover:underline">via {{ \App\Models\Ambassador::refLabel($ws->referrer) }}</a>
                        @endif
                        @if ($ws->uploads_owner_only)
                            · <span class="font-medium text-ink" title="Only the owner can add files: usually a teacher">owner uploads only</span>
                        @endif
                        @if ($ws->operator_note)
                            · <span @if ($ws->operator_note_seen_at) title="Owner opened the board {{ $ws->operator_note_seen_at->diffForHumans() }}" @endif>{{ $ws->operator_note_seen_at ? 'note seen' : 'note sent' }}</span>
                        @endif
                    </p>
                </div>
                <details class="op-menu absolute right-1.5 top-1.5 z-10 sm:relative sm:right-auto sm:top-auto sm:col-start-3 sm:row-span-2 sm:row-start-1">
                    <summary aria-label="Actions for {{ $ws->name }}"
                             class="op-press flex size-11 cursor-pointer list-none items-center justify-center rounded-full text-muted marker:hidden hover:bg-sky/40 hover:text-ink sm:size-9">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="currentColor"><circle cx="4" cy="10" r="1.6"/><circle cx="10" cy="10" r="1.6"/><circle cx="16" cy="10" r="1.6"/></svg>
                    </summary>
                    <div class="absolute right-0 top-full z-20 mt-1 w-48 rounded-xl border border-sky bg-surface p-1 text-left shadow-xl">
                        <button type="button" data-dialog-open="note-{{ $ws->id }}"
                                class="block min-h-11 w-full cursor-pointer rounded-lg px-3 py-2 text-left text-[13px] font-semibold text-ink hover:bg-sky/30 sm:min-h-0">
                            {{ $ws->operator_note ? 'Edit note to owner' : 'Note to owner' }}
                        </button>
                        <span class="my-1 block h-px bg-sky/60"></span>
                        <form method="POST" action="{{ route($ws->archived_at ? 'operator.boards.unarchive' : 'operator.boards.archive', $ws->id) }}">
                            @csrf
                            <button type="submit" class="block min-h-11 w-full cursor-pointer rounded-lg px-3 py-2 text-left text-[13px] font-semibold text-muted hover:bg-sky/30 sm:min-h-0">
                                {{ $ws->archived_at ? 'Unarchive board' : 'Archive board' }}
                            </button>
                        </form>
                        <button type="button" data-dialog-open="delete-board-{{ $ws->id }}"
                                class="block min-h-11 w-full cursor-pointer rounded-lg px-3 py-2 text-left text-[13px] font-semibold text-danger hover:bg-danger/10 sm:min-h-0">
                            Delete board…
                        </button>
                    </div>
                </details>
            </div>

            <dialog id="note-{{ $ws->id }}" aria-labelledby="note-title-{{ $ws->id }}"
                    @if ((int) session('noteFor') === $ws->id) data-dialog-autoopen @endif
                    class="op-dialog mb-0 mt-auto w-full max-w-none rounded-t-2xl p-0 shadow-2xl sm:m-auto sm:w-[calc(100%-2rem)] sm:max-w-lg sm:rounded-2xl">
                <form method="POST" action="{{ route('operator.boards.note', $ws->id) }}" class="px-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-6">
                    @csrf
                    <h2 id="note-title-{{ $ws->id }}" class="text-[16px] font-bold tracking-tight text-ink wrap-anywhere">Note to the owner of “{{ $ws->name }}”</h2>
                    <p class="mt-1 text-[13px] text-muted">Shown only to them, on their board, until they dismiss it. They reply through the suggestion form, and replies land in your Inbox.</p>
                    <label for="note-text-{{ $ws->id }}" class="sr-only">Note</label>
                    <div class="relative -mx-1 mt-3 overflow-clip p-1">
                        <textarea id="note-text-{{ $ws->id }}" name="note" rows="4" maxlength="500" required
                                  placeholder="e.g. Hi from the SlipNote team. Your class uses this a lot. Could we ask you two quick questions?"
                                  class="block w-full resize-y rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[15px] text-ink shadow-inner placeholder:text-muted">{{ (int) session('noteFor') === $ws->id ? old('note') : $ws->operator_note }}</textarea>
                    </div>
                    @if ((int) session('noteFor') === $ws->id)
                        @error('note')
                            <span role="alert" class="mt-1.5 block text-[13px] text-danger">{{ $message }}</span>
                        @enderror
                    @endif
                    <div class="mt-5 flex flex-wrap items-center justify-between gap-2">
                        @if ($ws->operator_note)
                            <button type="submit" name="note" value="" formnovalidate
                                    class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-1 text-[13px] font-semibold text-danger hover:underline">
                                Remove note
                            </button>
                        @else
                            <span></span>
                        @endif
                        <div class="flex items-center gap-2">
                            <button type="button" data-dialog-close
                                    class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[14px] font-semibold text-muted">Cancel</button>
                            <button type="submit"
                                    class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full bg-neon px-5 text-[14px] font-semibold text-white">
                                {{ $ws->operator_note ? 'Update note' : 'Send note' }}
                            </button>
                        </div>
                    </div>
                    @if ($ws->operator_note_at)
                        <p class="mt-3 text-[12px] text-muted">Sent {{ $ws->operator_note_at->diffForHumans() }}.</p>
                    @endif
                </form>
            </dialog>

            <dialog id="delete-board-{{ $ws->id }}" aria-labelledby="delete-title-{{ $ws->id }}"
                    @if ((int) session('deleteFor') === $ws->id) data-dialog-autoopen @endif
                    class="op-dialog mb-0 mt-auto w-full max-w-none rounded-t-2xl p-0 shadow-2xl sm:m-auto sm:w-[calc(100%-2rem)] sm:max-w-sm sm:rounded-2xl">
                <div class="px-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-6">
                    <h2 id="delete-title-{{ $ws->id }}" class="text-[16px] font-bold tracking-tight text-ink wrap-anywhere">Delete “{{ $ws->name }}”?</h2>
                    <p class="mt-3 text-[13px] leading-relaxed text-ink/80">
                        @if ($ws->materials_count > 0)
                            Its {{ $ws->courses_count }} {{ Str::plural('course', $ws->courses_count) }} and {{ $ws->materials_count }} {{ Str::plural('file', $ws->materials_count) }} ({{ $size }}) go for good, for everyone.
                        @else
                            It has no files{{ $ws->courses_count > 0 ? ', and its '.$ws->courses_count.' '.Str::plural('course', $ws->courses_count).' go with it' : '' }}.
                        @endif
                        The board's link and its owner link stop working. This can't be undone.
                    </p>
                    <form method="POST" action="{{ route('operator.boards.delete', $ws->id) }}" class="mt-4">
                        @csrf
                        <label for="delete-secret-{{ $ws->id }}" class="mb-1.5 block text-[13px] font-semibold text-ink">Type the operator secret to confirm</label>
                        <input id="delete-secret-{{ $ws->id }}" name="secret" type="password" required autocomplete="off"
                               class="block min-h-11 w-full rounded-xl border border-sky bg-base px-3.5 text-[15px] text-ink shadow-inner">
                        @if ((int) session('deleteFor') === $ws->id)
                            @error('deleteSecret')
                                <span role="alert" class="mt-1.5 block text-[13px] text-danger">{{ $message }}</span>
                            @enderror
                        @endif
                        <div class="mt-5 flex items-center justify-end gap-2">
                            <button type="button" data-dialog-close
                                class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[14px] font-semibold text-muted">Cancel</button>
                            <button type="submit"
                                    class="op-press btn-danger inline-flex min-h-11 cursor-pointer items-center rounded-full px-5 text-[14px] font-semibold">
                                Delete board
                            </button>
                        </div>
                    </form>
                </div>
            </dialog>
        @empty
            <p class="px-4 py-8 text-center text-[14px] text-muted">{{ $boardQuery !== '' ? 'No board matches “'.$boardQuery.'”.' : ($boardSort === 'archived' ? 'No archived boards.' : 'No boards yet.') }}</p>
        @endforelse
    </div>
    @if ($recent->isNotEmpty())
        <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-[13px] text-muted">
                @if ($boardQuery !== '')
                    {{ $recent->firstItem() }}–{{ $recent->lastItem() }} of {{ number_format($recent->total()) }} {{ Str::plural('board', $recent->total()) }} matching “{{ $boardQuery }}”.
                @else
                    {{ $recent->firstItem() }}–{{ $recent->lastItem() }} of {{ number_format($recent->total()) }}{{ $showEmpty || $boardSort === 'archived' ? '' : ' with files' }}, {{ ['archived' => 'latest archived first', 'newest' => 'newest first', 'visited' => 'most visited first (30 days)', 'opened' => 'most recently opened first', 'largest' => 'largest first'][$boardSort] }}.
                @endif
                @if ($boardQuery === '' && $boardSort !== 'archived' && $stats['empty_boards'] > 0)
                    <a href="{{ route('operator.dashboard', array_filter(['tab' => 'boards', 'sort' => $boardSort === $defaultSort ? null : $boardSort, 'empty' => $showEmpty ? null : 1])) }}"
                       class="-my-3 inline-flex min-h-11 items-center font-semibold text-ink underline decoration-muted/50 underline-offset-2 hover:decoration-ink sm:my-0 sm:min-h-0">{{ $showEmpty ? 'Hide empty boards' : 'Show '.$stats['empty_boards'].' empty '.Str::plural('board', $stats['empty_boards']) }}</a>
                @endif
            </p>
            @if ($recent->hasPages())
                <nav aria-label="Board pages" class="flex shrink-0 items-center gap-2 text-[13px]">
                    @if ($recent->onFirstPage())
                        <span class="op-pill inline-flex min-h-11 items-center rounded-full px-4 font-semibold text-muted opacity-50 sm:min-h-9" aria-disabled="true">← Newer</span>
                    @else
                        <a href="{{ $recent->previousPageUrl() }}" rel="prev" class="op-pill op-press inline-flex min-h-11 items-center rounded-full px-4 font-semibold text-ink sm:min-h-9">← Newer</a>
                    @endif
                    <span class="px-1 tabular-nums text-muted">Page {{ $recent->currentPage() }} of {{ $recent->lastPage() }}</span>
                    @if ($recent->hasMorePages())
                        <a href="{{ $recent->nextPageUrl() }}" rel="next" class="op-pill op-press inline-flex min-h-11 items-center rounded-full px-4 font-semibold text-ink sm:min-h-9">Older →</a>
                    @else
                        <span class="op-pill inline-flex min-h-11 items-center rounded-full px-4 font-semibold text-muted opacity-50 sm:min-h-9" aria-disabled="true">Older →</span>
                    @endif
                </nav>
            @endif
        </div>
    @endif
    @if ($stats['archived_boards'] > 0 && $boardSort !== 'archived')
        <p class="mt-1 text-[13px]">
            <a href="{{ route('operator.dashboard', ['tab' => 'boards', 'sort' => 'archived']) }}"
               class="inline-flex min-h-11 items-center font-semibold text-ink underline decoration-muted/50 underline-offset-2 hover:decoration-ink sm:min-h-8">See {{ $stats['archived_boards'] }} archived {{ Str::plural('board', $stats['archived_boards']) }}</a>
        </p>
    @endif
    @endif

    @if ($tab === 'reported')
    @if ($materials->isNotEmpty())
        @if ($reportedTotal > $materials->count())
            <p class="mb-3 text-[13px] text-muted">Showing the top {{ $materials->count() }} of {{ $reportedTotal }}; clear these to see the rest.</p>
        @endif
        @php
            // Copyright and harm are a list of their own, read first. A course can appear in both,
            // because "Dismiss all" must never reach a serious report.
            $reportSections = $reportGroups->groupBy(fn ($g) => $g->first()->serious_report ? 'serious' : 'other');
            // The reason picked stands out; the reporter's own words follow in quotes.
            $reasonText = function (?string $reason, ?int $limit = null): \Illuminate\Support\HtmlString {
                [$label, $note] = \App\Models\Report::splitReason($reason);
                $note = $note !== null && $limit ? Str::limit($note, $limit) : $note;

                return new \Illuminate\Support\HtmlString(implode(' ', array_filter([
                    $label !== null ? '<span class="font-medium text-ink">'.e($label).'</span>' : null,
                    $note !== null && $note !== '' ? '“'.e($note).'”' : null,
                ])));
            };
        @endphp
        <div class="space-y-6">
        @foreach (['serious' => 'Copyright or harm', 'other' => 'Other reports'] as $sectionKey => $sectionTitle)
            @continue(! $reportSections->has($sectionKey))
            <div>
            @if ($reportSections->has('serious'))
                <h3 class="mb-2 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">{{ $sectionTitle }}</h3>
            @endif
            <div class="op-card divide-y divide-sky/40">
            @foreach ($reportSections[$sectionKey] as $group)
                @php
                    $first = $group->first();
                    $course = $first->course;
                    $workspace = $course->workspace;
                    $courseUrl = route('course.show', ['workspace' => $workspace->slug, 'slug' => $course->slug]);
                    $boardUrl = route('courses.index', ['workspace' => $workspace->slug]);
                    $groupKey = $course->id.'-'.(int) $first->serious_report;
                    $allReports = $group->flatMap(fn ($m) => $m->reports);
                    $reasonsHere = $allReports->pluck('reason')->unique();
                    // Five files flagged for one reason need saying once.
                    $sharedReason = $group->count() > 1 && $reasonsHere->count() === 1 ? $reasonsHere->first() : null;
                    $canDismissAll = $group->count() > 1 && ! $first->serious_report;
                @endphp
                <section>
                    {{-- Several files from one course share a heading; a lone file says where it's from in its own row. --}}
                    @if ($group->count() > 1)
                    <div class="flex items-center justify-between gap-3 px-3.5 pt-2 sm:gap-4 sm:px-4.5 sm:pt-3">
                        <div class="min-w-0">
                            <p class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[13px] font-semibold text-ink">
                                <a href="{{ $boardUrl }}" class="underline-offset-4 hover:underline">{{ $workspace->name }}</a>
                                <span aria-hidden="true" class="text-muted/50">·</span>
                                <a href="{{ $courseUrl }}" class="underline-offset-4 hover:underline">{{ $course->code }}</a>
                                @unless ($canDismissAll)
                                    <span aria-hidden="true" class="text-muted/50">·</span>
                                    <span class="font-medium text-muted">{{ $group->count() }} files</span>
                                @endunless
                            </p>
                            @if ($sharedReason)
                                <p class="mt-1 text-[13px] leading-snug text-muted">{{ $reasonText($sharedReason) }}</p>
                            @endif
                        </div>
                        @if ($canDismissAll)
                            <button type="button" data-dialog-open="dismiss-all-{{ $groupKey }}"
                                    class="op-press -mr-3.5 inline-flex h-11 shrink-0 cursor-pointer items-center justify-center rounded-full px-3.5 text-[13px] font-semibold text-muted hover:bg-sky/40 hover:text-ink sm:mr-0 sm:h-8 sm:text-[12px]">
                                Dismiss all {{ $group->count() }}
                            </button>
                            <dialog id="dismiss-all-{{ $groupKey }}"
                                    class="op-dialog m-auto w-[calc(100%-2rem)] max-w-sm rounded-2xl p-0 shadow-2xl">
                                <div class="px-6 py-6">
                                    <h2 class="text-[16px] font-bold tracking-tight text-ink">Dismiss all {{ $group->count() }}?</h2>
                                    <p class="mt-1 text-[13px] text-muted">{{ $course->code }} · {{ $workspace->name }}</p>
                                    <p class="mt-3 text-[13px] leading-relaxed text-ink/80">This clears the reports on these files. They stay up and visible to everyone. You can undo for 5 minutes, or until your next change.</p>
                                    <div class="mt-5 flex items-center justify-end gap-2">
                                        <button type="button" data-dialog-close
                                                class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[14px] font-semibold text-muted">Cancel</button>
                                        <form method="POST" action="{{ route('operator.dismiss-many') }}">
                                            @csrf
                                            @foreach ($group as $material)
                                                <input type="hidden" name="ids[]" value="{{ $material->id }}">
                                            @endforeach
                                            <button type="submit"
                                                    class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full bg-neon px-5 text-[14px] font-semibold text-white">
                                                Dismiss all {{ $group->count() }}
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </dialog>
                        @endif
                    </div>
                    @endif

                    @foreach ($group as $material)
                        @php
                            $reasons = $material->reports->whereNotNull('reason');
                            $reviewUrl = $material->previewUrl() ?? $material->downloadUrl();
                            $reviewLabel = $material->previewUrl() ? 'Open' : 'Download';
                            $latest = $reasons->first();
                            $context = $course->code.' · '.$material->displayName();
                        @endphp
                        @unless ($loop->first)
                            <hr class="mx-3.5 border-sky/30 sm:mx-4.5">
                        @endunless
                        <div class="op-row flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between sm:gap-5">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[15px] font-semibold tracking-tight text-ink">{{ $material->displayName() }}</p>
                                {{-- Why it was reported comes first: it's what the decision rests on. --}}
                                @if ($reasons->count() === 1 && ! $sharedReason)
                                    <p class="mt-0.5 text-[13px] leading-snug text-muted">{{ $reasonText($latest->reason) }}</p>
                                @elseif ($reasons->count() > 1)
                                    <details class="group mt-0.5">
                                        <summary class="flex cursor-pointer list-none flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[13px] leading-snug text-muted marker:hidden sm:flex-nowrap">
                                            <span class="line-clamp-2 min-w-0 basis-full sm:basis-auto sm:truncate">{{ $reasonText($latest->reason, 70) }}</span>
                                            <span class="shrink-0 whitespace-nowrap font-medium text-ink/80">+{{ $reasons->count() - 1 }} more</span>
                                            <svg aria-hidden="true" class="size-3 shrink-0 transition-transform duration-150 group-open:rotate-180" style="transition-timing-function: var(--ease-out)" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 8l4 4 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        </summary>
                                        <ul class="mt-1.5 space-y-1 border-l-2 border-sky/60 pl-3">
                                            @foreach ($reasons as $report)
                                                <li class="text-[12px] text-muted [&>span:last-child]:whitespace-nowrap">
                                                    {{ $reasonText($report->reason) }} · {{ $ago('', $report->created_at) }}
                                                </li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @endif
                                <p class="mt-1 text-[12px] text-muted [&>span]:whitespace-nowrap">
                                    @if ($group->count() === 1)
                                        <a href="{{ $boardUrl }}" class="underline-offset-4 hover:text-ink hover:underline">{{ $workspace->name }}</a> ·
                                        <a href="{{ $courseUrl }}" class="whitespace-nowrap underline-offset-4 hover:text-ink hover:underline">{{ $course->code }}</a> ·
                                    @endif
                                    {{-- "+1 more" counts the reasons, so this is only for reports that came without one. --}}
                                    @if ($material->reports_count > max(1, $reasons->count()))
                                        <span>{{ $material->reports_count }} reports</span> ·
                                    @endif
                                    {{ $ago('', $material->reports->max('created_at')) }}
                                </p>
                            </div>

                            <div class="flex shrink-0 items-center gap-1 sm:justify-end">
                                {{-- The one outlined button: look at the file before deciding. --}}
                                @if ($reviewUrl)
                                    <a href="{{ $reviewUrl }}" aria-label="{{ $reviewLabel }} {{ $material->displayName() }}"
                                       class="op-press op-pill mr-1 inline-flex h-11 items-center justify-center rounded-full px-5 max-[359px]:px-4 text-[13px] font-semibold text-ink sm:h-8 sm:px-3.5 sm:text-[12px]">{{ $reviewLabel }}</a>
                                @endif
                                {{-- No pop-up: nothing is deleted, and the next page offers Undo. --}}
                                <form method="POST" action="{{ route('operator.dismiss', $material->id) }}" class="{{ $reviewUrl ? '' : 'max-sm:-ml-3.5' }}">
                                    @csrf
                                    <button type="submit"
                                            title="Clear the reports — the file stays up"
                                            class="op-press inline-flex h-11 cursor-pointer items-center justify-center rounded-full px-3.5 max-[359px]:px-2.5 text-[13px] font-semibold text-muted hover:bg-sky/40 hover:text-ink sm:h-8 sm:text-[12px]">Dismiss</button>
                                </form>
                                <button type="button" data-dialog-open="remove-{{ $material->id }}"
                                        title="Delete the file"
                                        class="op-press inline-flex h-11 cursor-pointer items-center justify-center rounded-full px-3.5 max-[359px]:px-2.5 text-[13px] font-semibold text-danger hover:bg-danger/10 sm:h-8 sm:text-[12px]">Remove</button>
                            </div>

                            <dialog id="remove-{{ $material->id }}"
                                    class="op-dialog m-auto w-[calc(100%-2rem)] max-w-sm rounded-2xl p-0 shadow-2xl">
                                <div class="px-6 py-6">
                                    <h2 class="text-[16px] font-bold tracking-tight text-ink">Remove this file?</h2>
                                    <p class="mt-1 text-[13px] text-muted">{{ $context }} · {{ $workspace->name }}</p>
                                    <p class="mt-3 text-[13px] leading-relaxed text-ink/80">Both buttons delete the file and its reports. Block it if it’s harmful, so the same file can’t be uploaded again. You can undo for 5 minutes, or until your next change.</p>
                                    <form method="POST" action="{{ route('operator.remove', $material->id) }}" class="mt-5 grid gap-2">
                                        @csrf
                                        <button type="submit" name="allow_reupload" value="1"
                                                class="op-press inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full border border-sky/50 bg-surface px-5 text-[14px] font-semibold text-ink">
                                            Remove, allow re-upload
                                        </button>
                                        <button type="submit"
                                                class="op-press btn-danger inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full px-5 text-[14px] font-semibold">
                                            Remove and block
                                        </button>
                                        {{-- Selected first, so a stray Enter doesn't remove the file. --}}
                                        <button type="button" data-dialog-close autofocus
                                                class="op-press inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full px-4 text-[14px] font-semibold text-muted">Cancel</button>
                                    </form>
                                </div>
                            </dialog>
                        </div>
                    @endforeach
                </section>
            @endforeach
            </div>
            </div>
        @endforeach
        </div>
    @else
        <div class="op-card flex items-center gap-3 px-5 py-4">
            <svg aria-hidden="true" class="size-5 shrink-0 text-muted" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10.5l4 4 8-9"/></svg>
            <p class="text-[14px] text-muted"><span class="font-semibold text-ink">Nothing reported.</span> Flagged files appear here.</p>
        </div>
    @endif
    @endif
</div>
</x-layouts.operator>
