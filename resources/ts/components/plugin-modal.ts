import { component } from '../component'
import { primaryTarget } from '../utils/dom'

export interface PluginInfo {
    id: number
    name: string
    url: string
}

export const pluginModal = () =>
    component({
        trigger: null as HTMLElement | null,
        scrollPosition: 0,
        title: '',
        activate(event: MouseEvent) {
            const plugin = primaryTarget(event)?.closest<HTMLAnchorElement>('a[data-open-plugin]')
            if (
                event.defaultPrevented ||
                !plugin ||
                plugin.hasAttribute('download') ||
                (plugin.target && plugin.target !== '_self')
            )
                return
            const { pluginId, pluginName } = plugin.dataset
            if (!pluginId || !pluginName) return
            event.preventDefault()
            plugin.dispatchEvent(
                new CustomEvent<PluginInfo>('plugin-open', {
                    bubbles: true,
                    detail: { id: Number(pluginId), name: pluginName, url: plugin.href },
                }),
            )
        },
        open(event: CustomEvent<PluginInfo>) {
            const { dialog, box } = this.$refs
            if (!(dialog instanceof HTMLDialogElement)) return
            this.trigger = event.target instanceof HTMLElement ? event.target : null
            this.scrollPosition = window.scrollY
            this.title = event.detail.name
            dialog.showModal()
            if (box) box.scrollTop = 0
        },
        closed() {
            if (!this.trigger?.isConnected) return
            this.trigger.focus({ preventScroll: true })
            window.scrollTo({ top: this.scrollPosition, behavior: 'instant' })
        },
        filter(event: MouseEvent) {
            if (this.$root.dataset.catalogueFilters === 'false') return
            const target = primaryTarget(event)
            if (!target) return
            const version = target.closest<HTMLElement>('[data-filter-package-version]')
            const category = target.closest<HTMLElement>('[data-filter-package-category]')
            const keyword = target.closest<HTMLElement>('[data-filter-package-keyword]')
            if (!version && !category && !keyword) return
            event.preventDefault()
            if (this.$refs.dialog instanceof HTMLDialogElement) this.$refs.dialog.close()
            if (keyword) this.$dispatch('catalogue-keyword', { name: keyword.dataset.keywordName })
            else if (category) this.$dispatch('catalogue-category', { slug: category.dataset.categorySlug })
            else if (version)
                this.$dispatch('catalogue-version', {
                    group: version.dataset.versionGroup,
                    slug: version.dataset.versionSlug,
                })
        },
    })
