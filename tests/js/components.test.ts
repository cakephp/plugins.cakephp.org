import type { IslandBridge, RequestResult } from '@josbeir/cakephp-interact/component'
import { afterEach, describe, expect, expectTypeOf, it, vi } from 'vite-plus/test'

import { adminNavigation } from '../../resources/ts/components/admin-navigation'
import { catalogue } from '../../resources/ts/components/catalogue'
import { pluginDetails } from '../../resources/ts/components/plugin-details'
import { pluginModal } from '../../resources/ts/components/plugin-modal'
import { siteNavigation } from '../../resources/ts/components/site-navigation'

afterEach(() => {
    vi.restoreAllMocks()
    localStorage.clear()
    document.body.replaceChildren()
})

describe('admin navigation', () => {
    it('restores compact mode without carrying over the open drawer', () => {
        const first = adminNavigation()
        first.open = true
        first.toggleCompact()

        const next = adminNavigation()
        next.init()
        expect(next.compact).toBe(true)
        expect(next.open).toBe(false)
    })

    it('still toggles when browser storage is blocked', () => {
        vi.spyOn(window, 'localStorage', 'get').mockImplementation(() => {
            throw new DOMException('Storage blocked', 'SecurityError')
        })
        const navigation = adminNavigation()
        navigation.init()
        navigation.toggleCompact()
        expect(navigation.compact).toBe(true)
    })
})

describe('catalogue controls', () => {
    it('matches categories independently of case and surrounding spaces', () => {
        const filters = catalogue()
        filters.categorySearch = '   AuTh '
        expect(filters.matchesCategory('Authentication')).toBe(true)
        expect(filters.matchesCategory('Database')).toBe(false)
        expect(catalogue().matchesCategory('Database')).toBe(true)
    })

    it('passes an empty slug through to select all categories', () => {
        const root = document.createElement('div')
        const button = document.createElement('button')
        button.dataset.categorySlug = ''
        root.append(button)
        const call = vi.fn<IslandBridge['call']>().mockResolvedValue({ ok: true })
        const filters = Object.assign(catalogue(), { $el: root, $refs: {}, $server: { call } })
        root.addEventListener('click', (event) => {
            void filters.activate(event)
        })
        button.click()
        expect(call).toHaveBeenCalledWith('selectCategory', '')
    })

    it('closes the innermost open menu and returns focus to its summary', () => {
        document.body.innerHTML = '<details open><summary>Menu</summary><button>Option</button></details>'
        const navigation = siteNavigation()
        document.body.addEventListener('keydown', navigation.closeMenu, { once: true })
        document
            .querySelector('button')
            ?.dispatchEvent(new KeyboardEvent('keydown', { bubbles: true, key: 'Escape' }))
        expect(document.querySelector('details')?.open).toBe(false)
        expect(document.activeElement).toBe(document.querySelector('summary'))
    })
})

describe('plugin details', () => {
    it('retries the selected plugin and returns the Interact request result', async () => {
        const call = vi.fn<IslandBridge['call']>().mockResolvedValue({ ok: true })
        const details = Object.assign(pluginDetails(), { $server: { call } })
        expect(details.retry()).toBeUndefined()
        expect(call).not.toHaveBeenCalled()

        const detail = { id: 7, name: 'cakephp/bake', url: '/packages/cakephp/bake' }
        const result = details.load(new CustomEvent('plugin-open', { detail }))
        expectTypeOf(result).toEqualTypeOf<Promise<RequestResult>>()
        await expect(result).resolves.toEqual({ ok: true })
        await expect(details.retry()).resolves.toEqual({ ok: true })
        expect(call.mock.calls).toEqual([
            ['show', 7],
            ['show', 7],
        ])
    })
})

describe('plugin links', () => {
    function clickPlugin(options: MouseEventInit) {
        const link = document.createElement('a')
        link.dataset.openPlugin = ''
        link.dataset.pluginId = '7'
        link.dataset.pluginName = 'cakephp/bake'
        const icon = document.createElement('span')
        link.append(icon)
        const opened = vi.fn()
        link.addEventListener('plugin-open', opened)
        const modal = pluginModal()
        link.addEventListener('click', (event) => modal.activate(event))
        const click = new MouseEvent('click', { bubbles: true, cancelable: true, ...options })
        icon.dispatchEvent(click)
        return { opened, click }
    }

    it('opens the modal from a nested click with a numeric plugin id', () => {
        const { opened, click } = clickPlugin({})
        expect(click.defaultPrevented).toBe(true)
        expect(opened).toHaveBeenCalledWith(
            expect.objectContaining({
                detail: { id: 7, name: 'cakephp/bake', url: '' },
            }),
        )
    })

    it.each([{ ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 }])(
        'leaves modified clicks to the browser (%j)',
        (options) => {
            const { opened, click } = clickPlugin(options)
            expect(opened).not.toHaveBeenCalled()
            expect(click.defaultPrevented).toBe(false)
        },
    )
})
