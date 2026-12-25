<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Head, Link, useForm, usePage, router } from '@inertiajs/vue3'
import AppLayout from '@/components/AppLayout.vue'
import CourseRow from '@/components/CourseRow.vue'
import PopUp from '@/components/PopUp.vue'
import { tapped } from '@/components/lastInput'
import { openSuggest } from '@/components/suggest'
import { vModalFocus } from '@/components/modalFocus'
import { useFabVisibility } from '@/components/fabVisibility.js'

const props = defineProps({
    workspace: Object,
    courses: Array,
    totalCourses: Number,
    totalFiles: Number,
    isOwner: Boolean,
    removedAfterDays: Number,
    operatorNote: Object,
    uploadsOwnerOnly: Boolean,
    recoveryAvailable: Boolean,
    needsRecoveryEmail: Boolean,
    currentRecoveryEmail: String,
    storageUsed: Number,
    storageCap: Number,
    storagePct: Number,
    search: String,
    sort: String,
})

const page = usePage()
const flash = computed(() => page.props.flash)
const errors = computed(() => page.props.errors)

// Search + sort — debounced via router visit
const localSearch = ref(props.search)
const localSort = ref(props.sort)

let searchTimer = null
watch(localSearch, (val) => {
    clearTimeout(searchTimer)
    const path = window.location.pathname
    searchTimer = setTimeout(() => {
        router.visit(path, {
            data: { search: val, sort: localSort.value },
            preserveState: true,
            replace: true,
        })
    }, 250)
})
watch(localSort, (val) => {
    router.visit(window.location.pathname, {
        data: { search: localSearch.value, sort: val },
        preserveState: true,
        replace: true,
    })
})

// Workspace share URL (never the ?owner= one)
const workspaceUrl = computed(() => window.location.origin + '/' + props.workspace.slug)
const shareCopied = ref(false)
const shareText = computed(() =>
    `${props.workspace.name} — notes, slides and past papers for the class. No account needed:`)
function share() {
    const touch = window.matchMedia?.('(pointer: coarse)').matches
    if (touch && navigator.share) {
        navigator.share({ title: props.workspace.name, text: shareText.value, url: workspaceUrl.value })
            .catch(() => { })
        return
    }
    window.copyText(workspaceUrl.value).then(() => {
        shareCopied.value = true
        setTimeout(() => { shareCopied.value = false }, 2000)
    }).catch(() => { })
}

const FEEDBACK_KEY = 'slipnote_feedback_dismissed'
const feedbackDismissed = ref(false)
try { feedbackDismissed.value = window.localStorage.getItem(FEEDBACK_KEY) === '1' } catch { }
const showFeedback = computed(() => props.isOwner && props.totalFiles >= 5 && !feedbackDismissed.value)
const NOTE_KEY = 'slipnote_note_seen_' + props.workspace.slug
const noteSeen = ref('')
try { noteSeen.value = window.localStorage.getItem(NOTE_KEY) ?? '' } catch { }
const showNote = computed(() => !!props.operatorNote && noteSeen.value !== props.operatorNote.at)
function dismissNote() {
    noteSeen.value = props.operatorNote.at
    try { window.localStorage.setItem(NOTE_KEY, props.operatorNote.at) } catch { }
}
function replyToNote() {
    openSuggest(`Reply about "${props.workspace.name}": `)
}

// The line saying what a board is helps once. After that it only pushes the
// courses down, so a device that has opened this board before doesn't get it.
const VISITED_KEY = 'slipnote_visited_' + props.workspace.slug
const visitedBefore = ref(false)
try {
    visitedBefore.value = window.localStorage.getItem(VISITED_KEY) === '1'
    if (props.totalCourses > 0) window.localStorage.setItem(VISITED_KEY, '1')
} catch { }
const needsFirstFile = computed(() => props.isOwner && props.totalCourses > 0 && props.totalFiles === 0)
const showIntro = computed(() => !visitedBefore.value || props.totalCourses === 0 || needsFirstFile.value)

const RECOVERY_LATER_KEY = 'slipnote_recovery_later_' + props.workspace.slug
const RECOVERY_LATER_MS = 30 * 24 * 60 * 60 * 1000
const recoveryLater = ref(0)
try { recoveryLater.value = Number(window.localStorage.getItem(RECOVERY_LATER_KEY)) || 0 } catch { }
const recoveryAskSaved = ref(false)
const showRecoveryAsk = computed(() => recoveryAskSaved.value || (
    props.isOwner && props.recoveryAvailable && props.needsRecoveryEmail
    && props.totalFiles > 0 && Date.now() - recoveryLater.value > RECOVERY_LATER_MS))
function recoveryNotNow() {
    recoveryLater.value = Date.now()
    try { window.localStorage.setItem(RECOVERY_LATER_KEY, String(recoveryLater.value)) } catch { }
}
function saveRecoveryFromAsk() {
    recoveryForm.post('/' + props.workspace.slug + '/recovery-email', {
        preserveScroll: true,
        onSuccess: () => { recoveryForm.reset(); recoveryAskSaved.value = true },
    })
}

// Who can add files. Saved on tap: two choices, nothing to confirm.
const uploadAccessSaving = ref(false)
function setUploadAccess(ownerOnly) {
    if (uploadAccessSaving.value || ownerOnly === props.uploadsOwnerOnly) return
    uploadAccessSaving.value = true
    router.post('/' + props.workspace.slug + '/upload-access', { ownerOnly }, {
        preserveScroll: true,
        onFinish: () => { uploadAccessSaving.value = false },
    })
}

function tellUs() {
    openSuggest(`We use SlipNote for "${props.workspace.name}". `)
}
function dismissFeedback() {
    feedbackDismissed.value = true
    try { window.localStorage.setItem(FEEDBACK_KEY, '1') } catch { }
}

const qrDataUrl = ref('')
const qrOpen = ref(false)
const qrError = ref(false)
async function toggleQr() {
    if (qrOpen.value) { qrOpen.value = false; return }
    qrOpen.value = true
    if (qrDataUrl.value) return
    qrError.value = false
    try {
        const QR = (await import('qrcode')).default
        qrDataUrl.value = await QR.toDataURL(workspaceUrl.value, { width: 512, margin: 2 })
    } catch {
        qrError.value = true
    }
}
function downloadQr() {
    const a = document.createElement('a')
    a.href = qrDataUrl.value
    a.download = props.workspace.slug + '-qr.png'
    a.click()
}

const { shown: fabShown, onFocus: onFabFocus, onBlur: onFabBlur } = useFabVisibility()

// A cohort name like "… Level 300 Evening Cohort" differs from the next board
// only at the end, so the whole name shows: smaller type rather than cut off.
const longName = computed(() => props.workspace.name.length > 32)

const sheet = ref(false)
const editing = ref(null)
const nameField = ref(null)
watch(sheet, (v) => {
    if (v) {
        setTimeout(() => nameField.value?.focus(), 50)
    }
})

const courseForm = useForm({ code: '', title: '' })

const codeLooksOff = computed(() => {
    const c = courseForm.code.trim()
    return c !== '' && !/[a-zA-Z]/.test(c)
})

// With no code the name stands in as the code (as the server does), so that is what must be unique.
const codeDuplicate = computed(() => {
    const c = (courseForm.code.trim() || courseForm.title.trim()).toLowerCase()
    if (c === '') return false
    return props.courses.some(course =>
        course.code.trim().toLowerCase() === c
        && (!editing.value || course.id !== editing.value.id))
})

function openCreate() {
    editing.value = null
    courseForm.reset()
    courseForm.clearErrors()
    sheet.value = true
}

onMounted(() => {
    if (props.isOwner && props.totalCourses === 0) openCreate()
})

function openEdit(course) {
    editing.value = course
    // A course saved without a code carries its name as the code: show the code as blank.
    courseForm.code = course.code === course.title ? '' : course.code
    courseForm.title = course.title
    courseForm.clearErrors()
    sheet.value = true
}

function submitCourse() {
    if (editing.value) {
        courseForm.put('/' + props.workspace.slug + '/c/' + editing.value.slug, {
            onSuccess: () => { sheet.value = false },
        })
    } else {
        courseForm.post('/' + props.workspace.slug + '/courses', {
            onSuccess: () => { sheet.value = false },
        })
    }
}

// A course with files needs its name typed, as the board does; an empty one only a tap.
const confirmingCourseDelete = ref(false)
const courseDeleteForm = useForm({ confirmName: '' })
const courseDeleteNameMatches = computed(() => !editing.value
    || editing.value.materials_count === 0
    || courseDeleteForm.confirmName.trim().toLowerCase() === editing.value.code.trim().toLowerCase())
watch(confirmingCourseDelete, (open) => { if (!open) { courseDeleteForm.reset(); courseDeleteForm.clearErrors() } })
function deleteCourse() {
    if (!editing.value || !courseDeleteNameMatches.value) return
    courseDeleteForm.delete('/' + props.workspace.slug + '/c/' + editing.value.slug, {
        onSuccess: () => {
            confirmingCourseDelete.value = false
            sheet.value = false
            editing.value = null
        },
    })
}

const movingPast = ref(false)
function setPast(past) {
    if (!editing.value || movingPast.value) return
    movingPast.value = true
    router.post(courseUrl(editing.value.slug) + '/past', { past }, {
        onSuccess: () => { sheet.value = false },
        onFinish: () => { movingPast.value = false },
    })
}

const settingsOpen = ref(
    !!page.props.flash?.recoverySaved
    || !!page.props.flash?.nameSaved
    || !!page.props.errors?.recoveryEmail
    || !!page.props.errors?.boardName,
)
const settingsLift = ref(null)
function measureSettingsLift() {
    const vv = window.visualViewport
    if (!vv || !window.matchMedia('(max-width: 639.98px)').matches) { settingsLift.value = null; return }
    const keyboard = Math.max(0, window.innerHeight - vv.height - vv.offsetTop)
    settingsLift.value = { bottom: keyboard + 'px', maxHeight: Math.round(vv.height * 0.9) + 'px' }
}
watch(settingsOpen, (open) => {
    const vv = window.visualViewport
    if (!vv) return
    if (open) {
        measureSettingsLift()
        vv.addEventListener('resize', measureSettingsLift)
        vv.addEventListener('scroll', measureSettingsLift)
    } else {
        vv.removeEventListener('resize', measureSettingsLift)
        vv.removeEventListener('scroll', measureSettingsLift)
        settingsLift.value = null
    }
}, { immediate: true })
onBeforeUnmount(() => {
    window.visualViewport?.removeEventListener('resize', measureSettingsLift)
    window.visualViewport?.removeEventListener('scroll', measureSettingsLift)
})

const renameForm = useForm({ boardName: props.workspace.name })
watch(() => props.workspace.name, (name) => { renameForm.boardName = name; renameForm.defaults({ boardName: name }) })
function renameBoard() {
    renameForm.post('/' + props.workspace.slug + '/name', { preserveScroll: true })
}

const recoveryForm = useForm({ recoveryEmail: '' })
function saveRecoveryEmail() {
    recoveryForm.post('/' + props.workspace.slug + '/recovery-email', {
        preserveScroll: true,
        onSuccess: () => { recoveryForm.reset() },
    })
}

const unlockOpen = ref(!!(errors.value?.ownerInput))
const unlockForm = useForm({ ownerInput: '' })
const ownerField = ref(null)
watch(unlockOpen, (v) => {
    if (v) setTimeout(() => ownerField.value?.focus({ preventScroll: true }), 50)
})
// Once it's open: only then is its full height known.
function showUnlockPanel() {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    document.getElementById('unlockPanel')?.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'nearest' })
}

function onEscape() {
    if (confirmingCourseDelete.value) { confirmingCourseDelete.value = false; return }
    if (confirmingDelete.value) { confirmingDelete.value = false; return }
    if (confirmingReset.value) { confirmingReset.value = false; return }
    if (confirmingExit.value) { confirmingExit.value = false; return }
    if (qrOpen.value) { qrOpen.value = false; return }
    if (sheet.value) { sheet.value = false; return }
    if (unlockOpen.value) { unlockOpen.value = false; return }
    if (settingsOpen.value) { settingsOpen.value = false }
}
function unlockOwner() {
    unlockForm.post('/' + props.workspace.slug + '/unlock', {
        preserveScroll: true,
        onSuccess: () => { unlockForm.reset() },
    })
}

const confirmingExit = ref(false)

const confirmingReset = ref(false)
const resetting = ref(false)
function resetOwnerLink() {
    resetting.value = true
    router.post('/' + props.workspace.slug + '/owner-link/reset', {}, {
        onFinish: () => { resetting.value = false },
    })
}

const confirmingDelete = ref(false)
const deleteForm = useForm({ confirmName: '' })
const deleteNameMatches = computed(() =>
    deleteForm.confirmName.trim().toLowerCase() === props.workspace.name.trim().toLowerCase())
watch(confirmingDelete, (open) => { if (!open) { deleteForm.reset(); deleteForm.clearErrors() } })
function deleteBoard() {
    if (!deleteNameMatches.value) return
    deleteForm.delete('/' + props.workspace.slug)
}

function lockBoard() {
    confirmingExit.value = false
    router.post('/' + props.workspace.slug + '/lock', {}, { preserveScroll: true })
}

// Storage display
const mbUsed = computed(() => {
    const v = props.storageUsed
    return (v / 1048576).toFixed(v >= 10485760 ? 0 : 1)
})
const mbCap = computed(() => Math.round(props.storageCap / 1048576))
const storageTone = computed(() => {
    if (props.storagePct >= 75) return 'text-neon'
    return 'text-muted'
})

function courseUrl(slug) {
    return '/' + props.workspace.slug + '/c/' + slug
}

function recoveryUrl() {
    return '/' + props.workspace.slug + '/recover'
}

const current = computed(() => props.courses.filter(c => !c.past))
const past = computed(() => props.courses.filter(c => c.past))

// Folded until asked for, but a search must never hide its own matches.
const pastOpen = ref(false)
const pastShown = computed(() => pastOpen.value || !!props.search)
// Unfolds for a tap on its heading. A search opens and shuts it too, and that stays instant.
const pastUnfolds = ref(false)
watch(() => props.search, () => { pastUnfolds.value = false }, { flush: 'sync' })
function togglePast(e) {
    pastUnfolds.value = e.detail > 0
    pastOpen.value = !pastShown.value
}
const pastNew = computed(() => past.value.reduce((n, c) => n + c.new_count, 0))

const canReorder = computed(() => props.isOwner && !localSearch.value && localSort.value === 'manual' && current.value.length > 1)
const reordering = ref(false)
const draggable = computed(() => canReorder.value && reordering.value)
const dragList = ref([...current.value])
watch(current, (v) => { dragList.value = [...v] })

let dragSrcId = null
let orderBeforeDrag = ''

function onDragStart(e, id) {
    dragSrcId = id
    orderBeforeDrag = dragList.value.map(c => c.id).join()
    e.dataTransfer.effectAllowed = 'move'
}

function onDragOver(e, id) {
    if (dragSrcId === id) return
    e.preventDefault()
    e.dataTransfer.dropEffect = 'move'
    const srcIdx = dragList.value.findIndex(c => c.id === dragSrcId)
    const dstIdx = dragList.value.findIndex(c => c.id === id)
    if (srcIdx === -1 || dstIdx === -1) return
    const reordered = [...dragList.value]
    reordered.splice(dstIdx, 0, reordered.splice(srcIdx, 1)[0])
    dragList.value = reordered
}

// On dragend, not drop: a drag let go between rows moved the list but
// never fired drop, so the new order showed and wasn't saved.
function onDragEnd() {
    dragSrcId = null
    if (dragList.value.map(c => c.id).join() !== orderBeforeDrag) persistOrder()
}

function moveCourse(index, dir) {
    const target = index + dir
    if (target < 0 || target >= dragList.value.length) return
    const reordered = [...dragList.value]
    const [moved] = reordered.splice(index, 1)
    reordered.splice(target, 0, moved)
    dragList.value = reordered
    persistOrder()
}

// Until every save is back, the list keeps the order being saved: tapping
// Done mid-save would otherwise show the last saved order, then jump.
const savingOrder = ref(0)
const listed = computed(() => (draggable.value || savingOrder.value > 0) && current.value.length > 1 ? dragList.value : current.value)

function persistOrder() {
    router.post('/' + props.workspace.slug + '/courses/reorder', {
        ids: dragList.value.map(c => c.id),
    }, {
        preserveScroll: true,
        onStart: () => { savingOrder.value++ },
        onFinish: () => { savingOrder.value-- },
        // Back to the saved order; the app-wide handler says what went wrong.
        onError: () => { dragList.value = [...current.value] },
        onHttpException: () => { dragList.value = [...current.value] },
        onNetworkError: () => { dragList.value = [...current.value] },
    })
}
</script>

<template>

    <Head :title="workspace.name + ' · Courses'" />
    <AppLayout :fab-space="isOwner && totalCourses > 0">
        <div class="op mx-auto w-full max-w-3xl flex-1 px-5 pb-10" @keydown.escape.window="onEscape">

            <div class="flex min-h-11 items-center justify-between gap-3 pt-4 sm:pt-6">
                <a v-if="isOwner" href="/start"
                    class="op-kicker group inline-flex h-11 items-center gap-1.5 text-[11px] font-semibold uppercase text-muted transition hover:text-neon">
                    <svg aria-hidden="true"
                        class="size-3.5 shrink-0 transition-transform duration-200 group-hover:-translate-x-0.5"
                        viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M19 12H5" />
                        <path d="M12 19l-7-7 7-7" />
                    </svg>
                    All boards
                </a>
                <a v-else href="/"
                    class="inline-flex h-11 items-center gap-1.5 text-[15px] font-bold text-muted transition hover:text-ink">
                    <img src="/logo-mark.png" alt="" class="size-5">
                    SlipNote
                </a>
                <button v-if="isOwner" type="button" @click="settingsOpen = true"
                    aria-haspopup="dialog" aria-label="Owner: board settings"
                    class="op-pill op-press inline-flex h-11 cursor-pointer items-center gap-1.5 rounded-full px-3 text-[12px] font-semibold text-ink transition sm:h-9">
                    Owner
                    <svg aria-hidden="true" class="size-3.5 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>
                </button>
            </div>

            <header class="mb-2.5 flex items-center justify-between gap-4 pt-1 sm:sticky sm:top-0 sm:z-10 sm:bg-base sm:py-3">
                <h1 class="op-title min-w-0 text-balance wrap-break-word font-bold text-ink"
                    :class="longName ? 'text-[1.35rem] sm:text-[1.6rem]' : 'text-[1.6rem] sm:text-[1.85rem]'">{{ workspace.name }}</h1>
                <button v-if="isOwner && totalCourses > 0" type="button" @click="openCreate"
                    class="op-press hidden h-9 shrink-0 cursor-pointer items-center gap-1 rounded-full bg-neon px-4 text-[13px] font-semibold text-white sm:inline-flex">
                    <span class="text-base leading-none">+</span> New course
                </button>
            </header>

            <aside v-if="showNote" aria-label="A note from the SlipNote team"
                class="op-card op-card-quiet mb-4 flex items-start gap-3 px-4 py-3.5">
                <div class="min-w-0 flex-1">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">From the SlipNote team</p>
                    <p class="mt-1 whitespace-pre-line text-[14px] text-ink">{{ operatorNote.text }}</p>
                    <button type="button" @click="replyToNote"
                        class="op-press mt-2.5 inline-flex h-11 cursor-pointer items-center rounded-full bg-neon px-4 text-[13px] font-semibold text-white sm:h-8">
                        Reply
                    </button>
                </div>
                <button type="button" @click="dismissNote" aria-label="Dismiss note"
                    class="-mr-1.5 -mt-1 flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted transition hover:bg-sky/40 hover:text-ink sm:size-8">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l10 10M15 5L5 15"/></svg>
                </button>
            </aside>

            <aside v-if="showRecoveryAsk" aria-labelledby="recoveryAskTitle"
                class="op-card op-card-quiet mb-4 px-4 py-3.5">
                <p v-if="recoveryAskSaved" role="status"
                    class="teal-accent flex items-center gap-1.5 text-[14px] font-semibold text-teal">
                    <svg aria-hidden="true" class="size-4 shrink-0" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10.5l4 4 8-9"/></svg>
                    Saved. Lose your owner link and we'll email you a new one.
                </p>
                <template v-else>
                    <div class="flex items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <h2 id="recoveryAskTitle" class="text-[14px] font-semibold text-ink">Don't lose this board</h2>
                            <p class="mt-1 text-[13px] text-muted">
                                It has {{ totalFiles }} {{ totalFiles === 1 ? 'file' : 'files' }} now. Add an email and we'll send you a new owner link if you lose this one. It's used for nothing else.
                            </p>
                        </div>
                        <button type="button" @click="recoveryNotNow" aria-label="Not now" title="Not now"
                            class="-mr-1.5 -mt-1 flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted transition hover:bg-sky/40 hover:text-ink sm:size-8">
                            <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l10 10M15 5L5 15"/></svg>
                        </button>
                    </div>
                    <form @submit.prevent="saveRecoveryFromAsk" class="mt-3 flex gap-2">
                        <input type="email" required v-model="recoveryForm.recoveryEmail" aria-label="Recovery email"
                            autocomplete="email" placeholder="you@example.com"
                            :aria-invalid="errors.recoveryEmail ? 'true' : undefined"
                            :aria-describedby="errors.recoveryEmail ? 'recoveryAskError' : undefined"
                            class="min-h-11 w-full min-w-0 flex-1 rounded-xl border border-sky bg-base px-3.5 text-[15px] text-ink shadow-inner placeholder:text-muted sm:min-h-9">
                        <button type="submit" :disabled="recoveryForm.processing"
                            class="op-press min-h-11 shrink-0 cursor-pointer rounded-full bg-neon px-5 text-[13px] font-semibold text-white disabled:opacity-60 sm:min-h-9">
                            Save
                        </button>
                    </form>
                    <span v-if="errors.recoveryEmail" id="recoveryAskError" role="alert" class="mt-2 block text-[12px] text-danger">{{ errors.recoveryEmail[0] }}</span>
                </template>
            </aside>

            <p v-if="showIntro" class="mb-5 text-[13px] text-muted">
                <template v-if="needsFirstFile">Open a course to add the first file. Without one, this board is removed after {{ removedAfterDays }} days if nobody opens it.</template>
                <template v-else-if="totalCourses > 0 && uploadsOwnerOnly && !isOwner">Notes, slides and past papers for this class. Open a course to read or download them.</template>
                <template v-else-if="totalCourses > 0">Notes, slides and past papers from your classmates. Open a course to read or add files.</template>
                <template v-else>Your board's courses live here — add one to get started.</template>
            </p>

            <div v-if="totalCourses > 0" class="mb-7 flex items-center gap-2" :class="{ 'mt-4 sm:mt-0': !showIntro }">
                <button type="button" @click="share"
                    class="op-pill op-press inline-flex h-11 cursor-pointer items-center justify-center gap-1.5 whitespace-nowrap rounded-full border border-sky/50 bg-surface px-4 text-[13px] font-semibold text-ink transition sm:h-9 sm:flex-none">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                        stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M10 3v10" />
                        <path d="M6.5 6.5 10 3l3.5 3.5" />
                        <path d="M5 10v5.5A1.5 1.5 0 0 0 6.5 17h7a1.5 1.5 0 0 0 1.5-1.5V10" />
                    </svg>
                    <span v-if="!shareCopied">Share board</span>
                    <span v-else>Link copied ✓</span>
                </button>
                <button type="button" @click="toggleQr"
                    :aria-expanded="qrOpen" aria-haspopup="dialog"
                    class="op-pill op-press inline-flex h-11 shrink-0 cursor-pointer items-center justify-center gap-1.5 whitespace-nowrap rounded-full border border-sky/50 bg-surface px-4 text-[13px] font-semibold text-ink transition sm:h-9">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="currentColor">
                        <path d="M3 3h5v5H3V3zm1.5 1.5v2h2v-2h-2zM12 3h5v5h-5V3zm1.5 1.5v2h2v-2h-2zM3 12h5v5H3v-5zm1.5 1.5v2h2v-2h-2zM12 12h2v2h-2v-2zm3 0h2v2h-2v-2zm-3 3h2v2h-2v-2zm3 0h2v2h-2v-2z" />
                    </svg>
                    QR code
                </button>
            </div>
            <div v-else class="mb-7"></div>

            <div v-if="flash.created" class="op-toast mb-5 text-sm font-medium text-ink">
                <p>{{ flash.created }}</p>
            </div>

            <template v-if="totalCourses === 0">
                <div class="op-card mt-8 px-6 py-16 text-center sm:mt-12">
                    <p class="text-[16px] font-semibold tracking-tight text-ink">No courses yet</p>
                    <template v-if="isOwner">
                        <p class="mx-auto mt-1.5 max-w-sm text-[14px] leading-relaxed text-muted">
                            Each course is one subject — like <span class="font-semibold text-ink">PHYS 101</span> or
                            <span class="font-semibold text-ink">CS 250</span>. Its notes, slides and past papers
                            all live in one place.
                        </p>
                        <button type="button" @click="openCreate"
                            class="op-press mt-5 inline-flex min-h-11 cursor-pointer items-center gap-1 rounded-full bg-neon px-5 text-[14px] font-semibold text-white">
                            <span class="text-lg leading-none">+</span> New course
                        </button>
                        <p v-if="removedAfterDays" class="mx-auto mt-5 max-w-sm text-[13px] leading-relaxed text-muted">
                            Add a file to keep this board. Without one, it’s removed after {{ removedAfterDays }} days if nobody opens it.
                        </p>
                    </template>
                    <template v-else>
                        <p class="mx-auto mt-1.5 max-w-sm text-[14px] leading-relaxed text-muted">
                            Courses are added by whoever set this board up. If that's you,
                            open it with your <span class="font-semibold text-ink">owner link</span>
                            (the one shown when you created it). Otherwise, check back soon.
                        </p>
                    </template>
                </div>
            </template>

            <template v-else>
                <div v-if="storagePct >= 90" role="status"
                    class="mb-6 rounded-2xl border border-danger/30 bg-danger/10 px-4 py-3 text-[13px] text-ink">
                    <p class="font-semibold">This board is almost full</p>
                    <p class="mt-0.5 text-muted">
                        {{ mbUsed }} of {{ mbCap }} MB used.
                        <template v-if="isOwner">Delete old files inside a course to make room for new ones.</template>
                        <template v-else>New uploads may not fit. The board's owner can free up space.</template>
                    </p>
                </div>

                <div class="mb-2 flex min-h-11 items-center justify-between gap-3 sm:min-h-8">
                    <!-- A search looks through past courses too, so then it counts every match. -->
                    <h2 aria-live="polite" class="text-[14px] font-semibold text-ink">
                        <template v-if="search && courses.length > 0">{{ courses.length === 1 ? '1 course' : `${courses.length} courses` }} found</template>
                        <template v-else>Courses<span v-if="!search" class="font-normal tabular-nums text-muted"> · {{ current.length }}</span></template>
                    </h2>
                    <button v-if="canReorder" type="button" @click="reordering = !reordering"
                        :aria-pressed="reordering"
                        class="inline-flex min-h-11 cursor-pointer items-center rounded-full px-3 text-[12px] font-semibold transition sm:min-h-8"
                        :class="reordering ? 'bg-neon text-white' : 'text-muted hover:bg-sky/40 hover:text-ink'">
                        {{ reordering ? 'Done' : 'Reorder' }}
                    </button>
                </div>
                <div v-if="totalCourses > 6" class="mb-4 flex gap-2">
                    <input type="search" v-model="localSearch" placeholder="Search courses…"
                        aria-label="Search courses"
                        class="op-pill box-border h-11 min-w-0 flex-1 appearance-none rounded-xl border border-sky bg-surface px-3.5 text-[14px] font-medium leading-none text-ink shadow-sm placeholder:font-normal placeholder:text-muted">
                    <!-- On a phone, an icon the size of a button with the real select under it, so search keeps the row. -->
                    <div class="relative shrink-0">
                        <select v-model="localSort" aria-label="Sort courses"
                            class="op-pill box-border h-11 w-11 cursor-pointer appearance-none rounded-xl border border-sky bg-surface px-0 text-[14px] font-medium leading-none text-transparent shadow-sm sm:w-auto sm:pl-3.5 sm:pr-10 sm:text-ink">
                            <option value="manual" class="text-ink">Board order</option>
                            <option value="active" class="text-ink">Most recently active</option>
                            <option value="az" class="text-ink">A–Z</option>
                        </select>
                        <svg aria-hidden="true" class="pointer-events-none absolute left-1/2 top-1/2 size-5 -translate-x-1/2 -translate-y-1/2 sm:hidden"
                            :class="localSort === 'manual' ? 'text-muted' : 'text-neon'"
                            viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path d="M6.5 4v12M3.5 13l3 3 3-3M13.5 16V4M10.5 7l3-3 3 3" />
                        </svg>
                        <svg aria-hidden="true" class="pointer-events-none absolute right-3.5 top-1/2 hidden size-4 -translate-y-1/2 text-muted sm:block"
                            viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M6 8l4 4 4-4" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </div>
                </div>

                <p v-if="courses.length === 0" class="op-card px-6 py-8 text-center text-[14px] text-muted">
                    No courses match "<span class="font-semibold text-ink">{{ localSearch }}</span>".
                </p>

                <p v-else-if="current.length === 0 && !search" class="op-card px-6 py-8 text-center text-[14px] text-muted">
                    No current courses. Earlier ones are in past courses below.
                </p>

                <div v-else-if="current.length > 0" class="op-card op-courses" :class="{ 'op-courses-wide': !draggable }">
                    <div v-for="(course, idx) in listed"
                        :key="course.id" :draggable="draggable"
                        @dragstart="draggable && onDragStart($event, course.id)"
                        @dragover="draggable && onDragOver($event, course.id)"
                        @drop="draggable && $event.preventDefault()"
                        @dragend="draggable && onDragEnd()"
                        class="op-row group flex items-center gap-3">

                        <div v-if="draggable" class="-my-1 flex shrink-0 flex-col items-center">
                            <button type="button" @click.stop.prevent="moveCourse(idx, -1)" :disabled="idx === 0"
                                :aria-label="`Move ${course.code} up`"
                                class="flex h-11 w-9 items-center justify-center rounded-full text-muted transition enabled:cursor-pointer enabled:hover:bg-sky/40 enabled:hover:text-neon disabled:opacity-30 sm:size-6">
                                <svg class="size-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor"
                                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M4 10l4-4 4 4" />
                                </svg>
                            </button>
                            <svg aria-hidden="true" title="Drag to reorder"
                                class="my-0.5 hidden size-3.5 cursor-grab text-muted/40 active:cursor-grabbing sm:block"
                                viewBox="0 0 16 16" fill="currentColor">
                                <rect x="4" y="3" width="2" height="2" rx="1" />
                                <rect x="10" y="3" width="2" height="2" rx="1" />
                                <rect x="4" y="7" width="2" height="2" rx="1" />
                                <rect x="10" y="7" width="2" height="2" rx="1" />
                            </svg>
                            <button type="button" @click.stop.prevent="moveCourse(idx, 1)"
                                :disabled="idx === dragList.length - 1" :aria-label="`Move ${course.code} down`"
                                class="flex h-11 w-9 items-center justify-center rounded-full text-muted transition enabled:cursor-pointer enabled:hover:bg-sky/40 enabled:hover:text-neon disabled:opacity-30 sm:size-6">
                                <svg class="size-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor"
                                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M4 6l4 4 4-4" />
                                </svg>
                            </button>
                        </div>

                        <CourseRow :course="course" :url="courseUrl(course.slug)" :is-owner="isOwner" @edit="openEdit(course)" />
                    </div>
                </div>

                <p v-if="draggable" class="mt-3 text-[13px] text-muted">
                    Use the arrows (or drag) to reorder — saved automatically.
                </p>

                <section v-if="past.length > 0" class="mt-5">
                    <h2>
                        <button type="button" @click="togglePast" :disabled="!!search"
                            :aria-expanded="pastShown" aria-controls="pastCourses"
                            class="-ml-1 inline-flex min-h-11 items-center gap-1.5 rounded-full px-1 text-[14px] font-semibold text-ink enabled:cursor-pointer">
                            <svg aria-hidden="true" class="size-4 text-muted transition-transform duration-200 motion-reduce:transition-none"
                                :class="{ 'rotate-90': pastShown }" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M8 6l4 4-4 4" />
                            </svg>
                            <span>Past courses <span class="font-normal tabular-nums text-muted">· {{ past.length }}</span></span>
                            <span v-if="pastNew > 0 && !pastShown"
                                class="ml-1 rounded-full badge-new px-2 text-[11px] font-semibold leading-5 text-neon">{{ pastNew }} new</span>
                        </button>
                    </h2>
                    <Transition name="unfold" :css="pastUnfolds">
                        <div v-show="pastShown" id="pastCourses" class="unfold">
                            <div class="min-h-0">
                                <div class="op-card op-courses op-courses-wide mt-1">
                                    <div v-for="course in past" :key="course.id" class="op-row group flex items-center gap-3">
                                        <CourseRow :course="course" :url="courseUrl(course.slug)" :is-owner="isOwner" @edit="openEdit(course)" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </Transition>
                </section>

                <aside v-if="showFeedback" aria-label="Feedback"
                    class="op-card op-card-quiet mt-6 flex items-start gap-3 px-4 py-3.5">
                    <div class="min-w-0 flex-1">
                        <p class="text-[14px] font-semibold tracking-tight text-ink">Using SlipNote a lot? Tell us how 👋</p>
                        <p class="mt-0.5 text-[13px] text-muted">One line helps: what your class uses it for, and what's missing.</p>
                        <button type="button" @click="tellUs"
                            class="op-pill op-press mt-2.5 inline-flex h-11 cursor-pointer items-center rounded-full px-4 text-[13px] font-semibold text-ink transition sm:h-9">
                            Tell us
                        </button>
                    </div>
                    <button type="button" @click="dismissFeedback" aria-label="Dismiss feedback prompt"
                        class="-mr-1.5 -mt-1 flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted transition hover:bg-sky/40 hover:text-ink sm:size-8">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l10 10M15 5L5 15"/></svg>
                    </button>
                </aside>
            </template>

            <button v-if="isOwner && totalCourses > 0 && !sheet" type="button" @click="openCreate"
                @focus="onFabFocus" @blur="onFabBlur"
                :class="fabShown ? '' : 'invisible translate-y-24 opacity-0'"
                class="fixed bottom-5 right-5 z-20 inline-flex h-12 cursor-pointer items-center gap-1.5 rounded-full bg-neon pl-4 pr-5 text-[15px] font-semibold text-white shadow-lg transition-all duration-200 hover:brightness-125 motion-reduce:transition-none sm:hidden">
                <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M10 4v12M4 10h12" /></svg>
                New course
            </button>

            <template v-if="isOwner">
                <PopUp>
                <div v-if="sheet" v-modal-focus class="fixed inset-0 z-40" role="dialog" aria-modal="true"
                    :aria-label="editing ? 'Edit course' : 'New course'">
                    <div class="pop-scrim absolute inset-0 bg-black/30 backdrop-blur-sm" @click="sheet = false"></div>
                    <div class="pop-panel pop-side absolute right-0 top-0 flex h-full w-full max-w-md flex-col overflow-y-auto overscroll-contain bg-surface px-5 py-6 shadow-xl sm:px-6">
                        <div class="mb-1.5 flex items-start justify-between">
                            <h2 class="text-xs font-bold uppercase tracking-[0.06em] text-muted">{{ editing ? 'Edit course' : 'New course' }}</h2>
                            <button type="button" @click="sheet = false" aria-label="Close"
                                class="op-press -mr-1.5 -mt-1.5 flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted transition hover:bg-danger/10 hover:text-danger sm:size-9">
                                <svg aria-hidden="true" class="size-5" viewBox="0 0 20 20" fill="none"
                                    stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                                    <path d="M5 5l10 10M15 5L5 15" />
                                </svg>
                            </button>
                        </div>
                        <p v-if="!editing" class="mb-5 text-[13px] leading-relaxed text-muted">
                            Add a course or subject. You’ll go straight to it to upload files.
                        </p>
                        <div v-else class="mb-5"></div>
                        <form @submit.prevent="submitCourse" class="flex flex-col gap-3.5">
                            <div>
                                <label for="ctitle" class="mb-1 block text-[13px] font-semibold text-ink">
                                    Name <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <input id="ctitle" type="text" v-model="courseForm.title" ref="nameField"
                                    placeholder="e.g. Biology or Introductory Physics" required
                                    :aria-invalid="!!courseForm.errors.title"
                                    class="w-full rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[15px] text-ink shadow-inner placeholder:text-muted">
                                <span v-if="courseForm.errors.title" role="alert"
                                    class="mt-1.5 block text-[13px] text-danger">{{ courseForm.errors.title }}</span>
                                <span v-else-if="codeDuplicate && !courseForm.code.trim()" class="mt-1.5 block text-[13px] text-amber-600">This
                                    board already has a course called that.</span>
                            </div>
                            <div>
                                <label for="code" class="mb-1 block text-[13px] font-semibold text-ink">
                                    Code <span class="font-normal text-muted">(optional)</span>
                                </label>
                                <p class="mb-1.5 text-[12px] text-muted">If your class uses one.</p>
                                <input id="code" type="text" v-model="courseForm.code" placeholder="e.g. PHYS 101"
                                    :aria-invalid="!!courseForm.errors.code"
                                    class="w-full rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[15px] text-ink shadow-inner placeholder:text-muted">
                                <span v-if="courseForm.errors.code" role="alert"
                                    class="mt-1.5 block text-[13px] text-danger">{{ courseForm.errors.code }}</span>
                                <span v-else-if="codeDuplicate && courseForm.code.trim()" class="mt-1.5 block text-[13px] text-amber-600">This
                                    board already has a course called that.</span>
                                <span v-else-if="codeLooksOff" class="mt-1.5 block text-[13px] text-amber-600">A course
                                    code usually includes letters, like “PHYS 101”.</span>
                            </div>
                            <button type="submit" :disabled="courseForm.processing"
                                class="op-press mt-1 min-h-11 cursor-pointer rounded-full bg-neon py-3 text-[15px] font-semibold text-white disabled:opacity-60">
                                {{ editing ? 'Save changes' : 'Create course' }}
                            </button>
                        </form>
                        <section v-if="editing" class="mt-7 border-t border-sky pt-6">
                            <h3 class="text-[14px] font-semibold text-ink">{{ editing.past ? 'This is a past course' : 'Finished with this course?' }}</h3>
                            <p class="mt-1 text-[12px] text-muted">
                                <template v-if="editing.past">Move it back to list it with your current courses, for everyone.</template>
                                <template v-else>It goes into a folded list at the bottom of the board, for everyone. Its files and links keep working, and you can move it back.</template>
                            </p>
                            <button type="button" @click="setPast(!editing.past)" :disabled="movingPast"
                                class="op-pill op-press mt-3 inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[13px] font-semibold text-ink transition disabled:opacity-60 sm:min-h-9">
                                {{ editing.past ? 'Move back to current courses' : 'Move to past courses' }}
                            </button>
                        </section>
                        <section v-if="editing" class="mt-7 border-t border-sky pt-6">
                            <h3 class="text-[14px] font-semibold text-ink">Delete course</h3>
                            <p class="mt-1 text-[12px] text-muted">
                                <template v-if="editing.materials_count > 0">Removes it and {{ editing.materials_count === 1 ? 'its file' : `its ${editing.materials_count} files` }}, for everyone. This can’t be undone.</template>
                                <template v-else>Removes it for everyone. It has no files.</template>
                            </p>
                            <button type="button" @click="confirmingCourseDelete = true"
                                class="op-press mt-3 inline-flex min-h-11 cursor-pointer items-center rounded-full border border-danger/40 px-4 text-[13px] font-semibold text-danger transition hover:bg-danger/10 sm:min-h-9">
                                Delete course
                            </button>
                        </section>
                    </div>
                </div>
                </PopUp>

                <PopUp>
                <div v-if="settingsOpen" v-modal-focus class="fixed inset-0 z-40" role="dialog" aria-modal="true" aria-label="Board settings">
                    <div class="pop-scrim absolute inset-0 bg-black/30 backdrop-blur-sm" @click="settingsOpen = false"></div>
                    <div :style="settingsLift"
                        class="pop-panel pop-side-wide absolute inset-x-0 bottom-0 flex max-h-[90vh] flex-col overflow-y-auto overscroll-contain rounded-t-2xl bg-surface px-5 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-3 shadow-xl
                               sm:inset-x-auto sm:right-0 sm:top-0 sm:h-full sm:max-h-none sm:w-full sm:max-w-md sm:rounded-none sm:px-6 sm:py-6">
                        <div aria-hidden="true" class="mx-auto mb-2 h-1 w-10 shrink-0 rounded-full bg-muted/30 sm:hidden"></div>
                        <div class="-mt-1.5 mb-3.5 flex items-center justify-between">
                            <h2 class="text-xs font-bold uppercase tracking-[0.06em] text-muted">Board settings</h2>
                            <button type="button" @click="settingsOpen = false" aria-label="Close"
                                class="op-press -mr-1.5 flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted transition hover:bg-danger/10 hover:text-danger sm:size-9">
                                <svg aria-hidden="true" class="size-5" viewBox="0 0 20 20" fill="none"
                                    stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                                    <path d="M5 5l10 10M15 5L5 15" />
                                </svg>
                            </button>
                        </div>

                        <section>
                            <form @submit.prevent="renameBoard">
                                <label for="boardName" class="text-[14px] font-semibold text-ink">Board name</label>
                                <p class="mt-0.5 text-[12px] text-muted">The link stays the same, so links you've shared keep working.</p>
                                <div class="mt-2 flex gap-2">
                                    <input id="boardName" type="text" v-model="renameForm.boardName" maxlength="60" required
                                        :aria-invalid="!!errors.boardName" :aria-describedby="errors.boardName ? 'boardNameError' : undefined"
                                        class="min-w-0 flex-1 rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[15px] text-ink shadow-inner">
                                    <button type="submit" :disabled="renameForm.processing || !renameForm.isDirty || renameForm.boardName.trim().length < 2"
                                        class="op-press inline-flex min-h-11 shrink-0 cursor-pointer items-center rounded-full bg-neon px-4 text-[13px] font-semibold text-white disabled:cursor-not-allowed disabled:bg-sky disabled:text-muted">
                                        Save
                                    </button>
                                </div>
                                <span v-if="errors.boardName" id="boardNameError" role="alert" class="mt-1.5 block text-[12px] text-danger">{{ errors.boardName[0] }}</span>
                                <p v-else-if="flash.nameSaved" role="status"
                                   class="teal-accent mt-2 flex items-center gap-1.5 rounded-lg bg-teal/10 px-3 py-2 text-[13px] font-semibold text-teal">
                                    <svg aria-hidden="true" class="size-4 shrink-0" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10.5l4 4 8-9"/></svg>
                                    {{ flash.nameSaved }}
                                </p>
                            </form>
                        </section>

                        <section class="mt-7 border-t border-sky pt-6">
                            <div class="flex items-center justify-between gap-4">
                                <p id="uploadAccessLabel" class="text-[14px] font-semibold text-ink">Anyone with the link can add files</p>
                                <button type="button" role="switch" :aria-checked="!uploadsOwnerOnly" aria-labelledby="uploadAccessLabel"
                                    :aria-busy="uploadAccessSaving" @click="setUploadAccess(!uploadsOwnerOnly)"
                                    class="relative inline-flex h-11 w-14 shrink-0 cursor-pointer items-center justify-center aria-busy:opacity-60">
                                    <span aria-hidden="true" class="h-7 w-12 rounded-full transition-colors duration-200"
                                        :class="!uploadsOwnerOnly ? 'bg-neon' : 'bg-muted/70'"></span>
                                    <span aria-hidden="true" class="absolute left-2 top-1/2 size-5 -translate-y-1/2 rounded-full bg-white shadow transition-transform duration-200"
                                        :class="!uploadsOwnerOnly ? 'translate-x-5' : 'translate-x-0'"></span>
                                </button>
                            </div>
                        </section>

                        <section v-if="recoveryAvailable" class="mt-7 border-t border-sky pt-6">
                            <h3 class="text-[14px] font-semibold text-ink">
                                {{ needsRecoveryEmail ? 'Recovery email' : 'Recovery email is set' }}
                            </h3>
                            <p v-if="flash.recoverySaved" role="status"
                               class="teal-accent mt-2 flex items-center gap-1.5 rounded-lg bg-teal/10 px-3 py-2 text-[13px] font-semibold text-teal">
                                <svg aria-hidden="true" class="size-4 shrink-0" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10.5l4 4 8-9"/></svg>
                                {{ flash.recoverySaved }}
                            </p>
                            <template v-if="needsRecoveryEmail">
                                <p class="mt-1 text-[12px] text-muted">
                                    Lose your owner link and we'll email a fresh one. Only used for that, never shared.
                                </p>
                            </template>
                            <template v-else>
                                <span v-if="currentRecoveryEmail"
                                    class="mt-2 inline-flex rounded-full border border-sky bg-base px-2.5 py-0.5 text-[11px] font-medium text-muted">
                                    {{ currentRecoveryEmail }}
                                </span>
                                <p class="mt-1 text-[12px] text-muted">
                                    Lose your owner link and we'll email a fresh one. Anyone with that inbox can control this board.
                                </p>
                                <Link :href="recoveryUrl()"
                                    class="mt-2 inline-flex min-h-11 items-center gap-1 text-[12px] font-semibold text-neon transition hover:underline sm:min-h-0">
                                    Recover owner link
                                    <svg aria-hidden="true" class="size-3 shrink-0" viewBox="0 0 20 20" fill="none"
                                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M8 6l4 4-4 4" />
                                    </svg>
                                </Link>
                            </template>
                            <form @submit.prevent="saveRecoveryEmail" class="mt-3 flex flex-col gap-2">
                                <input type="email" v-model="recoveryForm.recoveryEmail" aria-label="Recovery email"
                                    :placeholder="needsRecoveryEmail ? 'you@example.com' : 'New address, or leave empty to remove'"
                                    class="w-full min-w-0 rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[15px] text-ink shadow-inner placeholder:text-muted">
                                <button type="submit" :disabled="recoveryForm.processing"
                                    class="op-press min-h-11 cursor-pointer rounded-full bg-neon px-5 text-[13px] font-semibold text-white disabled:opacity-60">
                                    {{ needsRecoveryEmail ? 'Save recovery email' : 'Update' }}
                                </button>
                            </form>
                            <span v-if="errors.recoveryEmail" role="alert" class="mt-2 block text-[12px] text-danger">{{ errors.recoveryEmail[0] }}</span>
                            <p v-if="!needsRecoveryEmail" class="mt-2 text-[11px] text-muted">Saving an empty field removes the current recovery email.</p>
                        </section>

                        <section class="mt-7 border-t border-sky pt-6">
                            <h3 class="text-[14px] font-semibold text-ink">Owner link</h3>
                            <p class="mt-1 text-[12px] text-muted">
                                Shared it by mistake? Reset it. You get a new owner link, and the old one stops working on every device.
                            </p>
                            <button type="button" @click="confirmingReset = true"
                                class="op-pill op-press mt-3 inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[13px] font-semibold text-ink transition sm:min-h-9">
                                Reset owner link
                            </button>
                        </section>

                        <section class="mt-7 border-t border-sky pt-6">
                            <h3 class="text-[14px] font-semibold text-ink">Delete board</h3>
                            <p class="mt-1 text-[12px] text-muted">
                                Removes the board, its courses and every file, for everyone. This can't be undone.
                            </p>
                            <button type="button" @click="confirmingDelete = true"
                                class="op-press mt-3 inline-flex min-h-11 cursor-pointer items-center rounded-full border border-danger/40 px-4 text-[13px] font-semibold text-danger transition hover:bg-danger/10 sm:min-h-9">
                                Delete board
                            </button>
                        </section>

                        <section class="mt-7 border-t border-sky pt-5 sm:mt-auto">
                            <button type="button" @click="confirmingExit = true"
                                class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-[13px] font-semibold text-muted transition hover:text-ink">
                                <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor"
                                    stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M8 4H5.5A1.5 1.5 0 0 0 4 5.5v9A1.5 1.5 0 0 0 5.5 16H8" />
                                    <path d="M12.5 13 16 10l-3.5-3" />
                                    <path d="M16 10H8.5" />
                                </svg>
                                Exit owner mode on this device
                            </button>
                        </section>
                    </div>
                </div>
                </PopUp>
            </template>

            <PopUp>
            <div v-if="confirmingExit" v-modal-focus class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
                 role="dialog" aria-modal="true" aria-labelledby="exitTitle" aria-describedby="exitDesc">
                <div class="pop-scrim absolute inset-0 bg-black/30 backdrop-blur-sm" @click="confirmingExit = false"></div>
                <div class="pop-panel relative max-h-[90vh] w-full max-w-md overflow-y-auto rounded-t-2xl bg-surface px-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-3 shadow-xl sm:rounded-2xl sm:pt-6">
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted/30 sm:hidden"></div>
                    <button type="button" @click="confirmingExit = false" aria-label="Close"
                            class="op-press absolute right-3 top-3 hidden size-9 cursor-pointer items-center justify-center rounded-full text-muted transition hover:bg-danger/10 hover:text-danger sm:flex">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                            <path d="M5 5l10 10M15 5L5 15" />
                        </svg>
                    </button>
                    <h2 id="exitTitle" class="pr-10 text-[15px] font-semibold text-ink">Exit owner mode on this device?</h2>
                    <p id="exitDesc" class="mt-2 text-[13px] leading-relaxed text-muted">
                        The board stays exactly as it is &mdash; this only signs you out here.
                        To manage it again you&rsquo;ll need your owner link, so make sure you still have it.
                    </p>
                    <div class="mt-5 flex items-center justify-end gap-2">
                        <button type="button" @click="confirmingExit = false" data-autofocus
                                class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[14px] font-semibold text-muted transition hover:bg-sky/30 hover:text-ink">Stay in owner mode</button>
                        <button type="button" @click="lockBoard"
                                class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full bg-neon px-5 text-[14px] font-semibold text-white">
                            Exit
                        </button>
                    </div>
                </div>
            </div>
            </PopUp>

            <PopUp>
            <div v-if="confirmingDelete" v-modal-focus class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
                 role="dialog" aria-modal="true" aria-labelledby="deleteTitle" aria-describedby="deleteDesc">
                <div class="pop-scrim absolute inset-0 bg-black/30 backdrop-blur-sm" @click="confirmingDelete = false"></div>
                <div class="pop-panel relative max-h-[90vh] w-full max-w-md overflow-y-auto rounded-t-2xl bg-surface px-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-3 shadow-xl sm:rounded-2xl sm:pt-6">
                    <div aria-hidden="true" class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted/30 sm:hidden"></div>
                    <h2 id="deleteTitle" class="text-[15px] font-semibold text-ink">Delete "{{ workspace.name }}"?</h2>
                    <p id="deleteDesc" class="mt-2 text-[13px] leading-relaxed text-muted">
                        Every course and {{ totalFiles === 1 ? 'the 1 file' : `all ${totalFiles} files` }} on it go for good, for everyone with the link. This can't be undone.
                    </p>
                    <form @submit.prevent="deleteBoard" class="mt-4">
                        <label for="deleteConfirmName" class="mb-1.5 block text-[13px] font-semibold text-ink">
                            Type <span class="select-all font-bold">{{ workspace.name }}</span> to confirm
                        </label>
                        <input id="deleteConfirmName" v-model="deleteForm.confirmName" type="text" data-autofocus
                            autocomplete="off" autocapitalize="off" spellcheck="false"
                            :aria-invalid="errors.confirmName ? 'true' : undefined"
                            :aria-describedby="errors.confirmName ? 'deleteError' : undefined"
                            class="w-full min-w-0 rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[15px] text-ink shadow-inner">
                        <span v-if="errors.confirmName" id="deleteError" role="alert" class="mt-2 block text-[12px] text-danger">{{ errors.confirmName[0] }}</span>
                        <div class="mt-5 flex items-center justify-end gap-2">
                            <button type="button" @click="confirmingDelete = false"
                                    class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[14px] font-semibold text-muted transition hover:bg-sky/30 hover:text-ink">Cancel</button>
                            <button type="submit" :disabled="!deleteNameMatches || deleteForm.processing"
                                    class="op-press btn-danger inline-flex min-h-11 cursor-pointer items-center rounded-full px-5 text-[14px] font-semibold disabled:cursor-not-allowed disabled:opacity-50">
                                Delete board
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            </PopUp>

            <PopUp>
            <div v-if="confirmingCourseDelete && editing" v-modal-focus class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
                 role="dialog" aria-modal="true" aria-labelledby="courseDeleteTitle" aria-describedby="courseDeleteDesc">
                <div class="pop-scrim absolute inset-0 bg-black/30 backdrop-blur-sm" @click="confirmingCourseDelete = false"></div>
                <div class="pop-panel relative max-h-[90vh] w-full max-w-md overflow-y-auto rounded-t-2xl bg-surface px-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-3 shadow-xl sm:rounded-2xl sm:pt-6">
                    <div aria-hidden="true" class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted/30 sm:hidden"></div>
                    <h2 id="courseDeleteTitle" class="text-[15px] font-semibold text-ink">Delete “{{ editing.code }}”?</h2>
                    <p id="courseDeleteDesc" class="mt-2 text-[13px] leading-relaxed text-muted">
                        <template v-if="editing.materials_count > 0">{{ editing.materials_count === 1 ? 'Its file goes' : `Its ${editing.materials_count} files go` }} for good, for everyone with the link. This can’t be undone.</template>
                        <template v-else>It has no files. Anyone who opens its link will find it gone.</template>
                    </p>
                    <form @submit.prevent="deleteCourse" class="mt-4">
                        <template v-if="editing.materials_count > 0">
                            <label for="courseDeleteName" class="mb-1.5 block text-[13px] font-semibold text-ink">
                                Type <span class="select-all font-bold">{{ editing.code }}</span> to confirm
                            </label>
                            <input id="courseDeleteName" v-model="courseDeleteForm.confirmName" type="text" data-autofocus
                                autocomplete="off" autocapitalize="off" spellcheck="false"
                                :aria-invalid="courseDeleteForm.errors.confirmCourse ? 'true' : undefined"
                                :aria-describedby="courseDeleteForm.errors.confirmCourse ? 'courseDeleteError' : undefined"
                                class="w-full min-w-0 rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[15px] text-ink shadow-inner">
                            <span v-if="courseDeleteForm.errors.confirmCourse" id="courseDeleteError" role="alert" class="mt-2 block text-[12px] text-danger">{{ courseDeleteForm.errors.confirmCourse }}</span>
                        </template>
                        <div class="mt-5 flex items-center justify-end gap-2">
                            <button type="button" @click="confirmingCourseDelete = false"
                                    class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[14px] font-semibold text-muted transition hover:bg-sky/30 hover:text-ink">Cancel</button>
                            <button type="submit" :disabled="!courseDeleteNameMatches || courseDeleteForm.processing"
                                    class="op-press btn-danger inline-flex min-h-11 cursor-pointer items-center rounded-full px-5 text-[14px] font-semibold disabled:cursor-not-allowed disabled:opacity-50">
                                Delete course
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            </PopUp>

            <PopUp>
            <div v-if="confirmingReset" v-modal-focus class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
                 role="dialog" aria-modal="true" aria-labelledby="resetTitle" aria-describedby="resetDesc">
                <div class="pop-scrim absolute inset-0 bg-black/30 backdrop-blur-sm" @click="confirmingReset = false"></div>
                <div class="pop-panel relative max-h-[90vh] w-full max-w-md overflow-y-auto rounded-t-2xl bg-surface px-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-3 shadow-xl sm:rounded-2xl sm:pt-6">
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted/30 sm:hidden"></div>
                    <button type="button" @click="confirmingReset = false" aria-label="Close"
                            class="op-press absolute right-3 top-3 hidden size-9 cursor-pointer items-center justify-center rounded-full text-muted transition hover:bg-danger/10 hover:text-danger sm:flex">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                            <path d="M5 5l10 10M15 5L5 15" />
                        </svg>
                    </button>
                    <h2 id="resetTitle" class="pr-10 text-[15px] font-semibold text-ink">Reset the owner link?</h2>
                    <p id="resetDesc" class="mt-2 text-[13px] leading-relaxed text-muted">
                        The old link stops working right away, and anyone who used it loses owner access, including your other devices.
                        You'll see the new link once, so save it.
                    </p>
                    <div class="mt-5 flex items-center justify-end gap-2">
                        <button type="button" @click="confirmingReset = false" data-autofocus
                                class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[14px] font-semibold text-muted transition hover:bg-sky/30 hover:text-ink">Cancel</button>
                        <button type="button" @click="resetOwnerLink" :disabled="resetting"
                                class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full bg-neon px-5 text-[14px] font-semibold text-white disabled:opacity-60">
                            Reset link
                        </button>
                    </div>
                </div>
            </div>
            </PopUp>

            <PopUp>
            <div v-if="qrOpen" v-modal-focus class="fixed inset-0 z-40 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Board QR code">
                <div class="pop-scrim absolute inset-0 bg-black/30 backdrop-blur-sm" @click="qrOpen = false"></div>
                <div class="pop-panel pop-center relative flex w-full max-w-xs flex-col items-center rounded-2xl bg-surface px-6 pb-6 pt-11 shadow-xl">
                    <button type="button" @click="qrOpen = false" aria-label="Close"
                        class="op-press absolute right-3 top-3 flex size-11 cursor-pointer items-center justify-center rounded-full text-muted transition hover:bg-danger/10 hover:text-danger sm:size-9">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                            <path d="M5 5l10 10M15 5L5 15" />
                        </svg>
                    </button>
                    <img v-if="qrDataUrl" :src="qrDataUrl" alt="QR code for this board" class="size-52 rounded-xl bg-white p-2 shadow-sm" />
                    <div v-else role="status"
                        class="flex size-52 items-center justify-center rounded-xl border border-sky/50 bg-base px-4 text-center text-[12px] text-muted">
                        {{ qrError ? 'Could not build the QR code.' : 'Building QR code…' }}
                    </div>
                    <p class="mt-4 text-[13px] font-semibold text-ink">
                        {{ qrError ? 'Share this link instead' : 'Scan to open this board' }}
                    </p>
                    <p class="mt-1 w-full break-all text-center text-[12px] text-muted">{{ workspaceUrl }}</p>
                    <button v-if="qrDataUrl" type="button" @click="downloadQr"
                        class="op-press mt-4 inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-full bg-neon px-3 text-[13px] font-semibold text-white">
                        Download QR
                    </button>
                    <Link :href="'/' + workspace.slug + '/poster'"
                        class="op-press mt-2 inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-full border border-sky/50 px-3 text-[13px] font-semibold text-ink transition hover:bg-sky/40">
                        Print a poster for the classroom
                    </Link>
                </div>
            </div>
            </PopUp>

            <template v-if="!isOwner">
                <div class="mt-6 flex flex-wrap gap-x-5 text-[12px] text-muted">
                    <p v-if="totalCourses > 0">
                        Run a class of your own?
                        <a href="/start" class="inline-flex min-h-11 items-center font-semibold text-neon hover:underline">Make a board</a>
                    </p>
                    <p>
                        Owner?
                        <button type="button" @click="unlockOpen = !unlockOpen"
                            :aria-expanded="unlockOpen" aria-controls="unlockPanel"
                            class="inline-flex min-h-11 cursor-pointer items-center font-semibold text-neon hover:underline">Unlock this board</button>
                    </p>
                </div>
                <Transition name="unfold" :css="tapped" @after-enter="showUnlockPanel">
                <div v-if="unlockOpen" id="unlockPanel" class="unfold">
                <div class="min-h-0">
                <div class="op-card mt-2 p-4">
                    <label for="ownerInput" class="block text-[13px] font-semibold text-ink">
                        Owner secret or link
                        <span class="font-normal text-muted">— either works</span>
                    </label>
                    <form @submit.prevent="unlockOwner" class="mt-2 flex flex-col gap-2 sm:flex-row">
                        <input id="ownerInput" ref="ownerField" type="text" v-model="unlockForm.ownerInput" autocomplete="off"
                            autocapitalize="off" spellcheck="false"
                            aria-describedby="ownerInputNote"
                            :aria-invalid="!!errors.ownerInput"
                            class="min-w-0 flex-1 rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[13px] text-ink shadow-inner placeholder:text-muted">
                        <button type="submit" :disabled="unlockForm.processing"
                            class="op-press w-full min-h-11 shrink-0 cursor-pointer rounded-full bg-neon px-5 text-[13px] font-semibold text-white disabled:opacity-60 sm:w-auto">
                            {{ unlockForm.processing ? 'Unlocking…' : 'Unlock' }}
                        </button>
                    </form>
                    <p v-if="errors.ownerInput" role="alert"
                       class="mt-2 text-[12px] font-medium text-danger">{{ errors.ownerInput[0] }}</p>
                    <p id="ownerInputNote" class="mt-2 text-[11px] text-muted">
                        Goes only to this board · SlipNote never asks for it by email.
                    </p>
                    <Link v-if="recoveryAvailable" :href="recoveryUrl()"
                        class="mt-1 inline-flex min-h-11 items-center text-[12px] font-semibold text-neon hover:underline sm:min-h-0">
                        Lost your owner link? Recover it
                    </Link>
                </div>
                </div>
                </div>
                </Transition>
            </template>

            <div v-if="storageUsed > 0 && storagePct < 90 && (isOwner || storagePct >= 75)"
                class="mt-8 flex items-center gap-2">
                <div class="h-1 w-32 overflow-hidden rounded-full bg-ink/15">
                    <div class="h-full rounded-full transition-all"
                         :class="storagePct >= 75 ? 'bg-neon' : 'bg-muted'"
                         :style="{ width: storagePct + '%' }"></div>
                </div>
                <p class="text-[11px]" :class="storageTone">
                    {{ mbUsed }} of {{ mbCap }} MB used
                </p>
            </div>
        </div>
    </AppLayout>
</template>
