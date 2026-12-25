import { createApp, h } from 'vue'
import { createInertiaApp, router } from '@inertiajs/vue3'
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers'

import.meta.glob(['../fonts/**'])

const THEME_KEY = 'slipnote-theme'
const THEME_OPTIONS = ['system', 'light', 'dark']

function systemTheme() {
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'
}

// Storage can throw (site data blocked) or be absent (some WebViews); the
// theme is a convenience, not worth a blank page.
function storedTheme() {
    let saved = null
    try { saved = window.localStorage.getItem(THEME_KEY) } catch {}
    return THEME_OPTIONS.includes(saved) ? saved : 'system'
}

function applyTheme(theme) {
    const root = document.documentElement
    const active = THEME_OPTIONS.includes(theme) ? theme : 'system'
    const resolved = active === 'system' ? systemTheme() : active

    root.dataset.theme = active
    root.dataset.systemTheme = systemTheme()
    root.style.colorScheme = resolved
    try { window.localStorage.setItem(THEME_KEY, active) } catch {}

    document.querySelectorAll('[data-theme-set]').forEach((button) => {
        button.setAttribute('aria-pressed', String(button.dataset.themeSet === active))
    })
}

function cycleTheme() {
    const current = storedTheme()
    const index = THEME_OPTIONS.indexOf(current)
    applyTheme(THEME_OPTIONS[(index + 1) % THEME_OPTIONS.length])
}

function initThemeToggle() {
    applyTheme(storedTheme())

    document.querySelectorAll('[data-theme-set]').forEach((button) => {
        if (button.dataset.themeReady === 'true') return
        button.dataset.themeReady = 'true'
        button.addEventListener('click', () => applyTheme(button.dataset.themeSet))
    })
}

window.SlipNoteTheme = {
    apply: applyTheme,
    cycle: cycleTheme,
    init: initThemeToggle,
}

window.copyText = function (text) {
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(text).catch(() => legacyCopy(text))
    }
    return legacyCopy(text)
}

function legacyCopy(text) {
    return new Promise((resolve, reject) => {
        const ta = document.createElement('textarea')
        ta.value = text
        ta.style.position = 'fixed'
        ta.style.opacity = '0'
        document.body.appendChild(ta)
        ta.select()
        let ok = false
        try { ok = document.execCommand('copy') } catch (e) {}
        document.body.removeChild(ta)
        ok ? resolve() : reject(new Error('copy failed'))
    })
}

const themeMedia = window.matchMedia('(prefers-color-scheme: dark)')
if (themeMedia.addEventListener) {
    themeMedia.addEventListener('change', () => applyTheme(storedTheme()))
} else {
    themeMedia.addListener(() => applyTheme(storedTheme()))
}

function initBladeActions() {
    document.querySelectorAll('dialog[data-dialog-autoopen]').forEach((dialog) => dialog.showModal())

    document.addEventListener('click', (event) => {
        const el = event.target.closest('[data-dialog-open], [data-dialog-close], [data-copy]')
        if (!el) return

        if (el.hasAttribute('data-dialog-open')) {
            // The dialog takes over, so fold the menu it was opened from.
            el.closest('details.op-menu')?.removeAttribute('open')
            document.getElementById(el.getAttribute('data-dialog-open'))?.showModal()
        } else if (el.hasAttribute('data-dialog-close')) {
            el.closest('dialog')?.close()
        } else {
            const label = el.textContent
            window.copyText(el.getAttribute('data-copy')).then(() => {
                el.textContent = 'Copied ✓'
                setTimeout(() => { el.textContent = label }, 2000)
            }).catch(() => {})
        }
    })
}

/** Show / Hide for a secret field: <button hidden data-reveal="field-id">. */
function initReveal() {
    document.querySelectorAll('[data-reveal]').forEach((button) => {
        const field = document.getElementById(button.getAttribute('data-reveal'))
        if (!field) return
        const show = (on) => {
            field.type = on ? 'text' : 'password'
            button.textContent = on ? 'Hide' : 'Show'
            button.setAttribute('aria-label', on ? 'Hide the secret' : 'Show the secret')
        }
        button.addEventListener('click', () => show(field.type === 'password'))
        // Sent as a password: a browser may remember what was typed in a text field.
        field.form?.addEventListener('submit', () => show(false))
        button.hidden = false
    })
}

function initMenuDismiss() {
    document.addEventListener('click', (event) => {
        document.querySelectorAll('details.op-menu[open]').forEach((menu) => {
            if (!menu.contains(event.target)) menu.removeAttribute('open')
        })
    })
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return
        document.querySelectorAll('details.op-menu[open]').forEach((menu) => menu.removeAttribute('open'))
    })
}

function initBladeUi() {
    initThemeToggle()
    initBladeActions()
    initReveal()
    initMenuDismiss()
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initBladeUi, { once: true })
} else {
    initBladeUi()
}

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(() => {})
}

if (document.getElementById('app')) {
    createInertiaApp({
        title: title => title ? `${title} · SlipNote` : 'SlipNote',
        resolve: name => resolvePageComponent(`./pages/${name}.vue`, import.meta.glob('./pages/**/*.vue')),
        setup({ el, App, props, plugin }) {
            createApp({ render: () => h(App, props) })
                .use(plugin)
                .mount(el)

            initThemeToggle()

            router.on('navigate', () => initThemeToggle())

            // Every page that isn't the upload form: a dropped connection or
            // an error page from the proxy shows a notice, not nothing or a
            // pop-up of raw HTML. Pages that handle it themselves stop it first.
            router.on('networkError', (event) => {
                event.preventDefault()
                showNotice('No connection. Check your signal and try again.')
            })
            router.on('httpException', (event) => {
                event.preventDefault()
                const status = event.detail.response.status
                showNotice(status === 404 ? 'That isn’t on the board any more. Reload to see what is.'
                    : status === 429 ? 'Too many requests from here. Give it a minute.'
                        : status === 403 ? 'You can’t do that on this board.'
                            : 'That didn’t go through (error ' + status + '). Please try again.')
            })
        },
    })
}

// A notice any page can show the way FlashNotice does: by setting the flash prop.
function showNotice(text) {
    router.replaceProp('flash', (flash) => ({ ...flash, notice: text }))
}
