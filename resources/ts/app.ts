import 'vite/modulepreload-polyfill'
import type { Alpine } from 'alpinejs'

import { adminDialog } from './components/admin-dialog'
import { adminNavigation } from './components/admin-navigation'
import { catalogue } from './components/catalogue'
import { flashMessage } from './components/flash-message'
import { namespaceCounters } from './components/namespace-counters'
import { packageInstall } from './components/package-install'
import { pluginDetails } from './components/plugin-details'
import { pluginModal } from './components/plugin-modal'
import { publisherSort } from './components/publisher-sort'
import { siteNavigation } from './components/site-navigation'
import { themeToggle } from './components/theme-toggle'

declare global {
    interface Window {
        Alpine?: Alpine
    }
}

// Interact supplies and starts Alpine. Register against that same instance.
function register(alpine: Alpine) {
    alpine.data('adminDialog', adminDialog)
    alpine.data('adminNavigation', adminNavigation)
    alpine.data('catalogue', catalogue)
    alpine.data('flashMessage', flashMessage)
    alpine.data('namespaceCounters', namespaceCounters)
    alpine.data('packageInstall', packageInstall)
    alpine.data('pluginDetails', pluginDetails)
    alpine.data('pluginModal', pluginModal)
    alpine.data('publisherSort', publisherSort)
    alpine.data('siteNavigation', siteNavigation)
    alpine.data('themeToggle', themeToggle)
}

if (window.Alpine) {
    register(window.Alpine)
} else {
    document.addEventListener(
        'alpine:init',
        () => {
            if (window.Alpine) register(window.Alpine)
        },
        { once: true },
    )
}
