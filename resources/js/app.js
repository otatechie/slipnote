import { createApp, h } from 'vue'
import { createInertiaApp, router } from '@inertiajs/vue3'
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers'
import { initThemeToggle } from './blade'

import.meta.glob(['../fonts/**'])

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
