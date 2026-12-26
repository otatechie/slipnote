<script setup>
import FlashNotice from './FlashNotice.vue'
import SuggestDialog from './SuggestDialog.vue'
import { openSuggest } from './suggest'
import Icon from '@/components/Icon.vue'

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
        <!-- Mirrors the homepage footer (layouts/app.blade.php), less its GitHub link: one line on wide screens, centred
             stack on phones. Extra bottom room on phones when a floating button would cover it. -->
        <footer class="mt-auto border-t border-sky/60 py-6" :class="fabSpace ? 'pb-24 lg:pb-6' : ''">
            <div class="mx-auto flex max-w-5xl flex-col items-center gap-3 px-5 sm:px-6 lg:flex-row lg:justify-between lg:gap-8">
                <p class="order-2 text-[13px] text-muted lg:order-1">&copy; {{ year }} SlipNote</p>

                <!-- Links break in groups, never one at a time, so a narrow phone gets two even rows. -->
                <nav aria-label="Footer" class="order-1 flex flex-wrap items-center justify-center gap-x-4 sm:gap-x-5 lg:order-2">
                    <span class="flex items-center gap-x-4 sm:gap-x-5">
                        <a v-if="$page.component !== 'WorkspacesLanding'" href="/start" :class="footLink">Create a board</a>
                        <a href="/lecturers" :class="footLink">For lecturers</a>
                        <a href="/schools" :class="footLink">For schools</a>
                    </span>
                    <span class="flex items-center gap-x-4 sm:gap-x-5">
                        <button type="button" @click="openSuggest()" :class="[footLink, 'cursor-pointer']">Suggest a feature</button>
                        <a href="/about" :class="footLink">About</a>
                        <a href="/privacy" :class="footLink">Privacy</a>
                        <a href="/terms" :class="footLink">Terms</a>
                    </span>
                    <a v-if="$page.props.ambassadorFormUrl" :href="$page.props.ambassadorFormUrl" :class="footLink" target="_blank" rel="noopener noreferrer">
                        Become a campus ambassador
                        <Icon name="arrow-up-right" class="size-3" />
                        <span class="sr-only">(opens in a new tab)</span>
                    </a>
                </nav>

                <div data-theme-switch role="group" aria-label="Theme" class="order-3 inline-flex w-fit items-center rounded-full border border-sky bg-surface p-0.5">
                    <button type="button" data-theme-set="system" aria-pressed="false" title="System theme" :class="themeBtn">
                        <Icon name="monitor" class="size-3" />
                        <span class="sr-only">System</span>
                    </button>
                    <button type="button" data-theme-set="light" aria-pressed="false" title="Light theme" :class="themeBtn">
                        <Icon name="sun" class="size-3" />
                        <span class="sr-only">Light</span>
                    </button>
                    <button type="button" data-theme-set="dark" aria-pressed="false" title="Dark theme" :class="themeBtn">
                        <Icon name="moon" class="size-3" />
                        <span class="sr-only">Dark</span>
                    </button>
                </div>
            </div>
        </footer>
        <SuggestDialog />
    </div>
</template>
