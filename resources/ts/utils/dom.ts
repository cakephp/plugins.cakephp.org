export function primaryTarget(event: MouseEvent) {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return null
    return event.target instanceof Element ? event.target : null
}

export function closeMenu(event: Event) {
    if (!(event.target instanceof Element)) return
    const menu = event.target.closest<HTMLDetailsElement>('details[open]')
    if (!menu) return
    menu.open = false
    menu.querySelector('summary')?.focus()
}
