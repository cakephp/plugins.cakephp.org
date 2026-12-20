import { closeMenu } from '../utils/dom'

export const siteNavigation = () => ({
    closeMenu,
    followLink(event: MouseEvent) {
        if (event.target instanceof Element && event.target.closest('a')) {
            event.target.closest('details')?.removeAttribute('open')
        }
    },
})
