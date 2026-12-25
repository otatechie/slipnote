<script setup>
import { computed, ref, watch, nextTick, onBeforeUnmount, onMounted } from 'vue'
import { Head, Link, useForm, usePage, router } from '@inertiajs/vue3'
import AppLayout from '@/components/AppLayout.vue'
import PopUp from '@/components/PopUp.vue'
import FlashNotice from '@/components/FlashNotice.vue'
import { shrinkImage } from '@/components/shrinkImage.js'
import { useSecretFlash } from '@/components/secretFlash'
import { useFabVisibility } from '@/components/fabVisibility.js'

const props = defineProps({
    workspace: Object,
    course: Object,
    isOwner: Boolean,
    storageFull: Boolean,
    canUpload: Boolean,
    storageUsed: Number,
    storageCap: Number,
    storagePct: Number,
    passphraseNeeded: Boolean,
    sections: Object,   // { notes: 'Notes', slides: 'Slides', ... }
    sectionCounts: Object,
    pinnedCounts: Object,  // { notes: 2, ... } across the course, search or not
    maxPinned: Number,
    materials: Array,
    resultCount: Number,
    search: String,
    sort: String,
    arranged: Boolean,  // the owner has put some of this course's files in order
})

const page = usePage()
const flash = computed(() => page.props.flash)
// Undo capabilities: held for this page view only, never in history.
const undo = useSecretFlash(['manageUrl', 'undoBatch'])

const receiptClosed = ref(false)
const uploadReceipt = ref(null)
const courseHeading = ref(null)
watch(() => page.props.flash, () => { receiptClosed.value = false })
function closeReceipt() {
    receiptClosed.value = true
    nextTick(() => courseHeading.value?.focus())
}
const errors = computed(() => page.props.errors)
const perFileError = computed(() => {
    const key = Object.keys(errors.value ?? {}).find((k) => k.startsWith('files.'))
    return key ? [].concat(errors.value[key])[0] : null
})

const courseUrl = computed(() => window.location.origin + '/' + props.workspace.slug + '/c/' + props.course.slug)
const shareCopied = ref(false)
function shareCourse() {
    window.copyText(courseUrl.value).then(() => {
        shareCopied.value = true
        setTimeout(() => { shareCopied.value = false }, 2000)
    }).catch(() => { })
}
const whatsAppUrl = computed(() => 'https://wa.me/?text=' + encodeURIComponent(
    (flash.value.addedName
        ? `New in ${props.course.code}: ${flash.value.addedName}`
        : flash.value.addedCount > 1
            ? `${flash.value.addedCount} new files in ${props.course.code}`
            : `New in ${props.course.code}`)
    + `\n\nOpen it here, no account needed:\n${courseUrl.value}`
))

// Search / sort — server-side via router
const localSearch = ref(props.search)
const localSort = ref(props.sort)

// The path is taken when the user types, not when the timer fires: a tap on
// the board link in those 250 ms must not land the search on the board.
let searchTimer = null
watch(localSearch, (val) => {
    clearTimeout(searchTimer)
    const path = window.location.pathname
    searchTimer = setTimeout(() => visitFilter(path), 250)
})
// The server can change the sort itself (the first arrangement makes board
// order the default); follow it without asking for the page again.
let requestedSort = props.sort
watch(() => props.sort, (s) => { requestedSort = s; localSort.value = s })
watch(localSort, (s) => {
    if (s === requestedSort) return
    requestedSort = s
    visitFilter(window.location.pathname)
})
onBeforeUnmount(() => clearTimeout(searchTimer))

function visitFilter(path) {
    router.visit(path, {
        data: {
            search: localSearch.value,
            sort: localSort.value,
        },
        preserveState: true,
        replace: true,
    })
}

const materialsBySection = computed(() => {
    const map = {}
    for (const key of Object.keys(props.sections)) {
        map[key] = props.materials.filter(m => m.section === key)
    }
    return map
})

// A long section shows its first rows and a "Show all"; search and select show
// everything. Phones fold sooner, so every section is within a screen or two.
const phoneQuery = window.matchMedia('(max-width: 639.98px)')
const isPhone = ref(phoneQuery.matches)
const onPhoneChange = (e) => { isPhone.value = e.matches }
phoneQuery.addEventListener('change', onPhoneChange)
onBeforeUnmount(() => phoneQuery.removeEventListener('change', onPhoneChange))

const fold = computed(() => isPhone.value ? { rows: 5, over: 7 } : { rows: 15, over: 20 })
const expanded = ref(new Set())

function visibleMaterials(key) {
    if (reordering.value || savingOrder.value > 0) return arrangement.value[key] ?? []
    const all = materialsBySection.value[key]
    if (all.length <= fold.value.over || expanded.value.has(key) || isFiltered.value || selecting.value) {
        return all
    }
    return all.slice(0, fold.value.rows)
}

function showAll(key) {
    const next = materialsBySection.value[key][fold.value.rows]
    expanded.value.add(key)
    nextTick(() => document.querySelector(`[data-material="${next?.id}"] a`)?.focus())
}

// Jump buttons: reach Past papers without scrolling past every note.
const filledSections = computed(() =>
    Object.keys(props.sections).filter((key) => materialsBySection.value[key]?.length > 0))

function jumpTo(key) {
    const el = document.getElementById('sec-' + key)
    if (!el) return
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    el.scrollIntoView({ block: 'start', behavior: reduce ? 'auto' : 'smooth' })
    el.focus({ preventScroll: true })
}

// "Download all" — zips a whole section (the exam-time need). Plain GET link.
function sectionZipUrl(key) {
    return '/' + props.workspace.slug + '/c/' + props.course.slug + '/download/' + key
}

const isFiltered = computed(() => localSearch.value.trim() !== '')

// Hard per-file limit, mirrors the server's `max:25600` (KB) upload rule.
const MAX_FILE_BYTES = 25 * 1024 * 1024
const maxFileMb = Math.round(MAX_FILE_BYTES / 1048576)

// The last character stays with the new-tab icon, so the icon never wraps onto
// a line of its own. Only a plain one: an emoji can be several characters long.
function splitEnd(name) {
    return /[\w)\]]$/.test(name) ? [name.slice(0, -1), name.slice(-1)] : [name, '']
}

// Names like Week4_Renal_Notes_FINAL_v2 have no spaces, so on a phone they
// broke mid-word. Offer a wrap after each _ and each . (not "2.1"-style dots).
function wrapPoints(name) {
    const parts = []
    let start = 0
    for (let i = 1; i < name.length; i++) {
        const prev = name[i - 1]
        if (prev === '_' || (prev === '.' && !/\d/.test(name[i]))) {
            parts.push(name.slice(start, i))
            start = i
        }
    }
    parts.push(name.slice(start))
    return parts
}

function fileSize(bytes) {
    if (bytes < 1024) return bytes + ' B'
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(0) + ' KB'
    return (bytes / (1024 * 1024)).toFixed(1) + ' MB'
}

// Storage meter — owner-only. Mirrors the workspace-level indicator on CoursesPage.
const mbUsed = computed(() => {
    const v = props.storageUsed
    return (v / 1048576).toFixed(v >= 10485760 ? 0 : 1)
})
const mbCap = computed(() => Math.round(props.storageCap / 1048576))
const storageTone = computed(() => {
    if (props.storagePct >= 75) return 'text-neon'
    return 'text-muted'
})

// Files are keyed by what was picked, since a shrunk photo has a new name and size.
const pickedKeys = new Set()
const keyOfFile = new WeakMap()
const savedOfFile = new WeakMap()
const preparing = ref(0)
const savedBytes = ref(0)

const hasOversizedFile = computed(() =>
    uploadForm.files.some(f => f.size > MAX_FILE_BYTES))

// One request carries the whole batch. Cloudflare and the image's PHP both stop
// a request at 100 MB, and PHP silently drops a file past the 20th, so the
// server's own checks would never get to say so.
const MAX_FILES = 20
const MAX_BATCH_BYTES = 90 * 1024 * 1024
const batchBytes = computed(() => uploadForm.files.reduce((sum, f) => sum + f.size, 0))
const tooManyFiles = computed(() => uploadForm.files.length > MAX_FILES)
const batchTooBig = computed(() => batchBytes.value > MAX_BATCH_BYTES)

// Set when the upload never got an answer the page can show: a dropped
// connection, or an error page from the proxy in front of the app.
const uploadProblem = ref('')

const { shown: fabShown, onFocus: onFabFocus, onBlur: onFabBlur } = useFabVisibility()

// Upload form
const uploadOpen = ref(false)
const uploadForm = useForm({
    section: 'notes',
    title: '',
    passphrase: '',
    files: [],
})

const addButton = ref(null)
// Someone on a keyboard wants the form, not the trip: it opens and shuts at
// once. A click made with a key (or by a screen reader) has a detail of 0.
const unfolds = ref(true)
function setUploadOpen(open, e) {
    unfolds.value = e.detail > 0
    uploadOpen.value = open
}
function showUploadForm() {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    document.getElementById('add-file')?.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'nearest' })
}
watch(uploadOpen, (v) => {
    if (!v) { dropProblem.value = ''; return }
    nextTick(() => {
        // The button that opened the form is gone, so its focus moves into the form.
        if (document.activeElement === document.body) document.getElementById('ufile')?.focus({ preventScroll: true })
        showUploadForm()
    })
})
// The form took the focus with it when it closed. Without the animation this
// runs before the button is back on the page, hence the tick.
function afterUploadClosed() {
    nextTick(() => {
        if (document.activeElement === document.body) addButton.value?.focus({ preventScroll: true })
    })
}

// Open if hash or has errors
if (props.canUpload && (window.location.hash === '#add-file' || (errors.value && Object.keys(errors.value).length > 0))) {
    uploadOpen.value = true
}

function openOnHash() {
    if (props.canUpload && window.location.hash === '#add-file') uploadOpen.value = true
}
onMounted(() => window.addEventListener('hashchange', openOnHash))
onBeforeUnmount(() => window.removeEventListener('hashchange', openOnHash))

function onFileChange(e) {
    const picked = Array.from(e.target.files)
    e.target.value = ''
    dropProblem.value = ''
    addFiles(picked)
}

// The picker only offers these types; a drop can bring anything, folders included.
const FILE_TYPES = ['pdf', 'docx', 'pptx', 'png', 'jpg', 'jpeg']
const dropping = ref(false)
const dropProblem = ref('')
const bringsFiles = (e) => Array.from(e.dataTransfer?.types ?? []).includes('Files')

function onDropOver(e) {
    if (!bringsFiles(e)) return
    e.preventDefault()
    e.dataTransfer.dropEffect = uploadForm.processing ? 'none' : 'copy'
    dropping.value = !uploadForm.processing
}
function onDropLeave(e) {
    if (!e.currentTarget.contains(e.relatedTarget)) dropping.value = false
}
function onDropFiles(e) {
    dropping.value = false
    if (!bringsFiles(e)) return
    e.preventDefault()
    if (uploadForm.processing) return
    const all = Array.from(e.dataTransfer.files)
    const good = all.filter((f) => FILE_TYPES.includes(f.name.split('.').pop().toLowerCase()))
    const refused = all.filter((f) => !good.includes(f))
    dropProblem.value = refused.length === 0 ? ''
        : (refused.length === 1 ? `“${refused[0].name}” wasn’t added.` : `${refused.length} files weren’t added.`)
            + ' Use PDF, Word (.docx), PowerPoint (.pptx) or an image.'
    addFiles(good)
}

// A file let go just outside the form makes the browser open it in place of
// the page, and everything filled in goes with it.
function stopStrayDrop(e) {
    if (!uploadOpen.value || e.defaultPrevented || !bringsFiles(e)) return
    e.preventDefault()
    e.dataTransfer.dropEffect = 'none'
}
onMounted(() => {
    window.addEventListener('dragover', stopStrayDrop)
    window.addEventListener('drop', stopStrayDrop)
})
onBeforeUnmount(() => {
    window.removeEventListener('dragover', stopStrayDrop)
    window.removeEventListener('drop', stopStrayDrop)
})

async function addFiles(picked) {
    const fresh = picked.filter((f) => !pickedKeys.has(f.name + ':' + f.size))
    fresh.forEach((f) => pickedKeys.add(f.name + ':' + f.size))
    preparing.value += fresh.length

    for (const f of fresh) {
        const ready = await shrinkImage(f)
        keyOfFile.set(ready, f.name + ':' + f.size)
        savedOfFile.set(ready, f.size - ready.size)
        savedBytes.value += f.size - ready.size
        uploadForm.files.push(ready)
        preparing.value--
    }
}

function removeFile(index) {
    const gone = uploadForm.files[index]
    pickedKeys.delete(keyOfFile.get(gone))
    savedBytes.value -= savedOfFile.get(gone) ?? 0
    uploadForm.files = uploadForm.files.filter((_, i) => i !== index)
}

function forgetPicked() {
    pickedKeys.clear()
    savedBytes.value = 0
}

function upload() {
    uploadProblem.value = ''
    uploadForm.post('/' + props.workspace.slug + '/c/' + props.course.slug + '/upload', {
        forceFormData: true,
        preserveScroll: true,
        onHttpException: (response) => {
            uploadProblem.value = response.status === 413
                ? 'That was too much to send in one go. Upload fewer files at a time.'
                : `The upload didn’t go through (error ${response.status}). Please try again.`
            return false
        },
        onNetworkError: () => {
            uploadProblem.value = 'The connection dropped before the upload finished. Your files are still here; try again.'
            return false
        },
        onSuccess: () => {
            uploadForm.reset()
            forgetPicked()
            uploadOpen.value = false
            nextTick(() => {
                const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches
                uploadReceipt.value?.scrollIntoView({ block: 'start', behavior: reduce ? 'auto' : 'smooth' })
            })
        },
    })
}

const REPORT_REASONS = [
    'Not my notes / wrong file',
    'Copyright — shouldn\'t be shared',
    'Inappropriate or offensive',
    'Spam',
    'Other',
]
const reportTarget = ref(null)
const reportReason = ref('')
const reportNote = ref('')
const reportSubmitting = ref(false)

// The reason and the note travel as one 280-character string.
const reportNoteMax = computed(() => 280 - (reportReason.value ? reportReason.value.length + 3 : 0))
const reportNeedsNote = computed(() =>
    reportReason.value === 'Other' && reportNote.value.trim() === '')

function openReport(material) {
    reportTarget.value = material
    reportReason.value = ''
    reportNote.value = ''
}

function submitReport() {
    if (!reportTarget.value) return
    // Combine the preset reason and the optional note into one string.
    const reason = [reportReason.value, reportNote.value.trim()].filter(Boolean).join(' — ')
    reportSubmitting.value = true
    router.post(
        '/' + props.workspace.slug + '/c/' + props.course.slug + '/report/' + reportTarget.value.id,
        { reason },
        {
            preserveScroll: true,
            // Closed on success only: offline, the dialog stays so the student
            // knows it didn't go.
            onSuccess: () => { reportTarget.value = null },
            onFinish: () => { reportSubmitting.value = false },
        },
    )
}

const deleteTarget = ref(null)

function sectionPinsFull(section) {
    return (props.pinnedCounts?.[section] ?? 0) >= props.maxPinned
}
function togglePin(material) {
    router.post(
        '/' + props.workspace.slug + '/c/' + props.course.slug + '/pin/' + material.id,
        { pinned: !material.pinned },
        { preserveScroll: true },
    )
}

const editTarget = ref(null)
const editName = ref('')
const editSection = ref('')
const editSaving = ref(false)

function openEdit(material) {
    editTarget.value = material
    editName.value = material.displayName
    editSection.value = material.section
}
const editChanged = computed(() => !!editTarget.value
    && (editName.value.trim() !== editTarget.value.displayName || editSection.value !== editTarget.value.section))
const editUnpins = computed(() => !!editTarget.value?.pinned
    && editSection.value !== editTarget.value.section && sectionPinsFull(editSection.value))

function submitEdit() {
    if (!editChanged.value || editSaving.value) return
    editSaving.value = true
    router.patch(
        '/' + props.workspace.slug + '/c/' + props.course.slug + '/materials/' + editTarget.value.id,
        { name: editName.value, section: editSection.value },
        {
            preserveScroll: true,
            onSuccess: () => { editTarget.value = null },
            onFinish: () => { editSaving.value = false },
        },
    )
}

function askDeleteFile(material) {
    deleteTarget.value = {
        title: 'Remove this file?',
        label: material.displayName,
        detail: 'This removes the file from the board for everyone.',
        run: () => router.delete(material.delete_url, { preserveScroll: true }),
    }
}

const confirmingUndo = ref(false)

function submitUndo() {
    confirmingUndo.value = false
    router.delete(undo.manageUrl ?? undo.undoBatch.url, {
        data: undo.undoBatch ? { tokens: undo.undoBatch.tokens } : {},
        preserveScroll: true,
    })
}

function courseListUrl() {
    return '/' + props.workspace.slug
}

const modalRef = ref(null)
let lastFocused = null

function focusables(root) {
    return Array.from(root.querySelectorAll(
        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
    )).filter(el => el.getClientRects().length > 0)
}

// Wrap Tab at both ends so focus can't escape to the page behind.
function trapTab(e) {
    if (e.key !== 'Tab' || !modalRef.value) return
    const items = focusables(modalRef.value)
    if (!items.length) return
    const first = items[0]
    const last = items[items.length - 1]
    if (e.shiftKey && document.activeElement === first) {
        e.preventDefault()
        last.focus()
    } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault()
        first.focus()
    }
}

const anyModalOpen = computed(() =>
    !!reportTarget.value || !!editTarget.value || confirmingUndo.value || !!deleteTarget.value)

watch(anyModalOpen, (open) => {
    if (open) {
        lastFocused = document.activeElement
        nextTick(() => {
            const root = modalRef.value
            if (!root) return
            const items = focusables(root)
            ;(items.find(el => el.matches('input[type=radio]:checked')) ?? items[0] ?? root).focus({ preventScroll: true })
        })
    } else {
        lastFocused?.focus?.()
        lastFocused = null
    }
})

const selecting = ref(false)
const selected = ref([])

function stopSelecting() {
    selected.value = []
    selecting.value = false
}
const selectedCount = computed(() => selected.value.length)
const allSelected = computed(() => selectedCount.value > 0 && selectedCount.value === props.materials.length)

function isSelected(id) {
    return selected.value.includes(id)
}

function toggleSelect(id) {
    const idx = selected.value.indexOf(id)
    if (idx === -1) selected.value.push(id)
    else selected.value.splice(idx, 1)
}

function toggleSelectAll() {
    if (allSelected.value) {
        selected.value = []
    } else {
        selected.value = props.materials.map(m => m.id)
    }
}

// Reorder: the owner puts each section's files in order, and that order is
// what the class sees first. Only from that order itself, with nothing searched.
const canReorder = computed(() => props.isOwner && props.resultCount > 1 && !isFiltered.value
    && (props.sort === 'board' || (props.sort === 'newest' && !props.arranged)))
const reordering = ref(false)
watch(canReorder, (ok) => { if (!ok) reordering.value = false })

const arrangement = ref({})
function resetArrangement() {
    arrangement.value = Object.fromEntries(
        Object.entries(materialsBySection.value).map(([key, rows]) => [key, [...rows]]))
}
watch(() => props.materials, resetArrangement, { immediate: true })

const idsIn = (key) => arrangement.value[key].map(m => m.id).join()
// Pinned files lead every order, so they aren't moved and nothing goes above them.
const pinnedLead = (key) => arrangement.value[key].filter(m => m.pinned).length
const anyPinned = computed(() => Object.values(props.pinnedCounts ?? {}).some(n => n > 0))

function placeFile(key, from, to) {
    const rows = [...arrangement.value[key]]
    rows.splice(to, 0, rows.splice(from, 1)[0])
    arrangement.value = { ...arrangement.value, [key]: rows }
}

function moveFile(key, idx, dir) {
    const to = idx + dir
    if (to < pinnedLead(key) || to >= arrangement.value[key].length) return
    const id = arrangement.value[key][idx].id
    placeFile(key, idx, to)
    saveArrangement(key)
    // The row moved, so the arrow lost focus; give it back, or the other one at an end.
    nextTick(() => {
        const row = document.querySelector(`[data-material="${id}"]`)
        const same = row?.querySelector(`[data-move="${dir}"]`)
        ;(same && !same.disabled ? same : row?.querySelector(`[data-move="${-dir}"]`))?.focus()
    })
}

let dragFrom = null
function onFileDragStart(e, key, material) {
    dragFrom = { key, id: material.id, order: idsIn(key) }
    e.dataTransfer.effectAllowed = 'move'
}
function onFileDragOver(e, key, material) {
    if (!dragFrom || dragFrom.key !== key || material.pinned) return
    e.preventDefault()
    e.dataTransfer.dropEffect = 'move'
    if (material.id === dragFrom.id) return
    const rows = arrangement.value[key]
    placeFile(key, rows.findIndex(m => m.id === dragFrom.id), rows.findIndex(m => m.id === material.id))
}
// On dragend, not drop: a drag let go between rows fires no drop.
function onFileDragEnd() {
    const from = dragFrom
    dragFrom = null
    if (from && idsIn(from.key) !== from.order) saveArrangement(from.key)
}

// Until every save is back, the list keeps the order being saved: tapping
// Done mid-save would otherwise show the last saved order, then jump.
const savingOrder = ref(0)

function saveArrangement(key) {
    router.post('/' + props.workspace.slug + '/c/' + props.course.slug + '/reorder', {
        section: key,
        ids: arrangement.value[key].map(m => m.id),
    }, {
        preserveScroll: true,
        onStart: () => { savingOrder.value++ },
        onFinish: () => { savingOrder.value-- },
        // Back to the saved order; the app-wide handler says what went wrong.
        onError: resetArrangement,
        onHttpException: () => { resetArrangement() },
        onNetworkError: () => { resetArrangement() },
    })
}

const bulkForm = useForm({})

function askBulkDelete() {
    if (!selectedCount.value) return
    const count = selectedCount.value
    deleteTarget.value = {
        title: `Remove ${count === 1 ? '1 file' : count + ' files'}?`,
        label: null,
        detail: 'This removes them from the board for everyone.',
        run: () => {
            bulkForm.transform(() => ({ ids: selected.value }))
                .delete('/' + props.workspace.slug + '/c/' + props.course.slug + '/materials', {
                    preserveScroll: true,
                    onSuccess: () => stopSelecting(),
                })
        },
    }
}

function runDelete() {
    const job = deleteTarget.value?.run
    deleteTarget.value = null
    job?.()
}

// Clear selection when materials list changes (after delete / filter)
watch(() => props.materials, () => { selected.value = [] })
</script>

<template>
    <Head :title="course.code + ' · ' + workspace.name" />
    <AppLayout :fab-space="canUpload && !storageFull && resultCount > 0" own-notice>
        <div class="op mx-auto flex w-full max-w-3xl flex-1 flex-col px-5 pb-6">

            <header class="mb-4 flex items-center justify-between gap-4 pt-6 sm:pt-8">
                <div class="min-w-0">
                    <Link :href="courseListUrl()"
                          class="op-kicker group -mt-2 mb-0 inline-flex min-h-11 items-center gap-1.5 text-[11px] font-semibold uppercase text-muted transition hover:text-neon sm:mt-0 sm:mb-1 sm:min-h-0">
                        <svg aria-hidden="true"
                             class="size-3.5 shrink-0 transition-transform duration-200 group-hover:-translate-x-0.5"
                             viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M19 12H5" />
                            <path d="M12 19l-7-7 7-7" />
                        </svg>
                        <span class="truncate">{{ workspace.name }}</span>
                    </Link>
                    <h1 ref="courseHeading" tabindex="-1" class="op-title truncate text-[1.6rem] font-bold text-ink outline-none sm:text-[1.85rem]">{{ course.code }}</h1>
                    <p v-if="course.title !== course.code" class="mt-0.5 truncate text-[14px] text-muted">{{ course.title }}</p>
                </div>
                <button v-if="canUpload && !storageFull && resultCount > 0 && !uploadOpen" ref="addButton" type="button" @click="setUploadOpen(true, $event)"
                        class="op-press hidden h-11 shrink-0 cursor-pointer items-center gap-1 rounded-full bg-neon px-4 text-[13px] font-semibold text-white sm:inline-flex sm:h-9">
                    <span class="text-base leading-none">+</span> Add file
                </button>
            </header>

            <div v-if="isOwner" class="mb-4 flex flex-wrap items-center gap-x-4 gap-y-1">
                <p class="inline-flex items-center gap-1.5 text-[12px] font-medium text-muted">
                    Owner
                    <template v-if="resultCount > 1 && !selecting && !reordering">
                        <span aria-hidden="true" class="text-muted/50">&middot;</span>
                        <button type="button" @click="selecting = true"
                                class="-my-3 inline-flex min-h-11 cursor-pointer items-center px-1 font-semibold text-ink transition hover:text-neon sm:my-0 sm:min-h-0">Select files</button>
                        <template v-if="canReorder">
                            <span aria-hidden="true" class="text-muted/50">&middot;</span>
                            <button type="button" @click="reordering = true"
                                    class="-my-3 inline-flex min-h-11 cursor-pointer items-center px-1 font-semibold text-ink transition hover:text-neon sm:my-0 sm:min-h-0">Reorder files</button>
                        </template>
                    </template>
                </p>
                <div v-if="storageUsed > 0 && storagePct < 90" class="flex items-center gap-2">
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

            <div v-if="storagePct >= 90" role="status"
                class="mb-5 rounded-2xl border border-danger/30 bg-danger/10 px-4 py-3 text-[13px] text-ink">
                <p class="font-semibold">This board is almost full</p>
                <p class="mt-0.5 text-muted">
                    {{ mbUsed }} of {{ mbCap }} MB used.
                    <template v-if="isOwner">Delete files you no longer need to make room for new ones.</template>
                    <template v-else>New uploads may not fit. The board's owner can free up space.</template>
                </p>
            </div>

            <div v-if="flash.created"
                 class="mb-5 rounded-lg border border-neon/40 bg-neon/10 px-4 py-3 text-sm font-medium text-ink">
                {{ flash.created }}
            </div>

            <div v-if="flash.uploaded && !receiptClosed" ref="uploadReceipt"
                 class="op-card op-card-quiet relative mb-5 scroll-mt-4 py-3.5 pl-4 pr-12 text-sm">
                <button type="button" @click="closeReceipt" aria-label="Close"
                        class="absolute right-0.5 top-0.5 flex size-11 cursor-pointer items-center justify-center rounded-full text-muted transition hover:bg-sky/60 hover:text-ink">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l10 10M15 5L5 15"/></svg>
                </button>
                <div class="flex items-start gap-2.5">
                    <span aria-hidden="true" class="mt-px flex size-5 shrink-0 items-center justify-center rounded-full bg-neon/15 text-neon">
                        <svg class="size-3" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 10.5l3.5 3.5 7.5-8"/></svg>
                    </span>
                    <div class="min-w-0">
                        <p class="text-[14px] font-semibold text-ink">{{ flash.uploaded }}</p>
                        <div v-if="undo.manageUrl || undo.undoBatch"
                             class="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-[12px] text-muted">
                            <button type="button" @click="confirmingUndo = true"
                                    class="-my-3 inline-flex min-h-11 cursor-pointer items-center font-semibold text-ink underline decoration-muted/50 underline-offset-2 hover:decoration-ink sm:my-0 sm:min-h-0">Undo upload</button>
                        </div>
                        <button v-if="canUpload && !storageFull && !uploadOpen" type="button" @click="setUploadOpen(true, $event)"
                                class="-my-3 mt-0.5 inline-flex min-h-11 cursor-pointer items-center gap-1 text-[13px] font-semibold text-neon hover:underline sm:my-0 sm:mt-1 sm:min-h-0">
                            <span class="text-base leading-none">+</span> Add more files
                        </button>
                    </div>
                </div>
                <div class="-mr-8 mt-3.5 flex flex-wrap items-center gap-x-3 gap-y-2">
                    <span class="text-[13px] font-semibold text-ink">Tell the class it's here</span>
                    <div class="flex flex-wrap gap-2">
                        <a :href="whatsAppUrl" target="_blank" rel="noopener noreferrer"
                            class="op-pill op-press inline-flex h-11 cursor-pointer items-center gap-1.5 rounded-full px-4 text-[13px] font-semibold text-ink transition sm:h-9 sm:px-3.5">
                            <svg aria-hidden="true" class="size-4" viewBox="0 0 256 256" fill="currentColor"><path d="M187.3,68.7A83.3,83.3,0,0,0,128,44a84,84,0,0,0-72.9,125.9L44.6,204.7a8,8,0,0,0,9.8,9.8l35.2-10.5A84,84,0,0,0,212,128,83.3,83.3,0,0,0,187.3,68.7ZM128,196a67.6,67.6,0,0,1-34.6-9.5,8,8,0,0,0-6.4-.8L64.4,192.3l6.7-22.6a8,8,0,0,0-.8-6.4A68,68,0,1,1,128,196Zm37.6-49.3-14.3-8.2a8,8,0,0,0-8.7.5l-8,6a2,2,0,0,1-2.2.2,52.3,52.3,0,0,1-21.6-21.6,2,2,0,0,1,.2-2.2l6-8a8,8,0,0,0,.5-8.7L109.3,90.4A8,8,0,0,0,102.4,86a26.2,26.2,0,0,0-24.7,20.2,60.1,60.1,0,0,0,72.1,72.1A26.2,26.2,0,0,0,170,153.6,8,8,0,0,0,165.6,146.7Z"/></svg>
                            <span>WhatsApp</span>
                            <span class="sr-only">(opens WhatsApp)</span>
                        </a>
                        <button type="button" @click="shareCourse"
                            class="op-pill op-press inline-flex h-11 cursor-pointer items-center gap-1.5 rounded-full px-4 text-[13px] font-semibold text-ink transition sm:h-9 sm:px-3.5">
                            <span v-if="!shareCopied">Copy link</span>
                            <span v-else>Copied ✓</span>
                        </button>
                    </div>
                </div>
            </div>

            <section v-if="canUpload" id="add-file" class="scroll-mt-6" :class="storageFull ? 'mb-5' : ''">
                <div v-if="storageFull" class="rounded-2xl border border-danger/30 bg-danger/5 px-6 py-5 text-center">
                    <p class="text-[14px] font-semibold text-danger">This board is full</p>
                    <p class="mt-1 text-[13px] text-danger">
                        Ask the owner to delete old files before new uploads can go up.
                    </p>
                </div>

                <template v-else>
                    <button v-if="!uploadOpen && resultCount > 0" type="button" @click="setUploadOpen(true, $event)"
                            @focus="onFabFocus" @blur="onFabBlur"
                            :class="fabShown ? '' : 'invisible translate-y-24 opacity-0'"
                            class="fixed bottom-5 right-5 z-20 inline-flex h-12 cursor-pointer items-center gap-1.5 rounded-full bg-neon pl-4 pr-5 text-[15px] font-semibold text-white shadow-lg transition-all duration-200 hover:brightness-125 motion-reduce:transition-none sm:hidden">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M10 4v12M4 10h12"/></svg>
                        Add file
                    </button>

                    <!-- Scrolled again once open: only then is its full height known. -->
                    <Transition name="unfold" :css="unfolds" @after-enter="showUploadForm" @after-leave="afterUploadClosed">
                    <div v-if="uploadOpen" class="unfold">
                    <div class="min-h-0 pb-5">
                    <div @dragover="onDropOver" @dragleave="onDropLeave" @drop="onDropFiles"
                         class="op-card px-4 pb-5 pt-3 sm:px-6">
                        <div class="mb-2 flex items-center justify-between">
                            <h2 class="text-[16px] font-bold tracking-tight text-ink">Add files</h2>
                            <button type="button" @click="setUploadOpen(false, $event)"
                                    aria-label="Close"
                                    class="op-press -mr-1 flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted transition hover:bg-danger/10 hover:text-danger sm:size-9">
                                <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="none"
                                     stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                                    <path d="M5 5l10 10M15 5L5 15" />
                                </svg>
                            </button>
                        </div>

                        <form @submit.prevent="upload" class="flex flex-col gap-3.5">
                            <div v-if="passphraseNeeded">
                                <label for="passphrase" class="mb-0.5 block text-[13px] font-semibold text-ink">Course passphrase</label>
                                <p class="mb-1.5 text-[12px] text-muted">Ask your course rep if you don't have it.</p>
                                <input id="passphrase" type="password" v-model="uploadForm.passphrase"
                                       :aria-invalid="!!errors.passphrase"
                                       class="w-full rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[15px] text-ink shadow-inner placeholder:text-muted">
                                <span v-if="errors.passphrase" role="alert" class="mt-1.5 block text-[13px] text-danger">{{ errors.passphrase[0] }}</span>
                            </div>

                            <div>
                                <input id="ufile" type="file" multiple @change="onFileChange"
                                       accept=".pdf,.docx,.pptx,.png,.jpg,.jpeg"
                                       :aria-invalid="!!errors.files" class="sr-only">
                                <label for="ufile"
                                       class="op-press flex min-h-24 cursor-pointer flex-col items-center justify-center gap-1 rounded-2xl border border-dashed px-4 py-4 text-center transition hover:bg-sky/30"
                                       :class="dropping ? 'border-neon bg-neon/10' : 'border-muted/50'">
                                    <span class="inline-flex items-center gap-1.5 text-[14px] font-semibold text-neon">
                                        <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round">
                                            <path d="M10 4v12M4 10h12"/>
                                        </svg>
                                        <span>{{ uploadForm.files.length > 0 ? 'Add more files' : 'Choose files' }}<span class="hidden pointer-fine:inline"> or drop them here</span></span>
                                    </span>
                                    <span class="text-xs text-muted">PDF, Word, PowerPoint, image · max {{ maxFileMb }}&nbsp;MB</span>
                                </label>
                                <p v-if="preparing > 0" aria-live="polite" class="mt-2 text-[12px] text-muted">
                                    Preparing {{ preparing === 1 ? '1 file' : preparing + ' files' }}…
                                </p>
                                <div v-if="uploadForm.files.length > 0" class="mt-2 rounded-lg bg-base px-3 py-2.5">
                                    <p class="mb-1.5 text-[11px] font-semibold uppercase tracking-[0.06em] text-muted">
                                        {{ uploadForm.files.length }} {{ uploadForm.files.length === 1 ? 'file' : 'files' }} selected
                                    </p>
                                    <p v-if="savedBytes >= 1048576" class="mb-1.5 text-[12px] text-muted">
                                        Photos made smaller: {{ fileSize(savedBytes) }} less to upload.
                                    </p>
                                    <ul class="space-y-0.5">
                                        <li v-for="(f, i) in uploadForm.files" :key="i"
                                            class="flex items-center gap-2 text-[12px] text-ink">
                                            <span class="min-w-0 flex-1 truncate">{{ f.name }}</span>
                                            <span class="shrink-0 tabular-nums"
                                                  :class="f.size > MAX_FILE_BYTES ? 'font-semibold text-danger' : 'text-muted'">
                                                {{ fileSize(f.size) }}<template v-if="f.size > MAX_FILE_BYTES"> · too big</template>
                                            </span>
                                            <button type="button" @click="removeFile(i)"
                                                    :aria-label="`Remove ${f.name}`"
                                                    class="-my-2 -mr-1 flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted transition hover:bg-danger/10 hover:text-danger">
                                                <svg class="size-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                                                    <path d="M4 4l8 8M12 4l-8 8"/>
                                                </svg>
                                            </button>
                                        </li>
                                    </ul>
                                </div>
                                <span v-if="errors.files" role="alert" class="mt-1.5 block text-[13px] text-danger">{{ errors.files[0] }}</span>
                                <span v-if="dropProblem" role="alert" class="mt-1.5 block wrap-break-word text-[13px] text-danger">{{ dropProblem }}</span>
                                <span v-if="perFileError" role="alert" class="mt-1.5 block text-[13px] text-danger">{{ perFileError }}</span>
                            </div>

                            <fieldset>
                                <legend class="mb-1.5 text-[13px] font-semibold text-ink">Section</legend>
                                <div class="flex flex-wrap gap-1.5">
                                    <label v-for="(label, key) in sections" :key="key"
                                           class="op-pill op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[13px] font-semibold transition sm:min-h-9"
                                           :class="uploadForm.section === key ? 'op-choice-on text-neon' : 'text-ink'">
                                        <input type="radio" name="usection" :value="key" v-model="uploadForm.section" class="sr-only">
                                        {{ label }}
                                    </label>
                                </div>
                            </fieldset>

                            <div v-if="uploadForm.files.length <= 1">
                                <div class="min-w-0">
                                    <label for="utitle" class="mb-1.5 block text-[13px] font-semibold text-ink">Name <span class="font-normal text-muted">(what the class will see)</span></label>
                                    <input id="utitle" type="text" v-model="uploadForm.title"
                                           :placeholder="uploadForm.files[0] ? uploadForm.files[0].name.replace(/\.[^.]+$/, '') : 'e.g. Week 7 quiz solutions'"
                                           :aria-invalid="!!errors.title"
                                           class="w-full rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[15px] text-ink shadow-inner placeholder:text-muted">
                                    <span v-if="errors.title" role="alert" class="mt-1.5 block text-[13px] text-danger">{{ errors.title[0] }}</span>
                                </div>
                            </div>

                            <button type="submit" :disabled="uploadForm.processing || preparing > 0 || uploadForm.files.length === 0 || hasOversizedFile || tooManyFiles || batchTooBig"
                                    class="op-press relative min-h-11 cursor-pointer overflow-hidden rounded-full bg-neon py-3 text-[15px] font-semibold text-white transition
                                           disabled:cursor-not-allowed disabled:bg-sky disabled:text-muted">
                                <span v-if="uploadForm.progress"
                                      class="absolute inset-y-0 left-0 bg-white/25 transition-[width] duration-150 ease-linear"
                                      :style="{ width: uploadForm.progress.percentage + '%' }"></span>
                                <span class="relative" v-if="!uploadForm.processing">
                                    {{ uploadForm.files.length > 1 ? `Upload ${uploadForm.files.length} files` : 'Upload' }}
                                </span>
                                <span class="relative tabular-nums" v-else-if="uploadForm.progress && uploadForm.progress.percentage < 100">
                                    Uploading… {{ uploadForm.progress.percentage }}%
                                </span>
                                <span class="relative" v-else>Saving…</span>
                            </button>
                            <button v-if="uploadForm.processing" type="button" @click="uploadForm.cancel()"
                                    class="-mt-1 min-h-11 cursor-pointer text-center text-[13px] font-semibold text-muted transition hover:text-ink sm:min-h-9">
                                Cancel upload
                            </button>
                            <p v-if="uploadProblem" role="alert" class="-mt-1 text-center text-[13px] text-danger">
                                {{ uploadProblem }}
                            </p>
                            <p v-if="uploadForm.files.length === 0 && preparing === 0" class="-mt-1 text-center text-[12px] text-muted">
                                Choose at least one file to upload.
                            </p>
                            <p v-else-if="hasOversizedFile" class="-mt-1 text-center text-[12px] text-danger">
                                Remove any file over {{ maxFileMb }}&nbsp;MB to upload.
                            </p>
                            <p v-else-if="tooManyFiles" class="-mt-1 text-center text-[12px] text-danger">
                                Up to {{ MAX_FILES }} files at a time. Remove {{ uploadForm.files.length - MAX_FILES === 1 ? '1 and upload it' : (uploadForm.files.length - MAX_FILES) + ' and upload them' }} next.
                            </p>
                            <p v-else-if="batchTooBig" class="-mt-1 text-center text-[12px] text-danger">
                                That's {{ fileSize(batchBytes) }} in one go; up to {{ Math.round(MAX_BATCH_BYTES / 1048576) }}&nbsp;MB at a time. Remove some, and upload them next.
                            </p>
                        </form>
                    </div>
                    </div>
                    </div>
                    </Transition>
                </template>
            </section>

            <div v-if="errors.pin" role="alert"
                 class="mb-5 rounded-xl border border-danger/30 bg-danger/5 px-4 py-3 text-sm font-medium text-danger">
                {{ errors.pin[0] }}
            </div>

            <div v-if="flash.reported"
                 class="teal-accent mb-5 rounded-xl border border-sky bg-sky/40 px-4 py-3 text-sm font-medium text-teal">
                {{ flash.reported }}
            </div>

            <div v-if="resultCount > 6" class="z-30 -mx-5 mb-5 bg-base/95 px-5 py-3 backdrop-blur sm:sticky sm:top-0">
                <!-- One row on phones too, so the first file isn't pushed below half the screen. -->
                <div class="flex gap-2">
                    <input type="text" inputmode="search" v-model="localSearch"
                           :placeholder="isPhone ? `Search ${resultCount} files…` : `Search ${resultCount} files by name…`"
                           aria-label="Search files by name"
                           class="op-pill box-border w-full min-w-0 flex-1 appearance-none rounded-xl border border-sky bg-surface px-3.5 py-2.5 text-[14px] font-medium text-ink shadow-sm placeholder:font-normal placeholder:text-muted">
                    <!-- As on the board: on a phone, an icon the size of a button with the real select under it. -->
                    <div class="relative shrink-0">
                        <select v-model="localSort" aria-label="Sort files"
                                class="op-pill box-border h-full w-11 cursor-pointer appearance-none rounded-xl border border-sky bg-surface px-0 py-2.5 text-[14px] font-medium text-transparent shadow-sm sm:h-auto sm:w-auto sm:pl-3.5 sm:pr-10 sm:text-ink">
                            <option v-if="arranged" value="board" class="text-ink">Board order</option>
                            <option value="newest" class="text-ink">Newest first</option>
                            <option value="oldest" class="text-ink">Oldest first</option>
                            <option value="az" class="text-ink">A–Z</option>
                        </select>
                        <svg aria-hidden="true" class="pointer-events-none absolute left-1/2 top-1/2 size-5 -translate-x-1/2 -translate-y-1/2 sm:hidden"
                             :class="localSort === (arranged ? 'board' : 'newest') ? 'text-muted' : 'text-neon'"
                             viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"
                             stroke-linecap="round" stroke-linejoin="round">
                            <path d="M6.5 4v12M3.5 13l3 3 3-3M13.5 16V4M10.5 7l3-3 3 3" />
                        </svg>
                        <svg aria-hidden="true" class="pointer-events-none absolute right-3.5 top-1/2 hidden size-4 -translate-y-1/2 text-muted sm:block" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M6 8l4 4 4-4" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                </div>
                <nav v-if="filledSections.length > 1" aria-label="Jump to a section" class="mt-2 flex flex-wrap gap-1.5">
                    <button v-for="key in filledSections" :key="key" type="button" @click="jumpTo(key)"
                            class="op-pill op-press inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-full border border-sky bg-surface px-3.5 text-[13px] font-semibold text-ink transition hover:bg-sky/40 sm:min-h-9">
                        {{ sections[key] }}
                        <span class="font-normal tabular-nums text-muted">{{ materialsBySection[key].length }}</span>
                    </button>
                </nav>
            </div>

            <p v-if="isFiltered && materials.length === 0"
               class="op-card px-6 py-8 text-center text-[14px] text-muted">
                No files match "<span class="font-semibold text-ink">{{ localSearch }}</span>".
            </p>

            <div v-if="resultCount === 0 && !isFiltered && !uploadOpen"
                 class="op-card px-6 py-14 text-center">
                <p class="text-[16px] font-semibold tracking-tight text-ink">No files yet</p>
                <p v-if="canUpload" class="mx-auto mt-1.5 max-w-sm text-[14px] leading-relaxed text-muted">
                    Be the first to add notes, slides, or past papers for
                    <span class="font-semibold text-ink">{{ course.code }}</span>.
                </p>
                <p v-else class="mx-auto mt-1.5 max-w-sm text-[14px] leading-relaxed text-muted">
                    Files for <span class="font-semibold text-ink">{{ course.code }}</span> are added by the board's owner. Check back soon.
                </p>
                <button v-if="canUpload" type="button" @click="setUploadOpen(true, $event)"
                        class="op-press mt-5 inline-flex min-h-11 cursor-pointer items-center gap-1 rounded-full bg-neon px-5 text-[14px] font-semibold text-white">
                    <span class="text-lg leading-none">+</span> Add the first file
                </button>
            </div>

            <div v-if="isOwner && selecting"
                 :class="resultCount > 6 ? 'sm:top-18' : 'sm:top-2'"
                 class="sticky top-2 z-20 mb-4 flex flex-col gap-2 rounded-xl border border-sky bg-surface px-4 py-2.5 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:gap-3">
                <label class="flex min-h-11 cursor-pointer items-center gap-3 sm:min-h-0">
                    <input type="checkbox"
                           :checked="allSelected"
                           :indeterminate="selectedCount > 0 && !allSelected"
                           @change="toggleSelectAll"
                           class="size-4 shrink-0 cursor-pointer accent-teal">
                    <span class="text-xs font-medium text-muted">
                        {{ selectedCount }} {{ selectedCount === 1 ? 'file' : 'files' }} selected
                    </span>
                </label>
                <div class="flex items-center gap-4">
                    <button type="button" @click="stopSelecting"
                            class="op-press inline-flex min-h-11 cursor-pointer items-center text-[13px] font-medium text-muted hover:text-ink sm:min-h-0">
                        Cancel
                    </button>
                    <button type="button" @click="askBulkDelete" :disabled="bulkForm.processing || selectedCount === 0"
                            class="btn-danger op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[13px] font-semibold disabled:opacity-60 sm:min-h-0 sm:py-1.5">
                        <template v-if="selectedCount === 0">Delete</template>
                        <template v-else>Delete {{ selectedCount === 1 ? '1 file' : selectedCount + ' files' }}</template>
                    </button>
                </div>
            </div>

            <div v-if="reordering"
                 :class="resultCount > 6 ? 'sm:top-18' : 'sm:top-2'"
                 class="sticky top-2 z-20 mb-4 flex items-center justify-between gap-3 rounded-xl border border-sky bg-surface px-4 py-2.5 shadow-sm">
                <p class="text-[13px] text-muted">
                    Use the arrows<span class="hidden sm:inline"> or drag</span> to put files in order. Saved as you go.<template v-if="anyPinned"> Pinned files stay on top.</template>
                </p>
                <button type="button" @click="reordering = false"
                        class="op-press inline-flex min-h-11 shrink-0 cursor-pointer items-center rounded-full bg-neon px-4 text-[13px] font-semibold text-white sm:min-h-0 sm:py-1.5">
                    Done
                </button>
            </div>

            <template v-for="(label, key) in sections" :key="key">
                <template v-if="materialsBySection[key]?.length > 0">
                    <section :id="'sec-' + key" tabindex="-1" class="op-card op-compact mb-4 scroll-mt-4 outline-none sm:scroll-mt-36">
                        <div class="flex min-h-11 items-center justify-between gap-3 px-[0.85rem] pt-0.5 sm:min-h-0 sm:px-5 sm:pb-1 sm:pt-3">
                            <h2 class="text-[14px] font-semibold text-ink">
                                {{ label }} <span class="font-normal text-muted">· {{ sectionCounts[key] ?? 0 }}</span>
                            </h2>
                            <a v-if="sectionCounts[key] > 1" :href="sectionZipUrl(key)"
                               class="op-press inline-flex min-h-11 shrink-0 items-center gap-1 text-[12px] font-semibold text-muted transition hover:text-ink sm:min-h-0">
                                <svg aria-hidden="true" class="size-3.5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M10 3v9m0 0 3.5-3.5M10 12 6.5 8.5M4 15h12" />
                                </svg>
                                <span>Download all<span class="sr-only"> {{ label }}, {{ sectionCounts[key] }} files</span></span>
                            </a>
                        </div>
                        <div v-for="(material, idx) in visibleMaterials(key)" :key="material.id" :data-material="material.id"
                             :draggable="reordering && !material.pinned"
                             @dragstart="reordering && onFileDragStart($event, key, material)"
                             @dragover="reordering && onFileDragOver($event, key, material)"
                             @drop="reordering && $event.preventDefault()"
                             @dragend="reordering && onFileDragEnd()"
                             class="op-row flex items-center justify-between gap-2 last:rounded-b-[var(--op-radius)] sm:gap-3"
                             :class="isSelected(material.id) ? 'bg-teal/5' : ''">
                            <div class="flex min-w-0 items-start gap-2.5 sm:gap-3">
                                <div v-if="reordering" class="-my-1 flex w-9 shrink-0 flex-col items-center sm:w-6">
                                    <template v-if="!material.pinned && arrangement[key].length - pinnedLead(key) > 1">
                                        <button type="button" data-move="-1" @click="moveFile(key, idx, -1)"
                                                :disabled="idx <= pinnedLead(key)" :aria-label="`Move ${material.displayName} up`"
                                                class="flex h-11 w-9 items-center justify-center rounded-full text-muted transition enabled:cursor-pointer enabled:hover:bg-sky/40 enabled:hover:text-neon disabled:opacity-30 sm:size-6">
                                            <svg aria-hidden="true" class="size-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10l4-4 4 4" /></svg>
                                        </button>
                                        <svg aria-hidden="true" class="my-0.5 hidden size-3.5 cursor-grab text-muted/40 active:cursor-grabbing sm:block" viewBox="0 0 16 16" fill="currentColor">
                                            <rect x="4" y="3" width="2" height="2" rx="1" /><rect x="10" y="3" width="2" height="2" rx="1" />
                                            <rect x="4" y="7" width="2" height="2" rx="1" /><rect x="10" y="7" width="2" height="2" rx="1" />
                                        </svg>
                                        <button type="button" data-move="1" @click="moveFile(key, idx, 1)"
                                                :disabled="idx === arrangement[key].length - 1" :aria-label="`Move ${material.displayName} down`"
                                                class="flex h-11 w-9 items-center justify-center rounded-full text-muted transition enabled:cursor-pointer enabled:hover:bg-sky/40 enabled:hover:text-neon disabled:opacity-30 sm:size-6">
                                            <svg aria-hidden="true" class="size-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6l4 4 4-4" /></svg>
                                        </button>
                                    </template>
                                </div>
                                <label v-if="isOwner && selecting"
                                       class="-my-2 flex h-11 w-9 shrink-0 cursor-pointer items-center justify-center sm:my-0 sm:mt-1 sm:size-4">
                                    <input type="checkbox"
                                           :checked="isSelected(material.id)"
                                           @change="toggleSelect(material.id)"
                                           :aria-label="`Select ${material.displayName} to delete`"
                                           title="Select to delete"
                                           class="size-4 shrink-0 cursor-pointer accent-teal">
                                </label>
                                <span class="mt-[3px] hidden w-9 shrink-0 rounded-[5px] bg-sky/40 py-px text-center text-[9px] font-semibold uppercase leading-4 tracking-wide text-muted sm:inline-block"
                                      :title="material.fileTypeLabel + ' file'">
                                    {{ material.fileTypeLabel }}
                                </span>
                                <div class="min-w-0">
                                    <div class="flex min-w-0 items-start gap-1.5">
                                    <svg v-if="material.pinned" role="img" aria-label="Pinned" class="mt-[3px] size-4 shrink-0 text-amber-600" viewBox="0 0 20 20" fill="currentColor"><title>Pinned to the top</title><path d="M12.6 2.3a1 1 0 0 1 1.4 0l3.7 3.7a1 1 0 0 1 0 1.4l-1.2 1.2a1 1 0 0 1-1.1.2l-2.6 2.6.4 3.2a1 1 0 0 1-.3.8l-.9.9a1 1 0 0 1-1.4 0L7.4 13.1l-3.7 3.7a.75.75 0 0 1-1.1-1.1l3.7-3.7-3.2-3.2a1 1 0 0 1 0-1.4l.9-.9a1 1 0 0 1 .8-.3l3.2.4 2.6-2.6a1 1 0 0 1 .2-1.1z"/></svg>
                                    <div class="min-w-0 flex-1">
                                    <a v-if="material.preview_url" :href="material.preview_url"
                                       target="_blank" rel="noopener"
                                       :title="`Preview ${material.displayName} (opens in a new tab)`"
                                       class="line-clamp-3 wrap-anywhere text-[15px] font-semibold text-ink decoration-muted/60 underline-offset-4 hover:underline"><template v-for="(part, i) in wrapPoints(splitEnd(material.displayName)[0])" :key="i"><wbr v-if="i > 0">{{ part }}</template><span class="whitespace-nowrap">{{ splitEnd(material.displayName)[1] }}<svg aria-hidden="true" class="ml-1 inline size-3.5 align-[-2px] text-muted" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M8 5H5v10h10v-3M12 4h4v4M16 4l-7 7" />
                                        </svg></span></a>
                                    <a v-else-if="material.download_url" :href="material.download_url"
                                       class="line-clamp-2 wrap-anywhere text-[15px] font-semibold text-ink decoration-muted/60 underline-offset-4 hover:underline sm:block sm:truncate"><template v-for="(part, i) in wrapPoints(material.displayName)" :key="i"><wbr v-if="i > 0">{{ part }}</template></a>
                                    <span v-else class="block truncate text-[15px] font-semibold text-ink">
                                        {{ material.displayName }}
                                    </span>
                                    </div>
                                    </div>
                                    <div class="mt-0.5 flex min-w-0 items-center gap-1 text-[12px] text-muted">
                                        <span v-if="material.is_new" class="shrink-0 rounded-full badge-new px-1.5 py-px text-[10px] font-bold uppercase tracking-[0.06em] text-neon">New</span>
                                        <!-- A long name gives way first; the type and size stay readable. -->
                                        <span v-if="material.uploader_name" class="min-w-0 truncate">{{ material.uploader_name }}</span>
                                        <span class="shrink-0"><template v-if="material.uploader_name">· </template>{{ material.created_at_human }}<template v-if="material.file_size"> · <span class="sm:hidden">{{ material.fileTypeLabel }}&nbsp;</span>{{ fileSize(material.file_size) }}</template></span>
                                        <button v-if="isOwner && !selecting && !reordering && !material.title" type="button" @click.stop="openEdit(material)"
                                                class="shrink-0 cursor-pointer font-semibold text-neon hover:underline"
                                                title="Still named by its file. Give it a name the class will recognise.">· Rename</button>
                                    </div>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-1">
                                <details v-if="isOwner && !selecting && !reordering" class="op-menu relative">
                                    <summary :aria-label="`More actions for ${material.displayName}`" title="More"
                                             class="flex size-10 shrink-0 cursor-pointer list-none items-center justify-center rounded-full text-muted transition hover:bg-sky/40 hover:text-ink marker:hidden sm:size-9">
                                        <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="currentColor"><circle cx="4" cy="10" r="1.6"/><circle cx="10" cy="10" r="1.6"/><circle cx="16" cy="10" r="1.6"/></svg>
                                    </summary>
                                    <div class="absolute right-full top-1/2 z-20 mr-1 w-48 -translate-y-1/2 rounded-xl bg-surface p-1 text-left shadow-xl ring-1 ring-sky">
                                        <button type="button"
                                                @click="$event.target.closest('details')?.removeAttribute('open'); openEdit(material)"
                                                class="block min-h-11 w-full cursor-pointer rounded-lg px-3 py-2 text-left text-[13px] font-semibold text-ink hover:bg-sky/40 sm:min-h-0">
                                            Edit name or section
                                        </button>
                                        <button v-if="!material.pinned && sectionPinsFull(material.section)" type="button"
                                                aria-disabled="true" :aria-describedby="`pinfull-${material.id}`"
                                                class="block min-h-11 w-full cursor-not-allowed rounded-lg px-3 py-2 text-left sm:min-h-0">
                                            <span class="block text-[13px] font-semibold text-muted">Pin to top</span>
                                            <span :id="`pinfull-${material.id}`" class="block text-[11px] text-muted">{{ maxPinned }} already pinned in {{ sections[material.section] }}. Unpin one first.</span>
                                        </button>
                                        <button v-else type="button"
                                                @click="$event.target.closest('details')?.removeAttribute('open'); togglePin(material)"
                                                class="block min-h-11 w-full cursor-pointer rounded-lg px-3 py-2 text-left text-[13px] font-semibold text-ink hover:bg-sky/40 sm:min-h-0">
                                            {{ material.pinned ? 'Unpin' : 'Pin to top' }}
                                        </button>
                                        <div>
                                            <button type="button"
                                                    @click="$event.target.closest('details')?.removeAttribute('open'); askDeleteFile(material)"
                                                    class="block min-h-11 w-full cursor-pointer rounded-lg px-3 py-2 text-left text-[13px] font-semibold text-danger hover:bg-danger/10 sm:min-h-0">
                                                Delete this file
                                            </button>
                                        </div>
                                    </div>
                                </details>
                                <details v-if="!isOwner && !selecting" class="op-menu relative">
                                    <summary :aria-label="`More actions for ${material.displayName}`" title="More"
                                             class="flex size-10 shrink-0 cursor-pointer list-none items-center justify-center rounded-full text-muted transition hover:bg-sky/40 hover:text-ink marker:hidden sm:size-9">
                                        <svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="currentColor"><circle cx="4" cy="10" r="1.6"/><circle cx="10" cy="10" r="1.6"/><circle cx="16" cy="10" r="1.6"/></svg>
                                    </summary>
                                    <div class="absolute right-full top-1/2 z-20 mr-1 w-44 -translate-y-1/2 rounded-xl bg-surface p-1 text-left shadow-xl ring-1 ring-sky">
                                        <!-- Only on a file this browser uploaded: the server sends a delete_url for nothing else. -->
                                        <button v-if="material.delete_url" type="button"
                                                @click="$event.target.closest('details')?.removeAttribute('open'); askDeleteFile(material)"
                                                class="block min-h-11 w-full cursor-pointer rounded-lg px-3 py-2 text-left text-[13px] font-semibold text-danger hover:bg-danger/10 sm:min-h-0">
                                            Delete this file
                                        </button>
                                        <button type="button"
                                                @click="$event.target.closest('details')?.removeAttribute('open'); openReport(material)"
                                                class="block min-h-11 w-full cursor-pointer rounded-lg px-3 py-2 text-left text-[13px] font-semibold text-danger hover:bg-danger/10 sm:min-h-0">
                                            Report this file
                                        </button>
                                    </div>
                                </details>
                                <a v-if="!selecting && !reordering && material.download_url" :href="material.download_url"
                                   :aria-label="`Download ${material.displayName}`" title="Download"
                                   class="op-soft op-press flex size-10 items-center justify-center gap-1.5 rounded-full text-ink transition sm:h-auto sm:w-auto sm:px-3.5 sm:py-2">
                                    <svg aria-hidden="true" class="size-4 sm:hidden" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M10 3v9m0 0 3.5-3.5M10 12 6.5 8.5M4 15h12" />
                                    </svg>
                                    <span class="hidden text-[13px] font-semibold sm:inline">Download</span>
                                </a>
                            </div>
                        </div>
                        <button v-if="visibleMaterials(key).length < materialsBySection[key].length" type="button" @click="showAll(key)"
                                class="op-press mx-2 mb-2 flex min-h-11 w-[calc(100%-16px)] cursor-pointer items-center justify-center rounded-[calc(var(--op-radius)-8px)] text-[13px] font-semibold text-neon transition hover:bg-sky/30">
                            Show all {{ materialsBySection[key].length }}
                        </button>
                    </section>
                </template>
            </template>

            <PopUp>
            <div v-if="reportTarget" ref="modalRef" tabindex="-1" @keydown="trapTab"
                 class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
                 role="dialog" aria-modal="true" aria-label="Report file"
                 @keydown.escape.window="reportTarget = null">
                <div class="pop-scrim absolute inset-0 bg-black/30 backdrop-blur-sm" @click="reportTarget = null"></div>
                <div class="pop-panel relative max-h-[90vh] w-full max-w-md overflow-y-auto rounded-t-2xl bg-surface px-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-3 shadow-xl sm:rounded-2xl sm:pt-6">
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted/30 sm:hidden"></div>
                    <h2 class="text-[15px] font-bold text-ink">Report this file</h2>
                    <p class="mt-1 wrap-break-word text-[13px] text-muted">{{ reportTarget.displayName }}</p>

                    <fieldset class="mt-4 space-y-1.5">
                        <legend class="mb-1.5 text-[13px] font-semibold text-ink">Why are you reporting it?</legend>
                        <label v-for="r in REPORT_REASONS" :key="r"
                               class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-[14px] transition"
                               :class="reportReason === r ? 'border-neon bg-neon/5 text-ink' : 'border-sky/40 text-ink/90 hover:bg-sky/30'">
                            <input type="radio" name="report-reason" :value="r" v-model="reportReason"
                                   class="size-4 accent-neon">
                            {{ r }}
                        </label>
                    </fieldset>

                    <label for="reportNote" class="mt-3 block text-[13px] font-semibold text-ink">
                        {{ reportReason === 'Other' ? 'What\'s wrong with it?' : 'Add a note (optional)' }}
                    </label>
                    <textarea id="reportNote" v-model="reportNote" rows="2" :maxlength="reportNoteMax"
                              class="mt-1.5 w-full resize-none rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[14px] text-ink shadow-inner placeholder:text-muted"></textarea>
                    <p v-if="reportNote.length > 200" aria-live="polite"
                       class="mt-1 text-right text-[11px] tabular-nums"
                       :class="reportNote.length >= 280 ? 'text-danger' : 'text-muted'">
                        {{ reportNote.length }}/280
                    </p>

                    <div class="mt-4 flex items-center justify-end gap-2">
                        <button type="button" @click="reportTarget = null"
                                class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[14px] font-semibold text-muted transition hover:bg-sky/30 hover:text-ink">Cancel</button>
                        <button type="button" @click="submitReport"
                                :disabled="!reportReason || reportNeedsNote || reportSubmitting"
                                class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full bg-neon px-5 text-[14px] font-semibold text-white disabled:opacity-50">
                            {{ reportSubmitting ? 'Reporting…' : 'Report file' }}
                        </button>
                    </div>
                    <p v-if="reportNeedsNote" class="mt-2 text-[12px] text-muted">
                        Add a note so the operator knows what to look at.
                    </p>
                    <p v-if="reportReason.startsWith('Copyright')" class="mt-3 text-[12px] text-muted">
                        Your own material?
                        <a href="/lecturers" target="_blank" rel="noopener" class="font-semibold text-neon hover:underline">What we do for lecturers<span class="sr-only"> (opens in a new tab)</span></a>
                    </p>
                    <p class="mt-3 text-[11px] text-muted">Goes to the site operator for review. Files aren't removed automatically.</p>
                </div>
            </div>
            </PopUp>

            <PopUp>
            <div v-if="editTarget" ref="modalRef" tabindex="-1" @keydown="trapTab"
                 class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
                 role="dialog" aria-modal="true" aria-labelledby="editTitle"
                 @keydown.escape.window="editTarget = null">
                <div class="pop-scrim absolute inset-0 bg-black/30 backdrop-blur-sm" @click="editTarget = null"></div>
                <form @submit.prevent="submitEdit"
                      class="pop-panel relative max-h-[90vh] w-full max-w-md overflow-y-auto rounded-t-2xl bg-surface px-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-3 shadow-xl sm:rounded-2xl sm:pt-6">
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted/30 sm:hidden"></div>
                    <h2 id="editTitle" class="text-[15px] font-bold text-ink">Edit file</h2>

                    <fieldset class="mt-4">
                        <legend class="mb-1.5 text-[13px] font-semibold text-ink">Section</legend>
                        <div class="flex flex-wrap gap-1.5">
                            <label v-for="(label, key) in sections" :key="key"
                                   class="op-pill op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[13px] font-semibold transition sm:min-h-9"
                                   :class="editSection === key ? 'op-choice-on text-neon' : 'text-ink'">
                                <input type="radio" name="esection" :value="key" v-model="editSection" class="sr-only">
                                {{ label }}
                            </label>
                        </div>
                    </fieldset>
                    <p v-if="editUnpins" class="mt-2 text-[12px] text-muted">
                        {{ sections[editSection] }} already has {{ maxPinned }} pinned, so this file will be unpinned.
                    </p>

                    <label for="editName" class="mt-4 mb-1.5 block text-[13px] font-semibold text-ink">Name</label>
                    <input id="editName" type="text" v-model="editName" maxlength="120"
                           :placeholder="editTarget.original_filename"
                           :aria-invalid="!!errors.name" aria-describedby="editNameHint"
                           class="w-full rounded-xl border border-sky bg-base px-3.5 py-2.5 text-[15px] text-ink shadow-inner placeholder:text-muted">
                    <span v-if="errors.name" role="alert" class="mt-1.5 block text-[13px] text-danger">{{ errors.name[0] }}</span>
                    <p id="editNameHint" class="mt-1.5 wrap-break-word text-[12px] text-muted">Leave it empty to use the original name, {{ editTarget.original_filename }}.</p>

                    <div class="mt-5 flex items-center justify-end gap-2">
                        <button type="button" @click="editTarget = null"
                                class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[14px] font-semibold text-muted transition hover:bg-sky/30 hover:text-ink">Cancel</button>
                        <button type="submit" :disabled="!editChanged || editSaving"
                                class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full bg-neon px-5 text-[14px] font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">
                            {{ editSaving ? 'Saving…' : 'Save' }}
                        </button>
                    </div>
                </form>
            </div>
            </PopUp>

            <PopUp>
            <div v-if="confirmingUndo" ref="modalRef" tabindex="-1" @keydown="trapTab"
                 class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
                 role="dialog" aria-modal="true" aria-label="Undo upload"
                 @keydown.escape.window="confirmingUndo = false">
                <div class="pop-scrim absolute inset-0 bg-black/30 backdrop-blur-sm" @click="confirmingUndo = false"></div>
                <div class="pop-panel relative w-full max-w-md rounded-t-2xl bg-surface px-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-3 shadow-xl sm:rounded-2xl sm:pt-6">
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted/30 sm:hidden"></div>
                    <h2 class="text-[15px] font-bold text-ink">Undo this upload?</h2>
                    <p class="mt-1 text-[13px] text-muted">{{ undo.undoBatch ? `All ${undo.undoBatch.tokens.length} files` : 'The file' }} will be removed from the board. This can't be undone.</p>

                    <div class="mt-4 flex items-center justify-end gap-2">
                        <button type="button" @click="confirmingUndo = false"
                                class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[14px] font-semibold text-muted transition hover:bg-sky/30 hover:text-ink">Cancel</button>
                        <button type="button" @click="submitUndo"
                                class="op-press btn-danger inline-flex min-h-11 cursor-pointer items-center rounded-full px-5 text-[14px] font-semibold">
                            Undo upload
                        </button>
                    </div>
                </div>
            </div>
            </PopUp>

            <PopUp>
            <div v-if="deleteTarget" ref="modalRef" tabindex="-1" @keydown="trapTab"
                 class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
                 role="dialog" aria-modal="true" aria-label="Confirm removal"
                 @keydown.escape.window="deleteTarget = null">
                <div class="pop-scrim absolute inset-0 bg-black/30 backdrop-blur-sm" @click="deleteTarget = null"></div>
                <div class="pop-panel relative w-full max-w-md rounded-t-2xl bg-surface px-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-3 shadow-xl sm:rounded-2xl sm:pt-6">
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted/30 sm:hidden"></div>
                    <h2 class="text-[15px] font-bold text-ink">{{ deleteTarget.title }}</h2>
                    <p v-if="deleteTarget.label" class="mt-1 text-[13px] text-muted">{{ deleteTarget.label }}</p>
                    <p class="mt-3 text-[13px] leading-relaxed text-ink/80">
                        {{ deleteTarget.detail }} This can't be undone.
                    </p>

                    <div class="mt-4 flex items-center justify-end gap-2">
                        <button type="button" @click="deleteTarget = null"
                                class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[14px] font-semibold text-muted transition hover:bg-sky/30 hover:text-ink">Cancel</button>
                        <button type="button" @click="runDelete"
                                class="btn-danger op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-5 text-[14px] font-semibold">
                            Remove
                        </button>
                    </div>
                </div>
            </div>
            </PopUp>
        </div>
        <FlashNotice :below-sticky-bar="resultCount > 6" />
    </AppLayout>
</template>
