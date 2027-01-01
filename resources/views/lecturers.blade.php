<x-layouts.app title="For lecturers" :indexable="true" description="SlipNote for lecturers: boards stay off search engines, nothing is paywalled, and copyright takedowns are reviewed quickly — or run a board for your own course.">
<div class="op mx-auto w-full max-w-2xl flex-1 px-4 pb-10 pt-8 sm:px-5 sm:pt-10">
    <header class="mb-6">
        <a href="{{ route('welcome') }}"
           class="-my-2.5 inline-flex min-h-11 items-center gap-2 text-[15px] font-bold text-ink transition hover:opacity-80">
            <img src="{{ \App\Support\PublicAsset::url('/logo-mark.png') }}" alt="" class="size-6 shrink-0">
            SlipNote
        </a>
        <h1 class="op-title mt-3 text-[2.15rem] font-bold text-ink">For lecturers</h1>
        <p class="mt-2 text-[16px] leading-relaxed text-muted">
            One page per class, not a public library.<br class="hidden sm:inline">
            Anything of yours can be taken down.
        </p>
    </header>

    <ul class="space-y-2 text-[15px] text-ink">
        <li class="flex gap-2.5">
            <x-icon name="circle-check" stroke="1.75" class="mt-0.5 size-[18px] shrink-0 text-muted" />
            <span><strong class="font-semibold">Invisible to search engines</strong>, every board and every file</span>
        </li>
        <li class="flex gap-2.5">
            <x-icon name="circle-check" stroke="1.75" class="mt-0.5 size-[18px] shrink-0 text-muted" />
            <span><strong class="font-semibold">Reached only by the class’s link</strong>, with no directory to browse</span>
        </li>
        <li class="flex gap-2.5">
            <x-icon name="circle-check" stroke="1.75" class="mt-0.5 size-[18px] shrink-0 text-muted" />
            <span><strong class="font-semibold">No paywall</strong>, and no rewards for uploading</span>
        </li>
    </ul>

    <section class="op-card mt-7 px-5 py-5 sm:px-6">
        <h2 class="text-[17px] font-semibold text-ink">To have your material removed</h2>
        <ol class="mt-3 space-y-2 text-[15px] text-ink">
            <li class="flex gap-3"><span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-sky/60 text-[12px] font-semibold tabular-nums">1</span><span>Find the file on the board your students use.</span></li>
            <li class="flex gap-3"><span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-sky/60 text-[12px] font-semibold tabular-nums">2</span><span>Tap <strong class="font-semibold">⋯</strong> → <strong class="font-semibold">Report this file</strong> → <strong class="font-semibold">Copyright</strong>.</span></li>
            <li class="flex gap-3"><span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-sky/60 text-[12px] font-semibold tabular-nums">3</span><span>We review it within {{ config('noteshare.takedown_turnaround') }}. Removed for copyright, the same file can’t be uploaded to SlipNote again. Copies already on other boards need their own report, so tell us where they are.</span></li>
        </ol>
        @if (filled(config('noteshare.contact_email')))
            <p class="mt-4 text-[13px] text-muted">
                Want a reply, or have a lot to remove? Email
                <a href="mailto:{{ config('noteshare.contact_email') }}" class="font-semibold text-neon hover:underline">{{ config('noteshare.contact_email') }}</a>
                with the board’s link.
            </p>
        @endif
    </section>

    <section class="mt-8">
        <h2 class="text-[17px] font-semibold text-ink">Or run a board for your course</h2>
        <p class="mt-1.5 text-[15px] leading-relaxed text-muted">
            Your files in one place instead of a group chat. No account. You keep the owner link, choose whether students can add files or only you, and pin the files that matter to the top of their section. Delete any file, or the whole board, whenever you want.
        </p>
        <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2">
            <a href="{{ route('start') }}"
               class="op-press inline-flex min-h-11 items-center rounded-full bg-neon px-5 text-[15px] font-semibold text-white">
                Create a board
            </a>
            @if (filled(config('noteshare.demo_board')))
                <a href="{{ route('demo') }}" class="inline-flex min-h-11 items-center text-[15px] font-semibold text-teal underline-offset-4 hover:underline">
                    See an example class
                </a>
            @endif
        </div>
        <p class="mt-4 text-[14px] leading-relaxed text-muted">
            Running boards across a whole department or school?
            <a href="{{ route('schools') }}" class="font-semibold text-neon hover:underline">See SlipNote for schools</a>.
        </p>
    </section>

    <p class="mt-8 text-[15px] leading-relaxed text-muted">
        SlipNote is run by one person, not by a university.
        <a href="{{ route('about') }}" class="font-semibold text-neon hover:underline">Who runs it, and who pays</a>
    </p>
</div>
</x-layouts.app>
