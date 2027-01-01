<x-layouts.app title="Privacy" :indexable="true" description="What SlipNote stores, how long it is kept, and how to remove your files. No accounts, no ads, and no third-party trackers.">
<div class="op mx-auto w-full max-w-2xl flex-1 px-4 pb-10 pt-8 sm:px-5 sm:pt-10">
    <header class="mb-7">
        <a href="{{ route('welcome') }}"
           class="-my-2.5 inline-flex min-h-11 items-center gap-2 text-[15px] font-bold text-ink transition hover:opacity-80">
            <img src="{{ \App\Support\PublicAsset::url('/logo-mark.png') }}" alt="" class="size-6 shrink-0">
            SlipNote
        </a>
        <h1 class="op-title mt-3 text-[2.15rem] font-bold text-ink">Privacy</h1>
        <p class="mt-1.5 text-[13px] text-muted">Last updated {{ \Illuminate\Support\Carbon::parse(config('noteshare.legal_updated', '2026-05-19'))->isoFormat('MMMM D, YYYY') }}</p>
    </header>

    <div class="space-y-6 text-[15px] leading-relaxed text-ink">
        <p>SlipNote is built to need as little of your data as possible. There are no accounts, no profile fields, and no third-party trackers.</p>

        <section>
            <h2 class="mb-2 text-[16px] font-semibold text-ink">Anything you upload is public</h2>
            <p class="text-[14px] text-ink">A board is protected by its link, not by a password. Anyone who has the link &mdash; or who is given it by someone else &mdash; can open the board, read every file on it, and download them. There is no sign-in on any of this. Boards are excluded from search engines, and the links are long enough not to be guessable, but that is the whole of the protection: treat a board link the way you would treat the files themselves. Don’t upload anything you would mind a stranger reading, and don’t upload other people’s personal information.</p>
        </section>

        <section>
            <h2 class="mb-2 text-[16px] font-semibold text-ink">What we store</h2>
            <ul class="ml-5 list-disc space-y-1.5 text-[14px] text-ink">
                <li>The <strong>files you upload</strong>, their original filenames, and each file’s size, kept on our server until someone deletes them.</li>
                <li>A <strong>display title</strong> for a file if you typed one instead of using the filename (optional, free text).</li>
                <li>The <strong>time each file was uploaded</strong>, shown publicly on the file’s row.</li>
                <li>The <strong>board name</strong> you typed and the link derived from it.</li>
                <li>The <strong>course names</strong> the owner created, and their codes if given.</li>
                <li>An <strong>uploader name</strong>, only on files uploaded while SlipNote still asked for one (it no longer does).</li>
                <li>Whether a file was <strong>uploaded by the board’s owner</strong> (not shown on the board), and whether the owner <strong>pinned</strong> it.</li>
                <li>A one-time <strong>manage token</strong> for each upload. It is what the “delete your own file” link contains, so it stays with the file until the file is deleted.</li>
                <li>A <strong>content fingerprint</strong> (SHA-256 hash) of each file, used to skip duplicate uploads and to stop files the operator removed from being re-uploaded. Fingerprints of operator-removed files are kept after the file itself is gone; a fingerprint can’t be turned back into the file.</li>
                <li>If you <strong>report a file</strong>: the report reason and your IP address, used only to review the report.</li>
                <li>If you <strong>suggest a feature</strong>: your message, the page you sent it from, and a reply address only if you choose to give one. No IP address is stored with it.</li>
                <li>If you <strong>ask about SlipNote for a school</strong>: the school’s name, how to reach you, and anything else you choose to tell us (your name and role, how many classes). It is kept with suggestions, and a copy is emailed to our support inbox. It is used only to reply, and no IP address is stored with it.</li>
                <li>Your <strong>IP address as a rate-limit counter</strong> when you create a board, upload a file, report a file, send a suggestion, or try the operator login. These counters live in a short-lived cache and exist to blunt automated abuse, not to identify you.</li>
                <li>When a board was <strong>last opened</strong>. One timestamp per board, overwritten each visit &mdash; it tells the operator which boards are still in use. It records no visitor details.</li>
                <li>The <strong>days a board was opened by someone other than its owner</strong>. One row per board per day, nothing about who, kept for 90 days. It tells the operator whether a class is using a board, as against its owner alone. Your browser’s session remembers that it has been counted today, so you are counted once a day.</li>
                <li>The board’s <strong>owner secret</strong>, and an <strong>upload passphrase</strong> if an older board has one — both stored only as one-way hashes, so we can’t read them back.</li>
                <li>A <strong>note from the operator</strong> to a board’s owner, if one has been left, and when the owner first opened the board after it was left. It is shown only in owner mode on that board, and the operator can remove it.</li>
                <li>An optional <strong>recovery email</strong> if the owner opts in. It is stored encrypted at rest and used only to send a fresh owner link when you ask for one, and to warn you before an empty board is removed.</li>
                <li><strong>Daily visit counts</strong>. When someone opens the site or a board from outside it, a counter goes up by one for that day, that board, the visitor’s country, and where the visit came from (for example “google”, “direct”, or the referring website’s address). Only the number is stored: no IP address, no browser details, no cookie, and nothing that tells one visitor from another. The country comes from our network provider’s routing, not from looking you up.</li>
                <li>Standard <strong>server logs</strong> (IP address, request path, timestamp), used for security and debugging, not analytics.</li>
                <li>A <strong>session cookie</strong> to remember owner-mode unlocks and passphrase entries within a single visit, and the <strong>session record</strong> it points at on our server. That record holds your IP address and your browser’s user-agent string (browser and operating system version), which is how the session is kept secure. It is deleted when the session expires.</li>
                <li>A small browser-side <strong>recent boards</strong> cookie if you open a board in owner mode, so this browser can show shortcuts back to boards you’ve recently managed.</li>
                <li>If you arrive through a campus ambassador’s link or one of our outreach links, its <strong>code</strong> is kept in that session record for the visit, not in a cookie of its own. It is read when a board is created or a school enquiry is sent, to note which link introduced it, and records nothing about you.</li>
                <li>A small browser-side <strong>last visited</strong> cookie recording when this browser last opened each course, so files added since can be marked as new. It holds course ids and timestamps only, and never leaves your browser except to load the page.</li>
                <li>A small browser-side <strong>your uploads</strong> cookie when you upload a file, so you can delete it later from the same browser. It holds a private key for each file you uploaded (up to 25), is encrypted, and expires after 30 days.</li>
                <li>A few browser-side <strong>preferences</strong> (theme, dismissed notices) stored locally on this device only.</li>
            </ul>
        </section>

        <section>
            <h2 class="mb-2 text-[16px] font-semibold text-ink">How long we keep it</h2>
            <p class="text-[14px] text-ink">Files are never deleted automatically. Files, boards, and course details are kept until someone removes them — an uploader deleting their own file, the owner deleting files or the whole board, or the operator removing content or a whole board. The operator can also archive a board: it is closed to everyone, including its owner, while its files and details are kept, and it can be restored. The operator can still view an archived board. The one exception is an empty board: a board with no files is removed if nobody opens it for 30 days, or 90 days if it has courses, and its courses go with it. If the board has a recovery email, its owner is emailed a week before, and opening the board keeps it. A board with any file in it stays until someone removes it. Report details, including the reporter’s IP address, are retained only for as long as needed to review the report and are not used for anything else. Daily visit counts are kept as totals and hold nothing personal. Suggestions are kept so the operator can read them, and you can ask the operator to delete yours. The two things that do expire on their own are session records and the IP rate-limit counters, both of which are short-lived and discarded automatically.</p>
        </section>

        <section>
            <h2 class="mb-2 text-[16px] font-semibold text-ink">Age</h2>
            <p class="text-[14px] text-ink">SlipNote is for students and teachers. Children under 13 may use it only through a board a teacher runs with uploads locked, so they read and download files but don’t upload anything or give us any details. The teacher who runs that board is responsible for using it in line with their school’s rules. SlipNote has no accounts or profiles, so we don’t knowingly collect personal information from children under 13 beyond the records every visit creates, listed above. If you believe a child has uploaded personal information, report the file or contact the operator and it will be removed.</p>
        </section>

        <section>
            <h2 class="mb-2 text-[16px] font-semibold text-ink">Your rights</h2>
            <p class="text-[14px] text-ink">Depending on where you live (for example under GDPR or CCPA), you may have the right to access, correct, or delete personal information about you, or to object to its processing. Because SlipNote holds so little — no accounts, no profiles — most of this is self-service: delete your own file from the browser you uploaded it from, or ask the board owner or site operator. For anything else, contact the operator of the specific site.</p>
        </section>

        <section>
            <h2 class="mb-2 text-[16px] font-semibold text-ink">What we don’t do</h2>
            <ul class="ml-5 list-disc space-y-1.5 text-[14px] text-ink">
                <li>No analytics product, no advertising, no profile building, and no tracking of you across boards or visits. The usage figures kept are a “last opened” timestamp per board, the days a board was opened by someone other than its owner, and the daily visit counts above, none of which records anything about who visited.</li>
                <li>No selling of data, and no sharing it for advertising. The only other companies that handle any of it are the services that run the site: hosting, network, email, and Telegram if the operator uses it (below).</li>
                <li>No account, password, or email is required to browse, create a board, or upload files.</li>
            </ul>
        </section>

        <section>
            <h2 class="mb-2 text-[16px] font-semibold text-ink">Email delivery</h2>
            <p class="text-[14px] text-ink">If the operator enables recovery, recovery emails are sent through the site’s configured mail provider. That provider may process message metadata needed to deliver the email. SlipNote itself does not use recovery emails for marketing or mailing lists.</p>
        </section>

        <section>
            <h2 class="mb-2 text-[16px] font-semibold text-ink">Telegram notifications (optional)</h2>
            <p class="text-[14px] text-ink">If the site operator has configured Telegram, a one-line notice (course, section, filename, link) is posted to the configured channel on every new upload, and each feature suggestion or school enquiry (the message, the page, and any contact details you gave) is posted there too. So is each file report: the file and the reason, never your IP address. When empty boards are removed, their names are posted too. This is set by the operator, not per board.</p>
        </section>

        <section>
            <h2 class="mb-2 text-[16px] font-semibold text-ink">Deleting your data</h2>
            <p class="text-[14px] text-ink">An uploader can remove their own file from the browser they uploaded it from, for 30 days. The board owner can delete any file on their board, and can add, change, or remove the board’s recovery email. The owner can also delete the whole board from Board settings: the board, its courses and every file on it are deleted from the site at once and we can’t restore them for you. Copies can remain in our backups for a while after any deletion; those exist only to recover the site after a failure. The site operator can delete a board too, for example one that breaks the Terms or whose owner asks for it to be removed, or archive it, which closes it but keeps everything on it.</p>
        </section>

        <section>
            <h2 class="mb-2 text-[16px] font-semibold text-ink">Contact</h2>
            <p class="text-[14px] text-ink">SlipNote is open source. The code is at <a href="https://github.com/otatechie/slipnote" class="font-semibold text-neon hover:underline">github.com/otatechie/slipnote</a>. 
                @if (filled(config('noteshare.contact_email')))
                    For privacy questions, or to ask for your data to be deleted, email
                    <a href="mailto:{{ config('noteshare.contact_email') }}" class="font-semibold text-neon hover:underline">{{ config('noteshare.contact_email') }}</a>.
                @else
                    For privacy questions, contact the operator of this site.
                @endif
            </p>
        </section>
    </div>
</div>
</x-layouts.app>
