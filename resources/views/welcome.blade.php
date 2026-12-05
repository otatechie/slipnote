<x-layouts.app
    title="Never ask “who has the notes?” again"
    description="The free, no-login board where your class keeps its notes and slides, sorted by course. One link, no accounts, no setup."
    :indexable="true">

    <x-slot:head>
        <link rel="canonical" href="{{ url('/') }}">

        <meta property="og:type" content="website">
        <meta property="og:site_name" content="SlipNote">
        <meta property="og:title" content="SlipNote: Never ask “who has the notes?” again">
        <meta property="og:description" content="One link for your whole class's notes and slides, sorted by course. Free, no accounts, no setup.">
        <meta property="og:url" content="{{ url('/') }}">
        <meta property="og:image" content="{{ url('/og.png') }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="SlipNote: Never ask “who has the notes?” again">
        <meta name="twitter:description" content="One link for your whole class's notes and slides, sorted by course. Free, no accounts, no setup.">
        <meta name="twitter:image" content="{{ url('/og.png') }}">

        <script type="application/ld+json">
        {
            "@@context": "https://schema.org",
            "@@type": "SoftwareApplication",
            "name": "SlipNote",
            "url": "{{ url('/') }}",
            "applicationCategory": "EducationalApplication",
            "operatingSystem": "Web",
            "offers": {
                "@@type": "Offer",
                "price": "0",
                "priceCurrency": "USD"
            },
            "description": "The free, no-login board where your class keeps its notes and slides, sorted by course."
        }
        </script>
    </x-slot:head>

    <div class="lp flex-1">
        {{-- The fade keeps page text from showing in the gap above the floating bar. --}}
        <header class="sticky top-0 z-30 bg-linear-to-b from-base from-50% to-transparent px-3 pt-3 sm:px-6 sm:pt-4">
            <div class="mx-auto flex h-14 max-w-5xl items-center justify-between gap-3 rounded-full bg-surface pl-4 pr-2 shadow-[0_1px_2px_rgba(16,24,40,0.06),0_10px_30px_-12px_rgba(16,24,40,0.18)] ring-1 ring-sky/60 sm:h-16 sm:pl-6 sm:pr-3">
                <a href="{{ route('welcome') }}" class="inline-flex items-center gap-1.5 text-[16px] font-bold text-ink">
                    <img src="/logo-mark.png" alt="" class="size-6">
                    SlipNote
                </a>
                <nav class="flex items-center gap-1" aria-label="Main navigation">
                    <a href="#how" class="hidden rounded-full px-3 py-2 text-[14px] font-medium text-muted hover:text-ink sm:inline-flex">How it works</a>
                    <a href="#features" class="hidden rounded-full px-3 py-2 text-[14px] font-medium text-muted hover:text-ink sm:inline-flex">Compare</a>
                    <a href="#faq" class="hidden rounded-full px-3 py-2 text-[14px] font-medium text-muted hover:text-ink md:inline-flex">Questions</a>
                    <a href="{{ route('start') }}" class="op-press ml-1 inline-flex min-h-10 items-center rounded-full bg-neon px-4 text-[14px] font-semibold text-white sm:ml-2">
                        Create a board
                    </a>
                </nav>
            </div>
        </header>

        <main>
            @php $heroHost = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'slipnote.co'; @endphp
            <section class="px-4 pb-10 pt-8 sm:px-6 sm:pb-14 sm:pt-12">
                <div class="mx-auto grid max-w-5xl items-center gap-12 lg:grid-cols-[1.1fr_0.9fr] lg:gap-14">
                    <div>
                        <h1 class="text-[30px] font-bold leading-[1.15] tracking-[-0.02em] text-ink sm:text-balance sm:text-[46px]">
                            Share your class’s notes and slides with one link.
                        </h1>
                        <p class="mt-5 max-w-xl text-balance text-[17px] leading-7 text-muted sm:text-[18px] sm:leading-8">
                            A free board for your class, sorted by course. No account needed.
                        </p>
                        <div class="mt-7 flex flex-wrap items-center gap-x-4 gap-y-3 sm:mt-8">
                            <a href="{{ route('start') }}" class="op-press inline-flex min-h-12 items-center justify-center rounded-full bg-neon px-6 text-[16px] font-semibold text-white">
                                Create a board
                            </a>
                            <a href="#how" class="inline-flex min-h-12 items-center text-[15px] font-semibold text-neon underline-offset-4 hover:underline">
                                See how it works
                            </a>
                        </div>
                        <p class="mt-4 text-[14px] text-muted">
                            Already have a board? <a href="{{ route('start') }}" class="font-medium text-ink underline decoration-muted/50 underline-offset-4 hover:decoration-ink">Open one here</a>.
                        </p>
                    </div>

                    <figure role="img" aria-label="Your class group chat. A classmate asks who has the ECON 201 slides, another says it was sent last week, scroll up. You post the SlipNote board link, with 6 courses and 48 files, and a classmate replies: finally."
                            class="lp-stage relative mx-auto w-full max-w-md overflow-hidden rounded-[24px] px-3 pb-5 pt-10 sm:rounded-[28px] sm:px-8 sm:pb-8 sm:pt-12 lg:max-w-none">
                        <figcaption aria-hidden="true" class="absolute left-4 top-3.5 text-[12px] font-medium text-muted sm:left-8 sm:top-4">In your class group chat</figcaption>

                        <div aria-hidden="true" class="lp-phone relative mx-auto w-full max-w-[360px] overflow-hidden rounded-[28px] bg-surface shadow-[0_1px_2px_rgba(16,24,40,0.06),0_24px_60px_-24px_rgba(16,24,40,0.35)]">
                            <div class="flex items-center gap-3 px-4 pb-2 pt-3">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-base text-muted">
                                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate text-[14px] font-semibold text-ink">ECON Level 200</p>
                                    <p class="text-[11px] text-muted">142 members</p>
                                </div>
                            </div>

                            <div class="space-y-2 px-3 pb-3 text-[14px] leading-5">
                                @foreach ([
                                    ['Ama', 'lp-name-1', 'Please who has the ECON 201 slides from Tuesday?', '9:41'],
                                    ['Yaw', 'lp-name-3', 'I sent it last week, scroll up', '9:44'],
                                ] as [$who, $nameClass, $text, $time])
                                    <div class="w-fit max-w-[85%] lp-bubble rounded-2xl rounded-bl-md bg-base px-3 py-1.5">
                                        <p class="text-[11px] font-semibold {{ $nameClass }}">{{ $who }}</p>
                                        <p class="text-ink">{{ $text }}<span class="ml-2 inline-block align-baseline text-[10px] text-muted">{{ $time }}</span></p>
                                    </div>
                                @endforeach

                                <div class="lp-mine ml-auto w-fit max-w-[90%] rounded-2xl rounded-br-md p-1.5">
                                    <div class="flex items-center gap-2.5 lp-bubble rounded-xl bg-surface p-2 shadow-[0_1px_2px_rgba(16,24,40,0.08)]">
                                        <img src="/logo-mark.png" alt="" class="size-9 shrink-0 rounded-lg">
                                        <div class="min-w-0">
                                            <p class="truncate text-[13px] font-semibold text-ink">ECON Level 200</p>
                                            <p class="truncate text-[12px] text-muted">6 courses · 48 files · {{ $heroHost }}</p>
                                        </div>
                                    </div>
                                    <p class="px-1.5 pb-0.5 pt-1.5 text-ink">Everything is on the board now
                                        <span class="ml-2 inline-flex items-center gap-0.5 align-baseline text-[10px] text-muted">9:47
                                            <svg class="size-3.5 text-neon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12.5l4 4 9-9.5"/><path d="M10 15.5l1 1 9-9.5"/></svg>
                                        </span>
                                    </p>
                                </div>

                                <div class="w-fit max-w-[85%] lp-bubble rounded-2xl rounded-bl-md bg-base px-3 py-1.5">
                                    <p class="text-[11px] font-semibold lp-name-2">Kofi</p>
                                    <p class="text-ink">Finally. Thank you!<span class="ml-2 inline-block align-baseline text-[10px] text-muted">9:48</span></p>
                                </div>
                            </div>

                            <div class="hidden px-3 pb-3 sm:block">
                                <div class="flex items-center gap-2 lp-bubble rounded-full bg-base py-1.5 pl-3 pr-1.5">
                                    <svg class="size-4 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                                    <span class="flex-1 text-[13px] text-muted">Message</span>
                                    <span class="flex size-7 items-center justify-center rounded-full lp-mine text-neon">
                                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5"/><path d="m5 12 7-7 7 7"/></svg>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </figure>
                </div>
            </section>

            @php $howHost = $heroHost; @endphp
            <section id="how" class="scroll-mt-24 px-4 py-10 sm:px-6 sm:py-14">
                <div class="mx-auto grid max-w-5xl gap-10 lg:grid-cols-[0.8fr_1.2fr] lg:gap-16">
                    <div>
                        <h2 class="text-[26px] font-bold tracking-[-0.02em] text-ink sm:text-[32px]">How it works</h2>
                        <p class="mt-2 max-w-sm text-[16px] leading-7 text-muted">One person sets the board up. Everyone else only needs the link.</p>

                        {{-- What a course looks like once the class has used it for a few weeks. --}}
                        <figure role="img" aria-label="A course page on a board: ECON 201 Microeconomics, with files under Notes, Slides and Past papers."
                                class="mt-6 w-full max-w-sm overflow-hidden rounded-2xl bg-surface">
                            <div class="flex items-center justify-between gap-3 px-4 pb-2.5 pt-3.5">
                                <div class="min-w-0">
                                    <p class="text-[11px] font-semibold text-muted">ECON Level 200</p>
                                    <p class="truncate text-[15px] font-bold tracking-tight text-ink">ECON 201 <span class="font-medium text-muted">Microeconomics</span></p>
                                </div>
                                <span class="shrink-0 rounded-full bg-teal/10 px-2 py-0.5 text-[10px] font-semibold text-teal">14 files</span>
                            </div>
                            {{-- Mirrors a real course page: section order, type badge (tablet up, as there) and
                                 who · when · size, with the type before the size on phones, where the badge is hidden. --}}
                            @foreach ([
                                ['Notes', [['Ama’s notes, weeks 1–3', 'PDF', '2h ago', '640 KB']]],
                                ['Slides', [['Week 3 — Elasticity', 'PPTX', '2d ago', '4.1 MB']]],
                                ['Past papers', [['2024 end of semester', 'PDF', '3w ago', '1.2 MB']]],
                            ] as [$section, $files])
                                <div class="border-t border-sky/70">
                                    <p class="px-4 pb-1 pt-2.5 text-[10px] font-semibold uppercase tracking-[0.08em] text-muted">{{ $section }}</p>
                                    @foreach ($files as [$name, $type, $meta, $size])
                                        <div class="flex items-start gap-2.5 px-4 py-1.5">
                                            <span class="mt-[2px] hidden w-9 shrink-0 rounded-[5px] bg-sky/40 py-px text-center text-[9px] font-semibold uppercase leading-4 tracking-wide text-muted sm:inline-block">{{ $type }}</span>
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-[12.5px] font-medium text-ink">{{ $name }}</p>
                                                <p class="truncate text-[10.5px] tabular-nums text-muted">{{ $meta }} · <span class="sm:hidden">{{ $type }}&nbsp;</span>{{ $size }}</p>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endforeach
                        </figure>
                        @if (filled(config('noteshare.demo_board')))
                            <p class="mt-3 text-[14px] text-muted">
                                <a href="{{ route('demo') }}" class="inline-flex items-center gap-1 font-semibold text-neon underline-offset-4 hover:underline">
                                    Try an example board <span aria-hidden="true">→</span>
                                </a>
                            </p>
                        @endif
                    </div>

                    <ol>
                        @foreach ([
                            ['link', 'Name the board', 'Name it after your class, like ECON Level 200 or Year 9 Science. You get two links: the board’s link, and a private owner link to keep safe.'],
                            ['courses', 'Add your courses', 'Add a course for each subject, like ECON 201 or Biology. Each gets a place for notes, slides and past papers.'],
                            ['share', 'Share the link', 'Post the board’s link in your WhatsApp group or show its QR code in class. Classmates can read, download and add files.'],
                        ] as $i => [$kind, $title, $body])
                            <li class="relative flex gap-5 {{ $loop->last ? '' : 'pb-10' }}">
                                @unless ($loop->last)
                                    <span aria-hidden="true" class="absolute bottom-1 left-[17.5px] top-12 w-px bg-sky"></span>
                                @endunless
                                <span aria-hidden="true" class="flex size-9 shrink-0 items-center justify-center rounded-full bg-surface text-[14px] font-semibold text-ink ring-1 ring-sky">{{ $i + 1 }}</span>
                                <div class="pt-1">
                                    <h3 class="text-[17px] font-semibold text-ink">{{ $title }}</h3>
                                    <p class="mt-1.5 max-w-md text-[15px] leading-6 text-muted">{{ $body }}</p>

                                    @if ($kind === 'share')
                                        <div aria-hidden="true" class="mt-3">
                                            <div class="inline-flex max-w-full items-center gap-3 rounded-xl bg-surface py-2 pl-3 pr-2 shadow-[0_1px_2px_rgba(16,24,40,0.06)]">
                                                <span class="truncate text-[13px] text-muted">{{ $howHost }}/<span class="font-medium text-ink">econ-level-200-k7q2xm</span></span>
                                                <svg class="size-8 shrink-0 text-ink" viewBox="0 0 21 21" fill="currentColor"><path d="M0 0h7v7H0zM2 2v3h3V2zM14 0h7v7h-7zm2 2v3h3V2zM0 14h7v7H0zm2 2v3h3v-3zM9 0h2v2H9zm0 3h3v3H9zm4 5h3v2h-3zm-4 1h2v3H9zm0 4h3v2H9zm5 1h2v2h-2zm3-1h4v2h-4zM9 17h2v4H9zm3 0h2v2h-2zm3 2h6v2h-6zm0-4h2v2h-2zM0 9h2v3H0zm3 0h3v2H3zm15 0h3v3h-3z"/></svg>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            @php
                $columns = [
                    ['name' => 'WhatsApp group', 'short' => 'WhatsApp', 'pick' => false],
                    ['name' => 'SlipNote', 'short' => 'SlipNote', 'pick' => true],
                    ['name' => 'Google Drive', 'short' => 'Drive', 'pick' => false],
                ];
                // [task, [[state, note], ...]] with state yes | no | part.
                $rows = [
                    ['Find week 3’s slides without scrolling', [['no', null], ['yes', null], ['part', 'If kept tidy']]],
                    ['Get files shared before you joined', [['no', null], ['yes', null], ['yes', null]]],
                    ['Download a course’s notes in one go', [['no', null], ['yes', null], ['yes', null]]],
                    ['See what’s new since you last looked', [['part', 'Messages only'], ['yes', null], ['no', null]]],
                    ['Let classmates add files without an account', [['yes', null], ['yes', null], ['part', 'Google account']]],
                    ['Keep files organised without anyone tidying', [['no', null], ['yes', null], ['no', null]]],
                ];
                // Blue only in SlipNote's column, so that column reads as one stripe; a yes
                // elsewhere is still a yes, in grey, so it doesn't outweigh the blue.
                $yesMark = fn (string $tone) => '<svg aria-hidden="true" class="mx-auto size-6 '.$tone.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9.25"/><path d="M8.25 12.25l2.5 2.5 5-5.25"/></svg><span class="sr-only">Yes</span>';
                $marks = [
                    'yes' => $yesMark('text-muted'),
                    'yes-pick' => $yesMark('text-neon'),
                    'no' => '<svg aria-hidden="true" class="mx-auto size-6 text-muted/45" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><circle cx="12" cy="12" r="9.25"/><path d="M9.5 9.5l5 5M14.5 9.5l-5 5"/></svg><span class="sr-only">No</span>',
                    'part' => '<svg aria-hidden="true" class="mx-auto size-6 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="9.25"/><path d="M8.5 12h7"/></svg><span class="sr-only">Partly</span>',
                ];
                $pickCell = 'sm:bg-surface';
            @endphp
            <section id="features" class="scroll-mt-24 px-4 py-10 sm:px-6 sm:py-14">
                <div class="mx-auto max-w-5xl">
                    <div class="max-w-2xl sm:mx-auto sm:text-center">
                        <h2 class="text-[26px] font-bold leading-[1.15] tracking-[-0.02em] text-ink sm:text-[40px]">Compare the three ways to share class files</h2>
                        <p class="mt-2 text-[16px] leading-7 text-muted sm:mt-4 sm:text-[18px]">Keep the WhatsApp group for talking. Put the board’s link in it.</p>
                    </div>

                    <table class="mt-8 w-full table-fixed border-separate border-spacing-0 text-left sm:mt-10">
                        <thead>
                            {{-- Phones have no header row: each cell names its tool itself, so a task and its
                                 three answers are read together, with nothing pinned at the top to glance back at. --}}
                            <tr class="hidden sm:table-row">
                                <th scope="col" class="pb-5 align-bottom text-[13px] font-medium text-muted sm:w-[40%]">What you want to do</th>
                                @foreach ($columns as $col)
                                    <th scope="col" class="px-5 pb-5 pt-6 text-center align-bottom text-[16px] font-semibold {{ $col['pick'] ? $pickCell.' rounded-t-2xl text-neon' : 'text-ink' }}">{{ $col['name'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $r => [$task, $cells])
                                @php $last = $r === count($rows) - 1; @endphp
                                {{-- On phones each task is a block: its name, then its three answers, each
                                     labelled with its tool. --}}
                                <tr class="sm:hidden">
                                    <th scope="colgroup" colspan="3" class="px-0 pb-2 text-left text-[15px] font-medium leading-6 text-ink {{ $r > 0 ? 'pt-6' : 'pt-0' }}">{{ $task }}</th>
                                </tr>
                                {{-- A hairline between desktop rows carries the eye from the task to the last column. --}}
                                @php $rule = $r > 0 ? ' sm:border-t sm:border-sky/70' : ''; @endphp
                                <tr>
                                    <th scope="row" class="hidden py-3.5 pr-4 align-top text-[15px] font-normal leading-6 text-ink sm:table-cell{{ $rule }}">{{ $task }}</th>
                                    @foreach ($cells as $i => [$state, $note])
                                        @php $pick = $columns[$i]['pick']; @endphp
                                        <td class="px-1 py-0 text-center align-top sm:px-5 sm:py-3.5{{ $rule }} {{ $pick ? $pickCell.($last ? ' sm:rounded-b-2xl sm:pb-7' : '') : '' }}">
                                            {{-- A partial answer is its note alone: a bare ⊖ read as "no". --}}
                                            <span class="flex flex-col items-center gap-2 px-1 pb-3.5 pt-3 sm:gap-1 sm:p-0">
                                                <span class="text-[12px] font-semibold leading-4 sm:hidden {{ $pick ? 'text-neon' : 'text-muted' }}">{{ $columns[$i]['short'] }}</span>
                                                @if ($state === 'part' && $note)<span class="py-1 text-[12px] leading-4 text-muted sm:py-0 sm:text-[13px] sm:leading-6"><span class="sr-only">Partly: </span>{{ $note }}</span>@else{!! $marks[$pick && $state === 'yes' ? 'yes-pick' : $state] !!}@if ($note)<span class="text-[12px] leading-4 text-muted">{{ $note }}</span>@endif @endif
                                            </span>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            @php
                $capBytes = (int) config('noteshare.workspace_storage_bytes');
                $capLabel = $capBytes >= 1_073_741_824
                    ? rtrim(rtrim(number_format($capBytes / 1_073_741_824, 1), '0'), '.').' GB'
                    : (int) round($capBytes / 1_048_576).' MB';
                $faqs = [
                    ['Is SlipNote free?', 'Yes, for every class.', 'Anyone can make a board, and there is no limit on how many classmates use it.'],
                    ['Do my classmates need an account?', 'No.', 'Nobody does, including you. Anyone with the link can open the board, download files and add files.'],
                    ['Can I stop others adding files?', 'Yes.', 'The owner can lock uploads so only they add files. Everyone else can still open and download. Teachers and lecturers running a board for a class they teach usually do this.'],
                    ['Is it only for universities?', 'No.', 'Teachers use it too: one board per class, a course for each subject, and uploads locked so only they add files. Their students just need the link.', ['Want one space for your whole school? Talk to us.', route('schools').'#ask']],
                    ['Who can see the files on a board?', 'Anyone with the link.', 'Boards are hidden from search engines and the links cannot be guessed, but a link can be passed on. Don’t upload anything you wouldn’t want a stranger to read.'],
                    ['What files can I upload?', 'PDF, Word, PowerPoint and images (PNG or JPG), up to 25 MB each.', "A board holds up to {$capLabel} in all. Deleting old files frees the space."],
                    ['Who can delete a file?', 'The person who uploaded it, and whoever set up the board.', 'After you upload, you can delete your file from the same phone or computer for 30 days. The person who set up the board can remove any file with their owner link. Everyone else can only read and add.'],
                    ['What if I lose my owner link?', 'We can email you a new one.', 'Add a recovery email on the board while you still have the owner link. Without one, the board stays up but can’t be managed.'],
                    ['What does SlipNote collect about me?', 'Almost nothing.', 'No accounts, no advertising and no tracking of individuals. It keeps the files you upload and a daily count of visits by country. The privacy page lists everything.'],
                ];
                $askWhatsApp = config('noteshare.feedback_whatsapp');
                $askEmail = config('noteshare.feedback_email');
                $askEmail = is_string($askEmail) && filter_var($askEmail, FILTER_VALIDATE_EMAIL) ? $askEmail : null;
            @endphp
            <section id="faq" class="scroll-mt-24 px-4 py-10 sm:px-6 sm:py-14">
                {{-- Laid out like "How it works" on desktop: heading and help on the left, questions
                     on the right. On phones the help line comes after the questions, as read. --}}
                <div class="mx-auto grid max-w-5xl lg:grid-cols-[0.8fr_1.2fr] lg:grid-rows-[auto_1fr] lg:gap-x-16">
                    <h2 class="text-[26px] font-bold tracking-[-0.02em] text-ink sm:text-[32px] lg:col-start-1 lg:row-start-1">Questions</h2>

                    {{-- Folded, so the list is a screen of questions, not six of answers.
                         The answers stay in the HTML, where search engines read them. --}}
                    <div class="mt-8 divide-y divide-sky border-y border-sky sm:mt-10 lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:mt-0 lg:self-start">
                        @foreach ($faqs as $faq)
                            @php [$q, $lead, $rest] = $faq; $more = $faq[3] ?? null; @endphp
                            <details class="group">
                                <summary class="-mx-2 flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 rounded-lg px-2 py-3 text-[16px] font-semibold leading-6 text-ink [&::-webkit-details-marker]:hidden">
                                    {{ $q }}
                                    <svg aria-hidden="true" class="size-4 shrink-0 text-muted transition-transform duration-200 group-open:rotate-180 motion-reduce:transition-none" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8l4 4 4-4"/></svg>
                                </summary>
                                <p class="max-w-prose pb-5 text-[15px] leading-6 text-muted">
                                    <span class="font-medium text-ink">{{ $lead }}</span> {{ $rest }}
                                    @if ($more)
                                        <a href="{{ $more[1] }}" class="font-medium text-ink underline decoration-muted/50 underline-offset-4 hover:decoration-ink">{{ $more[0] }}</a>
                                    @endif
                                </p>
                            </details>
                        @endforeach
                    </div>

                    @php $faqLink = 'font-medium text-ink underline decoration-muted/50 underline-offset-4 hover:decoration-ink'; @endphp
                    <p class="mt-10 text-[15px] leading-6 text-muted lg:col-start-1 lg:row-start-2 lg:mt-3 lg:max-w-sm">
                        @if ($askWhatsApp || $askEmail)
                            Didn’t find your answer?
                        @endif
                        @if ($askWhatsApp)
                            <a href="https://wa.me/{{ $askWhatsApp }}" class="{{ $faqLink }}" target="_blank" rel="noopener noreferrer">Ask on WhatsApp<span class="sr-only"> (opens in a new tab)</span></a>@if ($askEmail) or <a href="mailto:{{ $askEmail }}" class="{{ $faqLink }}">email us</a>@endif.
                        @elseif ($askEmail)
                            <a href="mailto:{{ $askEmail }}" class="{{ $faqLink }}">Email us</a>.
                        @endif
                        <span class="whitespace-nowrap">See also the <a href="{{ route('privacy') }}" class="{{ $faqLink }}">privacy page</a> and <a href="{{ route('terms') }}" class="{{ $faqLink }}">terms</a>.</span>
                    </p>
                </div>
            </section>

            <section class="px-4 pb-12 pt-4 sm:px-6 sm:pb-16 sm:pt-6">
                {{-- From 640px, py-8 and leading-8 match the 32px rule spacing in .lp-close, so the text sits on the lines. --}}
                <div class="lp-close mx-auto flex max-w-5xl flex-col items-stretch gap-5 overflow-hidden rounded-2xl p-6 shadow-[0_1px_2px_rgba(16,24,40,0.05),0_16px_40px_-24px_rgba(16,24,40,0.3)] sm:flex-row sm:items-center sm:justify-between sm:gap-8 sm:py-8 sm:pr-10">
                    <div>
                        <h2 class="max-w-xl text-balance text-[22px] font-bold leading-7 tracking-[-0.02em] text-ink sm:text-[26px] sm:leading-8">
                            Give your class one link for every file
                        </h2>
                        <p class="mt-2 max-w-lg text-pretty text-[15px] leading-6 text-muted sm:mt-1 sm:max-w-2xl sm:leading-8">
                            Set it up once. Classmates open it, find what they need, and add what they have.
                        </p>
                    </div>
                    <a href="{{ route('start') }}" class="op-press inline-flex min-h-12 shrink-0 items-center justify-center gap-2 rounded-full bg-neon px-5 text-[15px] font-semibold text-white sm:min-h-11">
                        Create a board
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                    </a>
                </div>
            </section>
        </main>
    </div>
</x-layouts.app>
