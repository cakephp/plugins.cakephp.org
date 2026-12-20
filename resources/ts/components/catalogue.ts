import { defineIslandComponent } from '@josbeir/cakephp-interact/component'

import { closeMenu, primaryTarget } from '../utils/dom'

const controls = [
    '[data-version-group][data-version-slug]',
    '[data-clear-catalogue]',
    '[data-category-slug]',
    '[data-keyword-name]',
    '[data-toggle-awesome]',
    '[data-toggle-featured]',
].join(', ')

export const catalogue = () =>
    defineIslandComponent({
        categorySearch: '',
        closeMenu,
        categoriesToggled(event: Event) {
            if (event.target instanceof HTMLDetailsElement && event.target.open) this.categorySearch = ''
        },
        matchesCategory(name: string) {
            return name.toLocaleLowerCase().includes(this.categorySearch.trim().toLocaleLowerCase())
        },
        hasCategoryMatches() {
            const categories = this.$refs.categoryGrid?.querySelectorAll<HTMLElement>('[data-category-name]')
            return Array.from(categories ?? []).some((category) =>
                this.matchesCategory(category.dataset.categoryName ?? ''),
            )
        },
        closeCategories(focusToggle = false) {
            const browser = this.$refs.categoryBrowser
            if (!browser || (!browser.hasAttribute('open') && !focusToggle)) return
            browser.removeAttribute('open')
            browser.querySelector('summary')?.focus({ preventScroll: true })
            this.categorySearch = ''
        },
        dismissCategories() {
            this.$refs.categoryBrowser?.removeAttribute('open')
        },
        activate(event: MouseEvent) {
            const target = primaryTarget(event)
            if (!target) return
            target.closest('.sort-option')?.closest('details')?.removeAttribute('open')
            const control = target.closest<HTMLElement>(controls)
            if (!control || !this.$el.contains(control)) return
            event.preventDefault()
            const { keywordName, categorySlug, versionGroup, versionSlug } = control.dataset
            if (control.hasAttribute('data-clear-catalogue')) return this.$server.call('clearFilters')
            if (keywordName !== undefined) return this.$server.call('selectKeyword', keywordName)
            if (categorySlug !== undefined) {
                this.closeCategories(control.classList.contains('selected-category'))
                const action = control.hasAttribute('data-category-cycle')
                    ? 'toggleCategory'
                    : 'selectCategory'
                return this.$server.call(action, categorySlug)
            }
            if (control.hasAttribute('data-toggle-featured')) return this.$server.call('toggleFeatured')
            if (control.hasAttribute('data-toggle-awesome')) return this.$server.call('toggleAwesome')
            if (versionGroup !== undefined && versionSlug !== undefined) {
                return this.$server.call('toggleVersion', versionGroup, versionSlug)
            }
            return
        },
        selectVersion(event: CustomEvent<{ group: string; slug: string }>) {
            return this.$server.call('selectVersion', event.detail.group, event.detail.slug)
        },
        clearVersions(group: string, event: MouseEvent) {
            if (event.target instanceof Element) {
                event.target.closest('details')?.querySelector('summary')?.focus({ preventScroll: true })
            }
            return this.$server.call('clearVersions', group)
        },
        selectCategory(event: CustomEvent<{ slug: string }>) {
            this.closeCategories()
            return this.$server.call('selectCategory', event.detail.slug)
        },
        selectKeyword(event: CustomEvent<{ name: string }>) {
            return this.$server.call('selectKeyword', event.detail.name)
        },
    })
