import { defineIslandComponent } from '@josbeir/cakephp-interact/component'

import { primaryTarget } from '../utils/dom'

export const publisherSort = () =>
    defineIslandComponent({
        select(event: MouseEvent) {
            const option = primaryTarget(event)?.closest<HTMLElement>('[data-publisher-sort]')
            const sort = option?.dataset.publisherSort
            if (sort === undefined) return
            event.preventDefault()
            this.close()
            this.$server.state.sort = sort
            return this.$server.sync()
        },
        close() {
            this.$el.removeAttribute('open')
            this.$el.querySelector('summary')?.focus({ preventScroll: true })
        },
    })
