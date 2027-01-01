<script setup>
import { computed, ref, watch, nextTick, onBeforeUnmount, onMounted } from 'vue'
import { Head, Link, useForm, usePage, router } from '@inertiajs/vue3'
import AppLayout from '@/components/AppLayout.vue'
import PopUp from '@/components/PopUp.vue'
import FlashNotice from '@/components/FlashNotice.vue'
import { shrinkImage } from '@/components/shrinkImage.js'
import { useSecretFlash } from '@/components/secretFlash'
import { useFabVisibility } from '@/components/fabVisibility.js'
import Icon from '@/components/Icon.vue'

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

const uploadReceipt = ref(null)
const courseHeading = ref(null)
// Closing takes the receipt out of the flash, so a later notice can't bring it back.
function closeReceipt() {
    router.replaceProp('flash', (f) => ({ ...f, uploaded: null, notice: null }))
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
const whatsNew = computed(() => flash.value.addedName
    ? `New in ${props.course.code}: ${flash.value.addedName}`
    : flash.value.addedCount > 1
        ? `${flash.value.addedCount} new files in ${props.course.code}`
        : `New in ${props.course.code}`)
const whatsAppUrl = computed(() => 'https://wa.me/?text=' + encodeURIComponent(
    `${whatsNew.value}\n\nOpen it here, no account needed:\n${courseUrl.value}`))
// Telegram places the link itself, so the words can't lead into it.
const telegramUrl = computed(() => 'https://t.me/share/url?url=' + encodeURIComponent(courseUrl.value)
    + '&text=' + encodeURIComponent(`${whatsNew.value}\nNo account needed.`))

const highlightedFileId = ref(null)
let highlightTimer = null

function shareFile(material) {
    const url = `${courseUrl.value}#file-${material.id}`
    const touch = window.matchMedia?.('(pointer: coarse)').matches
    if (touch && navigator.share) {
        navigator.share({
            title: `${material.displayName} · ${props.course.code}`,
            text: `${material.displayName} (${props.course.code})`,
            url,
        }).catch(() => {})
        return
    }
    window.copyText(url).then(() => showNotice('File link copied.')).catch(() => {})
}

function showNotice(text) {
    router.replaceProp('flash', (f) => ({ ...f, notice: text }))
}

function focusFileFromHash() {
    const match = window.location.hash.match(/^#file-(\d+)$/)
    if (!match) return
    const id = Number(match[1])
    const target = props.materials.find((m) => m.id === id)
    if (!target) {
        // A search can hide a file that is still here.
        if (!isFiltered.value) showNotice('That file is no longer here.')
        return
    }
    expanded.value.add(target.section)
    highlightedFileId.value = id
    clearTimeout(highlightTimer)
    highlightTimer = setTimeout(() => { highlightedFileId.value = null }, 3500)
    // Inertia scrolls to the row's id too, on load. The row's scroll margin puts
    // it mid-screen whichever of the two comes last.
    nextTick(() => {
        const el = document.getElementById('file-' + id)
        if (!el) return
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches
        el.scrollIntoView({ block: 'start', behavior: reduce ? 'auto' : 'smooth' })
    })
}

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

// A long section shows its first rows and a "Show all"; a search shows
// everything. Phones fold sooner, so every section is within a screen or two.
const phoneQuery = window.matchMedia('(max-width: 639.98px)')
const isPhone = ref(phoneQuery.matches)
const onPhoneChange = (e) => { isPhone.value = e.matches }
phoneQuery.addEventListener('change', onPhoneChange)
onBeforeUnmount(() => phoneQuery.removeEventListener('change', onPhoneChange))

// Side by side once there's room and more than one section to show. Counted on
// the whole course, so the page doesn't change shape while someone searches.
const wideQuery = window.matchMedia('(min-width: 1024px)')
const isWide = ref(wideQuery.matches)
const onWideChange = (e) => { isWide.value = e.matches }
wideQuery.addEventListener('change', onWideChange)
onBeforeUnmount(() => wideQuery.removeEventListener('change', onWideChange))
// The owner gets every section, empty ones too: a file has to have somewhere to be dragged.
const columnCount = computed(() => Object.keys(props.sections)
    .filter((key) => props.isOwner || props.sectionCounts[key] > 0).length)
const columns = computed(() => isWide.value && props.resultCount > 0 && columnCount.value > 1)

const fold = computed(() => {
    if (isPhone.value) return { rows: 5, over: 7 }
    // A column scrolls on its own, so there's nothing to fold.
    return columns.value ? { rows: Infinity, over: Infinity } : { rows: 15, over: 20 }
})
const expanded = ref(new Set())

function visibleMaterials(key) {
    if (reordering.value || savingOrder.value > 0) return arrangement.value[key] ?? []
    const all = materialsBySection.value[key]
    if (all.length <= fold.value.over || expanded.value.has(key) || isFiltered.value) {
        return all
    }
    return all.slice(0, fold.value.rows)
}

function showAll(key) {
    const next = materialsBySection.value[key][fold.value.rows]
    expanded.value.add(key)
    nextTick(() => document.querySelector(`[data-material="${next?.id}"] :is(a, input)`)?.focus())
}

// Jump buttons: reach Past papers without scrolling past every note.
const filledSections = computed(() =>
    Object.keys(props.sections).filter((key) => materialsBySection.value[key]?.length > 0))

function jumpTo(key) {
    const el = document.getElementById('sec-' + key)
    if (!el) return
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    jumpedTo = key
    currentSection.value = key
    el.scrollIntoView({ block: 'start', behavior: reduce ? 'auto' : 'smooth' })
    el.focus({ preventScroll: true })
}

// The jump button of the section being read is marked. A tapped one stays
// marked until the reader scrolls: a short last section can't reach the top.
const toolbar = ref(null)
const showJumps = computed(() => props.resultCount > 6 && filledSections.value.length > 1 && !columns.value)
const currentSection = ref(null)
let jumpedTo = null
let sectionCheckQueued = false

function checkSection() {
    sectionCheckQueued = false
    if (!showJumps.value || !toolbar.value) return
    const keys = filledSections.value
    if (jumpedTo && keys.includes(jumpedTo)) {
        currentSection.value = jumpedTo
        return
    }
    const atEnd = window.scrollY > 0
        && window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 8
    const line = toolbar.value.getBoundingClientRect().bottom + 40
    const passed = keys.filter((key) => document.getElementById('sec-' + key)?.getBoundingClientRect().top <= line)
    currentSection.value = atEnd ? keys.at(-1) : (passed.at(-1) ?? keys[0])
}
function queueSectionCheck() {
    if (sectionCheckQueued) return
    sectionCheckQueued = true
    requestAnimationFrame(checkSection)
}
function forgetJump() { jumpedTo = null }
const readerInput = ['wheel', 'touchmove', 'pointerdown', 'keydown']

onMounted(() => {
    checkSection()
    window.addEventListener('scroll', queueSectionCheck, { passive: true })
    readerInput.forEach((name) => window.addEventListener(name, forgetJump, { passive: true, capture: true }))
})
onBeforeUnmount(() => {
    window.removeEventListener('scroll', queueSectionCheck)
    readerInput.forEach((name) => window.removeEventListener(name, forgetJump, { capture: true }))
})
watch([filledSections, columns], () => nextTick(checkSection))

// On a phone the search scrolls away above the pinned jump buttons. Reached
// from the keyboard there, it would be typed into unseen.
function showSearch(event) {
    if (event.target.getBoundingClientRect().top < 0) window.scrollTo({ top: 0 })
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

// The build rewrites CSS :dir(rtl) into a check on the page's language, so it can't be used for this.
function startsRtl(name) {
    return /^\P{L}*[\p{Script=Arabic}\p{Script=Hebrew}\p{Script=Syriac}\p{Script=Thaana}\p{Script=Nko}]/u.test(name)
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
    focusFileFromHash()
}
onMounted(() => {
    focusFileFromHash()
    window.addEventListener('hashchange', openOnHash)
})
onBeforeUnmount(() => {
    clearTimeout(highlightTimer)
    window.removeEventListener('hashchange', openOnHash)
})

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

// Picking swaps the bar and the rows' buttons, so everything above the reader
// changes height. Hold what they were looking at where it was, clear of the bar.
// Done by hand, as not every browser does it; the ones that do are told not to.
async function keepPlace(anchor, change) {
    if (!anchor || columns.value) return change()
    const root = document.documentElement
    const before = anchor.getBoundingClientRect().top
    root.style.overflowAnchor = 'none'
    change()
    await nextTick()
    if (anchor.isConnected) {
        const bar = toolbar.value?.getBoundingClientRect().bottom ?? 0
        const goal = Math.max(before, bar + 12)
        window.scrollBy({ top: anchor.getBoundingClientRect().top - goal, behavior: 'instant' })
    }
    requestAnimationFrame(() => requestAnimationFrame(() => { root.style.overflowAnchor = '' }))
}

function stopSelecting() {
    const bar = toolbar.value?.getBoundingClientRect().bottom ?? 0
    const topRow = [...document.querySelectorAll('[data-material]')].find((row) => row.getBoundingClientRect().top >= bar)
    keepPlace(topRow, () => {
        selected.value = []
        selecting.value = false
    })
}
const selectedCount = computed(() => selected.value.length)
const allSelected = computed(() => selectedCount.value > 0 && selectedCount.value === props.materials.length)

// A set, as every row asks and a course can hold 2,000 files.
const selectedSet = computed(() => new Set(selected.value))
function isSelected(id) {
    return selectedSet.value.has(id)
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

// The whole row ticks its file; the tick box already does so itself.
function onRowClick(e, id) {
    if (!e.target.closest('label')) toggleSelect(id)
}

const selectedIn = (key) => materialsBySection.value[key].filter(m => isSelected(m.id)).length
function toggleSelectSection(key) {
    const ids = materialsBySection.value[key].map(m => m.id)
    selected.value = selectedIn(key) === ids.length
        ? selected.value.filter(id => !ids.includes(id))
        : [...new Set([...selected.value, ...ids])]
}

// The button that was pressed is gone, so focus goes to that section's tick
// box, or from the toolbar's button to the one for every file.
// Only that section opens in full: opening them all pushed it off the screen.
function startSelecting(key = null) {
    keepPlace(key && document.getElementById('sec-' + key), () => {
        if (key) expanded.value.add(key)
        selecting.value = true
    })
    nextTick(() => document.querySelector(key ? `#sec-${key} input[type=checkbox]` : '#select-all')?.focus({ preventScroll: true }))
}
// Side by side, one Select beside the sort does for every column.
const selectInToolbar = computed(() => columns.value && props.resultCount > 6)

// A column clips what sticks out of it, so there an open menu is placed on the
// window instead, and shuts when anything moves its row from under it.
function placeMenu(e) {
    const details = e.target
    const menu = details.lastElementChild
    menu.removeAttribute('style')
    if (!details.open || !columns.value) return
    const at = details.getBoundingClientRect()
    const half = menu.offsetHeight / 2 + 8
    menu.style.position = 'fixed'
    menu.style.right = `${document.documentElement.clientWidth - at.left}px`
    menu.style.top = `${Math.min(Math.max(at.top + at.height / 2, half), window.innerHeight - half)}px`
}
function closeMenus() {
    document.querySelectorAll('[data-columns] details.op-menu[open]').forEach((menu) => menu.removeAttribute('open'))
}
// Capture hears the columns' own scrolling as well as the page's.
onMounted(() => {
    window.addEventListener('scroll', closeMenus, { passive: true, capture: true })
    window.addEventListener('resize', closeMenus)
})
onBeforeUnmount(() => {
    window.removeEventListener('scroll', closeMenus, { capture: true })
    window.removeEventListener('resize', closeMenus)
})

// Matches Material::MAX_SELECTED_DOWNLOAD.
const MAX_SELECTED_DOWNLOAD = 500
// One file comes as itself, several as a zip.
const selectedUrl = computed(() => {
    if (selectedCount.value === 0 || selectedCount.value > MAX_SELECTED_DOWNLOAD) return null
    if (selectedCount.value === 1) return props.materials.find(m => m.id === selected.value[0])?.download_url ?? null
    return '/' + props.workspace.slug + '/c/' + props.course.slug + '/download-selected?ids=' + selected.value.join('-')
})

// Only sections that would change something.
const moveTargets = computed(() => Object.keys(props.sections)
    .filter((key) => selectedCount.value > selectedIn(key)))
const moving = ref(false)
function moveFiles(ids, key, order = null) {
    if (moving.value) return
    moving.value = true
    router.post('/' + props.workspace.slug + '/c/' + props.course.slug + '/materials/move', { section: key, ids, ...(order && { order }) }, {
        preserveScroll: true,
        onSuccess: () => stopSelecting(),
        onFinish: () => { moving.value = false },
    })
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

// Side by side, a drag shows a line where the file would land, in its own
// section or another. Stacked, only reordering drags, and rows move as it goes.
let dragFrom = null
function onFileDragStart(e, key, material) {
    // A link inside the row can be dragged by anyone, and that starts here too.
    if (!canCarry.value && !reordering.value) return
    e.dataTransfer.effectAllowed = 'move'
    if (canCarry.value) carried.value = material
    else dragFrom = { key, id: material.id, order: idsIn(key) }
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
    dropCarried()
    if (from && idsIn(from.key) !== from.order) saveArrangement(from.key)
}

// Until every save is back, the list keeps the order being saved: tapping
// Done mid-save would otherwise show the last saved order, then jump.
const savingOrder = ref(0)

// Side by side, the owner drags a file to another section. "Move to" does the
// same without a mouse.
const canCarry = computed(() => columns.value && props.isOwner && !selecting.value)
const carried = ref(null)
const carriedOver = ref(null)
// Where among that section's rows it would land; null when it can't be chosen.
const dropAt = ref(null)
function dropSpot(e, key) {
    if (!canReorder.value || carried.value.pinned) return null
    const rows = [...e.currentTarget.querySelectorAll('[data-material]')]
    const below = rows.findIndex((row) => {
        const box = row.getBoundingClientRect()
        return e.clientY < box.top + box.height / 2
    })
    return Math.max(below === -1 ? rows.length : below, pinnedLead(key))
}
function onCarryOver(e, key) {
    if (!carried.value || moving.value) return
    e.preventDefault()
    e.dataTransfer.dropEffect = 'move'
    const spot = dropSpot(e, key)
    // Its own section only takes it at a new spot, so don't light up for less.
    if (carried.value.section === key && spot === null) return
    carriedOver.value = key
    dropAt.value = spot
}
// Also fires on the way from one row to the next, so ask where the pointer is.
function onCarryLeave(e) {
    const box = e.currentTarget.getBoundingClientRect()
    const inside = e.clientX > box.left && e.clientX < box.right && e.clientY > box.top && e.clientY < box.bottom
    if (inside) return
    carriedOver.value = null
    dropAt.value = null
}
function onCarryDrop(e, key) {
    if (!carried.value) return
    e.preventDefault()
    const { id, section, pinned } = carried.value
    const spot = dropAt.value
    const over = carriedOver.value
    dropCarried()
    if (section === key) {
        if (spot === null) return showNotice(whyNoOrder(pinned))
        const from = arrangement.value[key].findIndex(m => m.id === id)
        const to = spot > from ? spot - 1 : spot
        if (to === from) return
        placeFile(key, from, to)
        saveArrangement(key)
    } else if (over === key) {
        const order = spot === null ? null : arrangement.value[key].map(m => m.id)
        order?.splice(spot, 0, id)
        moveFiles([id], key, order)
    }
}
function whyNoOrder(pinned) {
    if (isFiltered.value) return 'Clear the search to put files in order.'
    if (!canReorder.value) return `Sort by “${props.arranged ? 'Board order' : 'Newest first'}” to put files in order.`
    return pinned ? 'Pinned files stay on top.' : ''
}
function dropCarried() {
    carried.value = null
    carriedOver.value = null
    dropAt.value = null
}
// The line between two rows where the file would land.
function dropLine(key, idx) {
    if (carriedOver.value !== key || dropAt.value === null) return ''
    if (dropAt.value === idx) return 'op-drop-before'
    return dropAt.value === idx + 1 && idx === arrangement.value[key].length - 1 ? 'op-drop-after' : ''
}

function saveArrangement(key) {
    // Before the request goes out, or the old order shows for a moment.
    savingOrder.value++
    router.post('/' + props.workspace.slug + '/c/' + props.course.slug + '/reorder', {
        section: key,
        ids: arrangement.value[key].map(m => m.id),
    }, {
        preserveScroll: true,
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
    <AppLayout :fab-space="selecting || (canUpload && !storageFull && resultCount > 0)" own-notice>
        <div class="op mx-auto flex w-full flex-1 flex-col px-5 pb-6"
             :class="!columns ? 'max-w-3xl' : (columnCount > 2 ? 'max-w-6xl' : 'max-w-5xl')">

            <header class="mb-4 flex items-center justify-between gap-4 pt-6 sm:pt-8">
                <div class="min-w-0">
                    <Link :href="courseListUrl()"
                          class="op-kicker group -mt-2 mb-0 inline-flex min-h-11 items-center gap-1.5 text-[11px] font-semibold uppercase text-muted transition hover:text-neon sm:mt-0 sm:mb-1 sm:min-h-0">
                        <Icon name="arrow-left" class="size-3.5 shrink-0 transition-transform duration-200 group-hover:-translate-x-0.5" />
                        <span dir="auto" class="truncate text-left">{{ workspace.name }}</span>
                    </Link>
                    <h1 ref="courseHeading" tabindex="-1" dir="auto" class="op-title truncate text-left text-[1.6rem] font-bold text-ink outline-none sm:text-[1.85rem]">{{ course.code }}</h1>
                    <p v-if="course.title !== course.code" dir="auto" class="mt-0.5 truncate text-left text-[16px] text-muted">{{ course.title }}</p>
                </div>
            </header>

            <div v-if="isOwner" class="mb-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                <p class="inline-flex items-center gap-1.5 text-[12px] font-medium text-muted">
                    Owner
                    <template v-if="canReorder && !selecting && !reordering">
                        <span aria-hidden="true" class="text-muted/50">&middot;</span>
                        <button type="button" @click="reordering = true"
                                class="-my-3 inline-flex min-h-11 cursor-pointer items-center px-1 font-semibold text-ink transition hover:text-neon sm:my-0 sm:min-h-0">Reorder files</button>
                    </template>
                </p>
                <!-- On a phone the bar waits until space is running out, so this keeps to one line. -->
                <div v-if="storageUsed > 0 && storagePct < 90" class="flex items-center gap-2 text-[12px]" :class="storageTone">
                    Storage
                    <div class="h-1 w-16 overflow-hidden rounded-full bg-ink/15" :class="storagePct >= 75 ? '' : 'max-sm:hidden'">
                        <div class="h-full min-w-1 rounded-full transition-all"
                             :class="storagePct >= 75 ? 'bg-neon' : 'bg-muted'"
                             :style="{ width: storagePct + '%' }"></div>
                    </div>
                    <p>{{ mbUsed }} of {{ mbCap }} MB used</p>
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

            <div v-if="flash.uploaded" ref="uploadReceipt"
                 class="op-card op-card-quiet relative mb-5 scroll-mt-4 py-3.5 pl-4 pr-12 text-sm">
                <button type="button" @click="closeReceipt" aria-label="Close"
                        class="absolute right-0.5 top-0.5 flex size-11 cursor-pointer items-center justify-center rounded-full text-muted transition hover:bg-sky/60 hover:text-ink">
                    <Icon name="x-small" class="size-4" />
                </button>
                <div class="flex items-start gap-2.5">
                    <span aria-hidden="true" class="mt-px flex size-5 shrink-0 items-center justify-center rounded-full bg-neon/15 text-neon">
                        <Icon name="check" class="size-3" />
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
                            <Icon name="plus-small" class="size-4" /> Add more files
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
                        <a :href="telegramUrl" target="_blank" rel="noopener noreferrer"
                            class="op-pill op-press inline-flex h-11 cursor-pointer items-center gap-1.5 rounded-full px-4 text-[13px] font-semibold text-ink transition sm:h-9 sm:px-3.5">
                            <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4Z"/></svg>
                            <span>Telegram</span>
                            <span class="sr-only">(opens Telegram)</span>
                        </a>
                        <button type="button" @click="shareCourse"
                            class="op-pill op-press inline-flex h-11 cursor-pointer items-center gap-1.5 rounded-full px-4 text-[13px] font-semibold text-ink transition sm:h-9 sm:px-3.5">
                            <span v-if="!shareCopied">Copy link</span>
                            <span v-else>Copied ✓</span>
                        </button>
                    </div>
                </div>
            </div>

            <section v-if="canUpload" id="add-file" class="w-full max-w-3xl scroll-mt-6" :class="storageFull ? 'mb-5' : ''">
                <div v-if="storageFull" class="rounded-2xl border border-danger/30 bg-danger/5 px-6 py-5 text-center">
                    <p class="text-[14px] font-semibold text-danger">This board is full</p>
                    <p class="mt-1 text-[13px] text-danger">
                        Ask the owner to delete old files before new uploads can go up.
                    </p>
                </div>

                <template v-else>
                    <button v-if="!uploadOpen && !selecting && !reordering && resultCount > 0" ref="addButton" type="button" @click="setUploadOpen(true, $event)"
                            @focus="onFabFocus" @blur="onFabBlur"
                            :class="fabShown || isWide ? '' : 'invisible translate-y-24 opacity-0'"
                            class="fixed bottom-5 right-5 z-20 inline-flex h-12 cursor-pointer items-center gap-1.5 rounded-full bg-neon pl-4 pr-5 text-[15px] font-semibold text-white shadow-lg transition-all duration-200 hover:brightness-125 motion-reduce:transition-none">
                        <Icon name="plus-small" class="size-4" />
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
                                <Icon name="x-small" class="size-4" />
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
                                        <Icon name="plus-small" class="size-4" />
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
                                            <span dir="auto" class="min-w-0 flex-1 truncate text-left">{{ f.name }}</span>
                                            <span class="shrink-0 tabular-nums"
                                                  :class="f.size > MAX_FILE_BYTES ? 'font-semibold text-danger' : 'text-muted'">
                                                {{ fileSize(f.size) }}<template v-if="f.size > MAX_FILE_BYTES"> · too big</template>
                                            </span>
                                            <button type="button" @click="removeFile(i)"
                                                    :aria-label="`Remove ${f.name}`"
                                                    class="-my-2 -mr-1 flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted transition hover:bg-danger/10 hover:text-danger">
                                                <Icon name="x-small" class="size-3.5" />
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

            <!-- One bar at a time: picking or reordering files takes the search's place. -->
            <!-- On a phone only the jump buttons stay: the bar is pinned with its search row (3.625rem) above the screen. -->
            <div v-if="resultCount > 6 || selecting || reordering" ref="toolbar" class="z-30 -mx-5 mb-5 px-5 pt-3"
                 :class="[selecting || reordering ? 'sticky top-0' : (showJumps ? 'sticky -top-[3.625rem] sm:top-0' : 'sm:sticky sm:top-0'), showJumps && !reordering ? '' : 'pb-3', selecting ? 'max-sm:pt-1.5' : '', columns ? 'bg-base' : 'bg-base/95 backdrop-blur']">
                <template v-if="!selecting && !reordering">
                <!-- One row on phones too, so the first file isn't pushed below half the screen. -->
                <div class="flex gap-2 max-sm:h-[2.875rem]" @focusin="showSearch">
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
                        <Icon name="arrow-up-down" class="pointer-events-none absolute left-1/2 top-1/2 size-5 -translate-x-1/2 -translate-y-1/2 sm:hidden" :class="localSort === (arranged ? 'board' : 'newest') ? 'text-muted' : 'text-neon'" />
                        <Icon name="chevron-down" class="pointer-events-none absolute right-3.5 top-1/2 hidden size-3 -translate-y-1/2 text-muted sm:block" />
                    </div>
                    <button v-if="selectInToolbar" type="button" @click="startSelecting()"
                            class="op-pill op-press shrink-0 cursor-pointer rounded-xl border border-sky bg-surface px-4 text-[14px] font-medium text-ink shadow-sm">
                        Select<span class="sr-only"> files</span>
                    </button>
                </div>
                </template>
                <div v-if="selecting"
                     class="sm:flex sm:min-h-12 sm:rounded-xl sm:border sm:border-sky sm:bg-surface sm:px-4 sm:py-1.5 sm:shadow-sm sm:items-center sm:justify-between sm:gap-3">
                    <div class="flex items-center justify-between gap-3">
                        <label class="flex min-h-11 cursor-pointer items-center gap-3 sm:min-h-0">
                            <input type="checkbox"
                                   :checked="allSelected"
                                   :indeterminate="selectedCount > 0 && !allSelected"
                                   @change="toggleSelectAll"
                                   id="select-all" :aria-label="isPhone ? null : 'Select every file'"
                                   class="size-4 shrink-0 cursor-pointer accent-teal">
                            <span v-if="isPhone" class="text-[13px] font-semibold text-ink">Select all {{ materials.length }}</span>
                            <span v-else class="text-[13px] font-semibold text-ink" aria-live="polite">
                                {{ selectedCount === 0 ? 'Tick the files you want' : `${selectedCount} ${selectedCount === 1 ? 'file' : 'files'} selected` }}
                            </span>
                        </label>
                        <span v-if="isPhone" class="ml-auto text-[13px] tabular-nums text-muted" aria-live="polite">{{ selectedCount > 0 ? `${selectedCount} selected` : '' }}</span>
                        <button type="button" @click="stopSelecting"
                                class="op-press inline-flex min-h-11 cursor-pointer items-center text-[13px] font-medium text-muted hover:text-ink sm:min-h-0">
                            Cancel
                        </button>
                    </div>
                    <!-- On a phone these sit at the bottom, by the thumb. Moved out of the bar, whose blur would pin them to it. -->
                    <Teleport defer to="#selection-dock" :disabled="!isPhone">
                    <div v-if="selectedCount > 0" class="flex items-center gap-2 whitespace-nowrap"
                         :class="isPhone ? 'fixed inset-x-0 bottom-0 z-30 border-t border-sky bg-base px-5 pb-[max(0.625rem,env(safe-area-inset-bottom))] pt-2.5 *:flex-1' : 'flex-wrap'">
                        <details v-if="isOwner" class="op-menu relative">
                            <summary class="op-soft op-press inline-flex min-h-11 cursor-pointer list-none items-center gap-1.5 rounded-full px-3.5 max-sm:w-full max-sm:justify-center text-[13px] font-semibold text-ink marker:hidden sm:min-h-9">
                                {{ moving ? 'Moving…' : 'Move to' }}
                                <Icon name="chevron-down" class="size-3" />
                            </summary>
                            <div class="absolute bottom-full left-0 z-20 mb-1 w-44 sm:bottom-auto sm:top-full sm:mb-0 sm:mt-1 rounded-xl bg-surface p-1 text-left shadow-xl ring-1 ring-sky">
                                <button v-for="key in moveTargets" :key="key" type="button" :disabled="moving"
                                        @click="$event.target.closest('details')?.removeAttribute('open'); moveFiles(selected, key)"
                                        class="block min-h-11 w-full cursor-pointer rounded-lg px-3 py-2 text-left text-[13px] font-semibold text-ink hover:bg-sky/40 sm:min-h-0">
                                    {{ sections[key] }}
                                </button>
                            </div>
                        </details>
                        <a v-if="selectedUrl" :href="selectedUrl"
                           class="op-soft op-press inline-flex min-h-11 items-center gap-1.5 rounded-full px-3.5 max-sm:justify-center text-[13px] font-semibold text-ink sm:min-h-9">
                            <Icon name="download" class="hidden size-3.5 sm:block" /> Download
                        </a>
                        <p v-else-if="selectedCount > MAX_SELECTED_DOWNLOAD" class="text-[12px] text-muted">
                            Pick up to {{ MAX_SELECTED_DOWNLOAD }} to download.
                        </p>
                        <button v-if="isOwner" type="button" @click="askBulkDelete" :disabled="bulkForm.processing"
                                :class="isPhone ? 'justify-center text-danger' : 'btn-danger'"
                                class="op-press inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[13px] font-semibold disabled:opacity-60 sm:min-h-9">
                            Delete
                        </button>
                    </div>
                    </Teleport>
                </div>

                <!-- Links with a line under the current one, not pills: a filled pill reads as "showing only these". -->
                <nav v-if="showJumps && !reordering" aria-label="Jump to a section" :class="selecting ? 'sm:mt-2' : 'mt-2'" class="flex flex-wrap border-b border-sky/70 max-sm:-mx-5 max-sm:px-5">
                    <button v-for="key in filledSections" :key="key" type="button" @click="jumpTo(key)"
                            :aria-current="currentSection === key ? 'true' : null"
                            :class="currentSection === key ? 'text-ink after:bg-neon' : 'text-muted hover:text-ink'"
                            class="relative inline-flex min-h-11 cursor-pointer items-center gap-1.5 px-2.5 text-[14px] font-semibold transition-colors first:-ml-2.5 after:absolute after:inset-x-2.5 after:-bottom-px after:h-0.5 after:rounded-full after:transition-colors">
                        {{ sections[key] }}
                        <span class="font-normal tabular-nums text-muted">{{ materialsBySection[key].length }}</span>
                    </button>
                </nav>

                <div v-if="reordering"
                     class="rounded-xl border border-sky bg-surface px-4 py-1.5 shadow-sm flex min-h-12 items-center justify-between gap-3">
                    <p class="text-[13px] text-muted">
                        Use the arrows<span class="hidden sm:inline"> or drag</span> to put files in order<template v-if="columns">, or drag one to another section</template>. Saved as you go.<template v-if="anyPinned"> Pinned files stay on top.</template>
                    </p>
                    <button type="button" @click="reordering = false"
                            class="op-press inline-flex min-h-11 shrink-0 cursor-pointer items-center rounded-full bg-neon px-4 text-[13px] font-semibold text-white sm:min-h-0 sm:py-1.5">
                        Done
                    </button>
                </div>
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
                    <bdi class="font-semibold text-ink">{{ course.code }}</bdi>.
                </p>
                <p v-else class="mx-auto mt-1.5 max-w-sm text-[14px] leading-relaxed text-muted">
                    Files for <bdi class="font-semibold text-ink">{{ course.code }}</bdi> are added by the board's owner. Check back soon.
                </p>
                <button v-if="canUpload" type="button" @click="setUploadOpen(true, $event)"
                        class="op-press mt-5 inline-flex min-h-11 cursor-pointer items-center gap-1 rounded-full bg-neon px-5 text-[14px] font-semibold text-white">
                    <Icon name="plus-small" class="size-4" /> Add the first file
                </button>
            </div>

            <div :data-columns="columns || null"
                 :class="columns ? ['grid items-start gap-x-4', columnCount > 2 ? 'grid-cols-3' : 'grid-cols-2'] : ''">
            <template v-for="(label, key) in sections" :key="key">
                <template v-if="materialsBySection[key]?.length > 0 || (columns && isOwner && !isFiltered)">
                    <section :id="'sec-' + key" tabindex="-1" class="op-card op-compact mb-4 min-w-0 outline-none transition-shadow sm:scroll-mt-32"
                             :class="[carriedOver === key ? 'op-drop-here' : '', columns ? 'op-column' : '', selecting ? 'scroll-mt-28' : 'scroll-mt-[4.25rem]']"
                             @dragenter="onCarryOver($event, key)" @dragover="onCarryOver($event, key)" @dragleave="onCarryLeave" @drop="onCarryDrop($event, key)">
                        <div class="flex min-h-11 items-center justify-between gap-3 px-[0.85rem] pt-0.5 sm:min-h-0 sm:px-5 sm:pb-1 sm:pt-3"
                             :class="[columns ? 'sticky top-0 z-10 border-b border-sky/70 bg-[var(--card-well)] sm:pb-2.5' : '', selectInToolbar ? '' : '@container']">
                            <div class="flex min-w-0 items-center gap-2.5 sm:gap-3">
                                <label v-if="selecting && materialsBySection[key].length > 0" class="-my-2 flex h-11 w-9 shrink-0 cursor-pointer items-center justify-center sm:my-0 sm:size-4">
                                    <input type="checkbox"
                                           :checked="selectedIn(key) === materialsBySection[key].length"
                                           :indeterminate="selectedIn(key) > 0 && selectedIn(key) < materialsBySection[key].length"
                                           @change="toggleSelectSection(key)"
                                           :aria-label="`Select all ${label}`"
                                           class="size-4 shrink-0 cursor-pointer accent-teal">
                                </label>
                                <h2 class="text-[16px] font-semibold text-ink">
                                    {{ label }} <span class="font-normal text-muted">· {{ sectionCounts[key] ?? 0 }}</span>
                                </h2>
                            </div>
                            <!-- Folded files can be ticked too, so say how many are. -->
                            <span v-if="selecting && !columns && selectedIn(key) > 0" class="shrink-0 text-[12px] tabular-nums text-muted">{{ selectedIn(key) }} selected</span>
                            <div v-if="!selecting && !reordering && resultCount > 1 && materialsBySection[key].length > 0" class="flex shrink-0 items-center gap-5">
                                <button v-if="!selectInToolbar" type="button" @click="startSelecting(key)"
                                        class="op-press inline-flex min-h-11 cursor-pointer items-center text-[12px] font-semibold text-muted transition hover:text-ink sm:min-h-0">
                                    Select<span class="sr-only"> files, from {{ label }}</span>
                                </button>
                                <a v-if="sectionCounts[key] > 1" :href="sectionZipUrl(key)"
                                   class="op-press inline-flex min-h-11 items-center gap-1 text-[12px] font-semibold text-muted transition hover:text-ink sm:min-h-0">
                                    <Icon name="download" class="hidden size-3.5 @max-[300px]:block" />
                                    <!-- Where Select leaves too little room it is the icon and "All", so the heading keeps to one line. -->
                                    <span><span class="@max-[300px]:sr-only">Download </span><span class="@max-[300px]:inline-block @max-[300px]:capitalize">all</span><span class="sr-only"> {{ label }}, {{ sectionCounts[key] }} files</span></span>
                                </a>
                            </div>
                        </div>
                        <p v-if="materialsBySection[key].length === 0" class="px-5 pb-6 pt-4 text-center text-[13px] text-muted">
                            No files yet.<template v-if="canCarry"> Drag one here.</template>
                        </p>
                        <div v-for="(material, idx) in visibleMaterials(key)" :key="material.id" :id="'file-' + material.id" :data-material="material.id"
                             :draggable="canCarry || (reordering && !material.pinned)"
                             @click="selecting && onRowClick($event, material.id)"
                             @dragstart="onFileDragStart($event, key, material)"
                             @dragover="onFileDragOver($event, key, material)"
                             @drop="reordering && $event.preventDefault()"
                             @dragend="onFileDragEnd"
                             class="op-row flex scroll-mt-[40vh] items-center justify-between gap-2 transition-colors last:rounded-b-[var(--op-radius)] sm:gap-3"
                             :class="[highlightedFileId === material.id ? 'bg-neon/10' : (isSelected(material.id) ? 'op-row-on bg-neon/10' : ''),
                                      canCarry ? 'cursor-grab' : (selecting ? 'cursor-pointer select-none' : ''), carried?.id === material.id ? 'opacity-50' : '', dropLine(key, idx)]">
                            <div class="flex min-w-0 items-start gap-2.5 sm:gap-3">
                                <div v-if="reordering" class="-my-1 flex w-9 shrink-0 flex-col items-center sm:w-6">
                                    <template v-if="!material.pinned && arrangement[key].length - pinnedLead(key) > 1">
                                        <button type="button" data-move="-1" @click="moveFile(key, idx, -1)"
                                                :disabled="idx <= pinnedLead(key)" :aria-label="`Move ${material.displayName} up`"
                                                class="flex h-11 w-9 items-center justify-center rounded-full text-muted transition enabled:cursor-pointer enabled:hover:bg-sky/40 enabled:hover:text-neon disabled:opacity-30 sm:size-6">
                                            <Icon name="chevron-up" class="size-3" />
                                        </button>
                                        <Icon name="grip-vertical" class="my-0.5 hidden size-3.5 cursor-grab text-muted/40 active:cursor-grabbing row-wide:block" />
                                        <button type="button" data-move="1" @click="moveFile(key, idx, 1)"
                                                :disabled="idx === arrangement[key].length - 1" :aria-label="`Move ${material.displayName} down`"
                                                class="flex h-11 w-9 items-center justify-center rounded-full text-muted transition enabled:cursor-pointer enabled:hover:bg-sky/40 enabled:hover:text-neon disabled:opacity-30 sm:size-6">
                                            <Icon name="chevron-down" class="size-3" />
                                        </button>
                                    </template>
                                </div>
                                <label v-if="selecting"
                                       class="-my-2 flex h-11 w-9 shrink-0 cursor-pointer items-center justify-center sm:my-0 sm:mt-1 sm:size-4">
                                    <input type="checkbox"
                                           :checked="isSelected(material.id)"
                                           @change="toggleSelect(material.id)"
                                           :aria-label="`Select ${material.displayName}`"
                                           class="size-4 shrink-0 cursor-pointer accent-teal">
                                </label>
                                <span class="mt-[3px] hidden w-9 shrink-0 rounded-[5px] bg-sky/40 py-px text-center text-[9px] font-semibold uppercase leading-4 tracking-wide text-muted row-wide:inline-block"
                                      :title="material.fileTypeLabel + ' file'">
                                    {{ material.fileTypeLabel }}
                                </span>
                                <div class="min-w-0">
                                    <div class="flex min-w-0 items-start gap-1.5">
                                    <span v-if="material.pinned" role="img" aria-label="Pinned" title="Pinned to the top" class="mt-[3px] shrink-0 text-amber-600"><Icon name="pin" class="size-4 fill-current" /></span>
                                    <div class="min-w-0 flex-1">
                                    <a v-if="material.preview_url && !selecting" :href="material.preview_url" :draggable="canCarry ? false : null"
                                       target="_blank" rel="noopener"
                                       :title="`Preview ${material.displayName} (opens in a new tab)`"
                                       dir="auto" class="line-clamp-3 wrap-anywhere text-left text-sm font-medium text-ink decoration-muted/60 underline-offset-4 hover:underline"><template v-for="(part, i) in wrapPoints(splitEnd(material.displayName)[0])" :key="i"><wbr v-if="i > 0">{{ part }}</template><span class="whitespace-nowrap">{{ splitEnd(material.displayName)[1] }}<Icon name="external-link" :class="{ 'op-hint-rtl': startsRtl(material.displayName) }" class="op-hint ms-1 inline size-3.5 align-[-2px] text-muted" /></span></a>
                                    <a v-else-if="material.download_url && !selecting" :href="material.download_url" :draggable="canCarry ? false : null"
                                       dir="auto" class="line-clamp-2 wrap-anywhere text-left text-sm font-medium text-ink decoration-muted/60 underline-offset-4 hover:underline row-wide:block row-wide:truncate"><template v-for="(part, i) in wrapPoints(material.displayName)" :key="i"><wbr v-if="i > 0">{{ part }}</template></a>
                                    <span v-else dir="auto" class="line-clamp-3 wrap-anywhere text-left text-sm font-medium text-ink">
                                        {{ material.displayName }}
                                    </span>
                                    </div>
                                    </div>
                                    <!-- Too long for one line, the date and size go under the name. Their dot hangs in the margin, so it's cut off at the start of a line. -->
                                    <div v-if="material.uploader_name" class="mt-0.5 min-w-0 overflow-hidden text-xs text-muted">
                                        <div class="-ml-3 flex flex-wrap items-center">
                                            <span class="ml-3 flex min-w-0 max-w-[calc(100%-0.75rem)] items-center gap-1">
                                                <span v-if="material.is_new" class="shrink-0 rounded-full badge-new px-1.5 py-px text-[10px] font-bold uppercase tracking-[0.06em] text-neon">New</span>
                                                <span dir="auto" class="min-w-0 truncate text-left">{{ material.uploader_name }}</span>
                                            </span>
                                            <span class="relative ml-3 shrink-0 before:absolute before:-left-2 before:content-['·']">{{ material.created_at_human }}<template v-if="material.file_size"> · <span class="row-wide:hidden">{{ material.fileTypeLabel }}&nbsp;</span>{{ fileSize(material.file_size) }}</template></span>
                                        </div>
                                    </div>
                                    <div v-else class="mt-0.5 flex min-w-0 items-center gap-1 text-xs text-muted">
                                        <span v-if="material.is_new" class="shrink-0 rounded-full badge-new px-1.5 py-px text-[10px] font-bold uppercase tracking-[0.06em] text-neon">New</span>
                                        <span class="shrink-0">{{ material.created_at_human }}<template v-if="material.file_size"> · <span class="row-wide:hidden">{{ material.fileTypeLabel }}&nbsp;</span>{{ fileSize(material.file_size) }}</template></span>
                                    </div>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-1">
                                <details v-if="isOwner && !selecting && !reordering" class="op-menu relative" @toggle="placeMenu">
                                    <summary :aria-label="`More actions for ${material.displayName}`" title="More"
                                             class="flex size-11 shrink-0 cursor-pointer list-none items-center justify-center rounded-full text-muted transition hover:bg-sky/40 hover:text-ink marker:hidden sm:size-9">
                                        <Icon name="more-horizontal" class="size-4" />
                                    </summary>
                                    <div class="absolute right-full top-1/2 z-20 mr-1 w-48 -translate-y-1/2 rounded-xl bg-surface p-1 text-left shadow-xl ring-1 ring-sky">
                                        <button type="button"
                                                @click="$event.target.closest('details')?.removeAttribute('open'); shareFile(material)"
                                                class="block min-h-11 w-full cursor-pointer rounded-lg px-3 py-2 text-left text-[13px] font-semibold text-ink hover:bg-sky/40 sm:min-h-0">
                                            Copy link
                                        </button>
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
                                <details v-if="!isOwner && !selecting" class="op-menu relative" @toggle="placeMenu">
                                    <summary :aria-label="`More actions for ${material.displayName}`" title="More"
                                             class="flex size-11 shrink-0 cursor-pointer list-none items-center justify-center rounded-full text-muted transition hover:bg-sky/40 hover:text-ink marker:hidden sm:size-9">
                                        <Icon name="more-horizontal" class="size-4" />
                                    </summary>
                                    <div class="absolute right-full top-1/2 z-20 mr-1 w-44 -translate-y-1/2 rounded-xl bg-surface p-1 text-left shadow-xl ring-1 ring-sky">
                                        <button type="button"
                                                @click="$event.target.closest('details')?.removeAttribute('open'); shareFile(material)"
                                                class="block min-h-11 w-full cursor-pointer rounded-lg px-3 py-2 text-left text-[13px] font-semibold text-ink hover:bg-sky/40 sm:min-h-0">
                                            Copy link
                                        </button>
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
                                   class="op-soft op-press flex size-10 max-sm:size-11 items-center justify-center gap-1.5 rounded-full text-ink transition row-wide:h-auto row-wide:w-auto row-wide:px-3.5 row-wide:py-2">
                                    <Icon name="download" class="size-4 row-wide:hidden" />
                                    <span class="hidden text-[13px] font-semibold row-wide:inline">Download</span>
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
            </div>
            <div id="selection-dock"></div>

            <PopUp>
            <div v-if="reportTarget" ref="modalRef" tabindex="-1" @keydown="trapTab"
                 class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
                 role="dialog" aria-modal="true" aria-label="Report file"
                 @keydown.escape.window="reportTarget = null">
                <div class="pop-scrim absolute inset-0 bg-black/30 backdrop-blur-sm" @click="reportTarget = null"></div>
                <div class="pop-panel relative max-h-[90vh] w-full max-w-md overflow-y-auto rounded-t-2xl bg-surface px-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-3 shadow-xl sm:rounded-2xl sm:pt-6">
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted/30 sm:hidden"></div>
                    <h2 class="text-[15px] font-bold text-ink">Report this file</h2>
                    <p dir="auto" class="mt-1 wrap-break-word text-left text-[13px] text-muted">{{ reportTarget.displayName }}</p>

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
                    <input id="editName" type="text" dir="auto" v-model="editName" maxlength="120"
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
                    <p v-if="deleteTarget.label" dir="auto" class="mt-1 text-left text-[13px] text-muted">{{ deleteTarget.label }}</p>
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
