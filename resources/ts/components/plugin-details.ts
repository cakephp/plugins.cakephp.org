import { defineIslandComponent } from '@josbeir/cakephp-interact/component'

import type { PluginInfo } from './plugin-modal'

export const pluginDetails = () =>
    defineIslandComponent({
        id: null as number | null,
        url: '',
        load(event: CustomEvent<PluginInfo>) {
            this.id = event.detail.id
            this.url = event.detail.url
            return this.$server.call('show', this.id)
        },
        retry() {
            if (this.id === null) return
            return this.$server.call('show', this.id)
        },
    })
