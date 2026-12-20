import { component } from '../component'

export const adminDialog = () =>
    component({
        init() {
            if (!(this.$el instanceof HTMLDialogElement)) return
            // Keep the server-rendered open attribute across morphs and enter the native modal layer.
            this.$el.removeAttribute('open')
            this.$el.showModal()
        },
    })
