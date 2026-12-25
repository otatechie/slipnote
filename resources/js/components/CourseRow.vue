<script setup>
import { Link, router } from '@inertiajs/vue3'

defineProps({
    course: Object,
    url: String,
    isOwner: Boolean,
})
defineEmits(['edit'])

function timeAgo(dateStr) {
    if (!dateStr) return null
    const d = new Date(dateStr)
    const secs = Math.floor((Date.now() - d) / 1000)
    if (secs < 60) return 'just now'
    const mins = Math.floor(secs / 60)
    if (mins < 60) return `${mins}m ago`
    const hrs = Math.floor(mins / 60)
    if (hrs < 24) return `${hrs}h ago`
    const days = Math.floor(hrs / 24)
    if (days < 30) return `${days}d ago`
    const months = Math.floor(days / 30)
    if (months < 12) return `${months}mo ago`
    return `${Math.floor(months / 12)}y ago`
}

function plural(n, word) {
    return n === 1 ? `${n} ${word}` : `${n} ${word}s`
}
</script>

<template>
    <Link :href="url" class="min-w-0 flex-1" @click.stop>
        <!-- On a phone the name runs on from the code, so a row is two lines, not three. -->
        <div class="flex items-start gap-3">
            <p class="line-clamp-2 min-w-0 flex-1 wrap-break-word text-[15px] leading-snug sm:line-clamp-none">
                <span class="font-bold tracking-tight text-ink sm:line-clamp-2">{{ course.code }}</span>
                <template v-if="course.title !== course.code">{{ ' ' }}<span
                    class="text-[14px] text-muted sm:mt-0.5 sm:line-clamp-2 sm:text-[13px]">{{ course.title }}</span></template>
            </p>
            <!-- In the card's corner, so the file counts below line up. A phone has it beside the count. -->
            <span v-if="course.new_count > 0"
                class="hidden shrink-0 rounded-full badge-new px-2 text-[11px] font-semibold leading-5 text-neon sm:block"
                :title="`${course.new_count} added since you last opened this course`">
                {{ course.new_count }} new
            </span>
        </div>
        <p class="mt-1 flex flex-wrap items-center gap-x-1.5 text-[12px] leading-[18px] tabular-nums text-muted">
            <span v-if="course.new_count > 0"
                class="rounded-full badge-new px-2 text-[11px] font-semibold leading-[18px] text-neon sm:hidden"
                :title="`${course.new_count} added since you last opened this course`">
                {{ course.new_count }} new
            </span>
            <span v-if="course.materials_count > 0">
                {{ plural(course.materials_count, 'file') }}<template v-if="course.materials_max_created_at"> · updated {{ timeAgo(course.materials_max_created_at) }}</template>
            </span>
            <span v-else-if="isOwner && !course.past"
                @click.stop.prevent="router.visit(url + '#add-file')"
                class="relative z-1 font-semibold text-neon">+ Add the first file</span>
            <span v-else>No files yet</span>
        </p>
    </Link>

    <button v-if="isOwner" type="button" @click.stop.prevent="$emit('edit')"
        :aria-label="`Edit ${course.code}`"
        class="relative z-1 -my-1 flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted transition hover:bg-sky/40 hover:text-neon focus:opacity-100 sm:pointer-fine:my-0 sm:pointer-fine:size-auto sm:pointer-fine:p-1.5 sm:pointer-fine:opacity-0 sm:pointer-fine:focus:opacity-100 sm:pointer-fine:group-hover:opacity-100">
        <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor"
            stroke-width="1.7">
            <path d="M13.5 3.5l3 3L7 16l-4 1 1-4 9.5-9.5z" stroke-linecap="round"
                stroke-linejoin="round" />
        </svg>
    </button>
    <svg v-else aria-hidden="true"
        class="size-4 shrink-0 text-muted/50 transition sm:hidden group-hover:translate-x-0.5 group-hover:text-neon"
        viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"
        stroke-linecap="round" stroke-linejoin="round">
        <path d="M8 6l4 4-4 4" />
    </svg>
</template>
