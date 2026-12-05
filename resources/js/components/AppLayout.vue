<script setup>
import FlashNotice from './FlashNotice.vue'
import SuggestDialog from './SuggestDialog.vue'
import { openSuggest } from './suggest'

// A page with a sticky bar places FlashNotice itself, below the bar.
defineProps({ fabSpace: { type: Boolean, default: false }, ownNotice: { type: Boolean, default: false } })

// Same classes as the homepage footer in layouts/app.blade.php.
const year = new Date().getFullYear()
const footLink = 'inline-flex min-h-11 items-center gap-1 text-[13px] text-muted hover:text-ink sm:min-h-0 sm:py-1'
// 24px to look at, but the invisible ::before stretches each tap target to 44px tall on phones.
const themeBtn = 'relative inline-flex size-6 cursor-pointer items-center justify-center rounded-full text-muted transition before:absolute before:inset-x-0 before:-inset-y-2.5 hover:text-ink aria-pressed:bg-sky aria-pressed:text-ink sm:before:hidden'
</script>

<template>
    <div class="flex min-h-screen flex-col">
        <FlashNotice v-if="!ownNotice" />
        <p v-if="$page.props.exampleBoard" role="note"
           class="border-b border-sky/60 bg-sky/40 px-4 py-2 text-center text-[13px] leading-relaxed text-ink">
            This is an example board, to show how SlipNote works.
            <a href="/start" class="inline-flex min-h-11 items-center font-semibold text-teal hover:underline sm:min-h-0">Make one for your class</a>
            <span aria-hidden="true" class="mx-1.5 text-muted">·</span>
            <a href="/schools" class="inline-flex min-h-11 items-center font-semibold text-teal hover:underline sm:min-h-0">For schools</a>
        </p>
        <slot />
        <!-- Mirrors the homepage footer (layouts/app.blade.php): one line on wide screens, centred
             stack on phones. Extra bottom room on phones when a floating button would cover it. -->
        <footer class="mt-auto border-t border-sky/60 py-6" :class="fabSpace ? 'pb-24 lg:pb-6' : ''">
            <div class="mx-auto flex max-w-5xl flex-col items-center gap-3 px-5 sm:px-6 lg:flex-row lg:justify-between lg:gap-8">
                <p class="order-2 flex flex-wrap items-center justify-center gap-x-1.5 text-[13px] text-muted lg:order-1">
                    <span>&copy; {{ year }} SlipNote</span>
                    <span aria-hidden="true" class="text-muted/60">·</span>
                    <span class="inline-flex items-center gap-1.5">
                        Made with <svg aria-hidden="true" class="size-3.5 fill-none stroke-current text-teal" viewBox="0 0 20 20" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M10 17.25C10 17.25 2 12 2 6.5A4.5 4.5 0 0 1 10 3.914 4.5 4.5 0 0 1 18 6.5C18 12 10 17.25 10 17.25Z"/></svg> for classes
                    </span>
                </p>

                <!-- Links break in groups, never one at a time, so a narrow phone gets two even rows. -->
                <nav aria-label="Footer" class="order-1 flex flex-wrap items-center justify-center gap-x-4 sm:gap-x-5 lg:order-2">
                    <span class="flex items-center gap-x-4 sm:gap-x-5">
                        <a href="/lecturers" :class="footLink">For lecturers</a>
                        <a href="/schools" :class="footLink">For schools</a>
                        <button type="button" @click="openSuggest()" :class="[footLink, 'cursor-pointer']">Suggest a feature</button>
                    </span>
                    <span class="flex items-center gap-x-4 sm:gap-x-5">
                        <a href="/privacy" :class="footLink">Privacy</a>
                        <a href="/terms" :class="footLink">Terms</a>
                        <a href="https://github.com/otatechie/slipnote" :class="footLink" target="_blank" rel="noopener noreferrer">
                            GitHub
                            <svg aria-hidden="true" class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7M8 7h9v9"/></svg>
                            <span class="sr-only">(opens in a new tab)</span>
                        </a>
                    </span>
                    <a v-if="$page.props.ambassadorFormUrl" :href="$page.props.ambassadorFormUrl" :class="footLink" target="_blank" rel="noopener noreferrer">
                        Become a campus ambassador
                        <svg aria-hidden="true" class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7M8 7h9v9"/></svg>
                        <span class="sr-only">(opens in a new tab)</span>
                    </a>
                </nav>

                <div data-theme-switch role="group" aria-label="Theme" class="order-3 inline-flex w-fit items-center rounded-full border border-sky bg-surface p-0.5">
                    <button type="button" data-theme-set="system" aria-pressed="false" title="System theme" :class="themeBtn">
                        <svg aria-hidden="true" class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="14" rx="2"/><path d="M8 21h8M12 18v3"/></svg>
                        <span class="sr-only">System</span>
                    </button>
                    <button type="button" data-theme-set="light" aria-pressed="false" title="Light theme" :class="themeBtn">
                        <svg aria-hidden="true" class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 19 19M19 5l-1.5 1.5M6.5 17.5 5 19"/></svg>
                        <span class="sr-only">Light</span>
                    </button>
                    <button type="button" data-theme-set="dark" aria-pressed="false" title="Dark theme" :class="themeBtn">
                        <svg aria-hidden="true" class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A8 8 0 1 1 11.2 3 6 6 0 0 0 21 12.8z"/></svg>
                        <span class="sr-only">Dark</span>
                    </button>
                </div>
            </div>
        </footer>
        <SuggestDialog />
    </div>
</template>
