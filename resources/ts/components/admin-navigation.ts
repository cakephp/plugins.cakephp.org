import { component } from '../component'

export const adminNavigation = () =>
    component({
        open: false,
        compact: false,
        init() {
            try {
                this.compact = localStorage.getItem('admin.sidebar.compact') === 'true'
            } catch {
                // Storage may be disabled in this browser.
            }
        },
        toggleCompact() {
            this.compact = !this.compact
            try {
                localStorage.setItem('admin.sidebar.compact', String(this.compact))
            } catch {
                // The toggle still works for the current page.
            }
        },
        openDrawer() {
            this.open = true
            void this.$nextTick(() => this.$refs.close?.focus())
        },
        closeDrawer() {
            if (!this.open) return
            this.open = false
            void this.$nextTick(() => this.$refs.trigger?.focus())
        },
        onResize() {
            if (this.open && this.$refs.trigger?.offsetWidth === 0) this.open = false
        },
    })
