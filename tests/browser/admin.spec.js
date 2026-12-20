import { execFileSync } from 'node:child_process'

import { test, expect } from '@playwright/test'

const fixtures = (mode) => execFileSync('php', ['tests/browser/admin-state.php', mode], { encoding: 'utf8' })
const signIn = async (context, id = '1') => {
    const cookie = JSON.parse(fixtures(id))
    await context.addCookies([{ ...cookie, domain: '127.0.0.1', path: '/' }])
}

test.beforeEach(() => fixtures('reset'))
test.afterEach(() => fixtures('reset'))

test('admin manages roles and suspension through the standard Interact endpoint', async ({
    page,
    context,
}) => {
    await signIn(context)
    await page.goto('/admin/users')
    await expect(page.getByRole('navigation', { name: 'Admin navigation' })).toBeVisible()
    await page.screenshot({ path: 'tmp/admin-users-desktop.png', fullPage: true, animations: 'disabled' })
    await page.getByRole('searchbox', { name: 'Search users' }).fill('member')
    const row = page.locator('[data-user-id="2"]')
    await expect(row).toBeVisible()
    await expect(page.locator('[data-user-id="3"]')).toHaveCount(0)
    await row.getByRole('button', { name: 'Manage access' }).click()
    const dialog = page.getByRole('dialog')
    await expect(dialog).toBeVisible()
    await dialog.getByLabel('Role', { exact: true }).selectOption('admin')
    await dialog.getByLabel('Account active').uncheck()
    await dialog.getByRole('button', { name: 'Review change' }).click()
    const update = page.waitForResponse(
        (response) => response.url().endsWith('/_interact/update') && response.request().method() === 'POST',
    )
    await dialog.getByRole('button', { name: 'Confirm change' }).click()
    expect((await update).status()).toBe(200)
    await expect(dialog).toHaveCount(0)
    await expect(row).toContainText('Admin')
    await expect(row).toContainText('Suspended')
    await row.getByRole('button', { name: 'Manage access' }).click()
    await dialog.getByLabel('Account active').check()
    await dialog.getByRole('button', { name: 'Review change' }).click()
    await dialog.getByRole('button', { name: 'Confirm change' }).click()
    await expect(row).toContainText('Active')
    await page.getByRole('link', { name: 'Sign out' }).click()
    await expect(page).toHaveURL('/')
    await page.goto('/admin/users')
    await expect(page).toHaveURL(/\/?redirect=%2Fadmin%2Fusers/)
})

test('user headers sort in place and preserve filters', async ({ page, context }) => {
    await signIn(context)
    await page.goto('/admin/users')
    const sort = (label) =>
        page
            .getByRole('columnheader')
            .getByRole('link', { name: new RegExp(`^${label}`) })
            .click()
    const ids = () => page.locator('tbody tr').evaluateAll((rows) => rows.map((row) => row.dataset.userId))
    await sort('Account')
    await expect(page).toHaveURL(/direction=desc/)
    await expect.poll(ids).toEqual(['3', '2', '1'])
    await sort('Status')
    await expect(page).toHaveURL(/sort=status/)
    await expect.poll(ids).toEqual(['1', '2', '3'])
    await sort('Status')
    await expect.poll(ids).toEqual(['3', '1', '2'])
    await sort('Role')
    await expect(page).toHaveURL(/sort=role/)
    await sort('Email')
    await expect(page).toHaveURL(/sort=email/)
    await page.getByRole('searchbox').fill('example')
    await expect(page).toHaveURL(/search=example/)
    await page.getByRole('combobox', { name: 'Filter by status' }).selectOption('active')
    await expect.poll(ids).toEqual(['1', '2'])
    await sort('Joined')
    await expect(page).toHaveURL(/sort=created/)
    await sort('Joined')
    await expect.poll(ids).toEqual(['2', '1'])
    await expect(page).toHaveURL(/search=example/)
    await expect(page).toHaveURL(/status=active/)
    await page.reload()
    await expect.poll(ids).toEqual(['2', '1'])
})

test('featured editorial changes, preview and removal reach public cards', async ({ page, context }) => {
    await signIn(context)
    await page.goto('/admin/featured-plugins')
    const row = page.locator('[data-featured-id="1"]')
    await expect(page.getByRole('columnheader', { name: 'GitHub stars', exact: true })).toBeVisible()
    await expect(row.getByRole('cell', { name: '450', exact: true })).toBeVisible()
    await expect(row.getByRole('cell', { name: '5,000', exact: true })).toBeVisible()
    const listingId = await row.evaluate(
        (element) => element.closest('[data-interact-id]').dataset.interactId,
    )
    await row.getByRole('button', { name: 'Edit', exact: true }).click()
    const dialog = page.getByRole('dialog')
    const editorId = await dialog.evaluate(
        (element) => element.closest('[data-interact-id]').dataset.interactId,
    )
    expect(editorId).not.toBe(listingId)
    const previewResponses = []
    const trackPreview = (response) => {
        if (response.url().endsWith('/_interact/update')) previewResponses.push(response.json())
    }
    page.on('response', trackPreview)
    const preview = dialog.getByRole('region', { name: 'Card preview' })
    await expect(preview.locator('.package-name')).toHaveText('markstory/asset_compress')
    for (const width of [390, 1280]) {
        await page.setViewportSize({ width, height: 900 })
        for (const theme of ['cakephp', 'cakephp-dark']) {
            await page.evaluate((theme) => {
                document.documentElement.dataset.theme = theme
            }, theme)
            await preview.scrollIntoViewIfNeeded()
            const avatar = await preview.locator('.plugin-avatar-tile').boundingBox()
            const badge = await preview.locator('.community-pick-badge').boundingBox()
            expect(avatar.x + avatar.width).toBeLessThan(badge.x)
            expect(Math.abs(avatar.y - badge.y)).toBeLessThan(8)
            expect(await preview.evaluate((element) => element.scrollWidth <= element.clientWidth)).toBe(true)
            await preview.screenshot({
                path: `tmp/admin-pick-preview-${theme}-${width}.png`,
                animations: 'disabled',
            })
        }
    }
    await dialog.getByLabel('Title override').fill('Community favourite')
    await expect(preview).toContainText('Community favourite')
    await dialog.getByLabel('Description override').fill('A curated description.')
    await expect(preview).toContainText('A curated description.')
    await dialog.getByLabel('Logo URL or path').fill('/img/cake.logo.svg')
    await expect(preview.locator('img')).toHaveAttribute('src', /^\/img\/cake\.logo\.svg(?:\?\d+)?$/)
    page.off('response', trackPreview)
    const previewUpdates = await Promise.all(previewResponses)
    expect(previewUpdates.length).toBeGreaterThanOrEqual(3)
    expect(previewUpdates.every((update) => update.id === editorId)).toBe(true)
    await expect(dialog.getByRole('button', { name: 'Preview', exact: true })).toHaveCount(0)
    await expect(row).not.toContainText('Community favourite')
    await expect(
        dialog.locator('section + .modal-action').getByRole('button', { name: 'Save featured plugin' }),
    ).toHaveCount(1)
    await page.screenshot({ path: 'tmp/admin-featured-editor.png', fullPage: true, animations: 'disabled' })
    await dialog.getByRole('button', { name: 'Save featured plugin' }).click()
    await expect(dialog).toHaveCount(0)
    await expect(row).toContainText('Community favourite')
    await page.goto('/?featured=1')
    await expect(page.locator('[data-package-row][data-community-pick]#package-1')).toContainText(
        'Community favourite',
    )
    await expect(page.locator('[data-package-row][data-community-pick]#package-1')).toContainText(
        'A curated description.',
    )
    await page.goto('/admin/featured-plugins')
    await row.getByRole('button', { name: 'Remove', exact: true }).click()
    await dialog.getByRole('button', { name: 'Confirm removal' }).click()
    await expect(row).toHaveCount(0)
})

test('cancel discards the editor draft and saving retains listing filters and sort', async ({
    page,
    context,
}) => {
    await signIn(context)
    await page.goto('/admin/featured-plugins?search=markstory&status=enabled&sort=stars&direction=desc')
    const row = page.locator('[data-featured-id="1"]')
    const dialog = page.getByRole('dialog')
    await row.getByRole('button', { name: 'Edit', exact: true }).click()
    await dialog.getByLabel('Title override').fill('Discard this draft')
    await expect(dialog.getByRole('region', { name: 'Card preview' })).toContainText('Discard this draft')
    await dialog.getByRole('button', { name: 'Cancel', exact: true }).click()
    await expect(dialog).toHaveCount(0)
    await row.getByRole('button', { name: 'Edit', exact: true }).click()
    await expect(dialog.getByLabel('Title override')).toHaveValue('')
    await dialog.getByLabel('Title override').fill('Saved title')
    await dialog.getByRole('button', { name: 'Save featured plugin' }).click()
    await expect(dialog).toHaveCount(0)
    await expect(row).toContainText('Saved title')
    await expect(page).toHaveURL(/search=markstory/)
    await expect(page).toHaveURL(/status=enabled/)
    await expect(page).toHaveURL(/sort=stars/)
    await expect(page).toHaveURL(/direction=desc/)
    await expect(page.locator('tbody tr')).toHaveCount(1)
})

test('admin adds an existing catalogue plugin and disables its feature', async ({ page, context }) => {
    await signIn(context)
    await page.goto('/admin/featured-plugins')
    await page.getByRole('button', { name: 'Add featured plugin' }).click()
    const dialog = page.getByRole('dialog')
    await dialog.getByLabel('Find a catalogue plugin').fill('package-01')
    await dialog.getByRole('button', { name: 'vendor/package-01', exact: true }).click()
    await dialog.getByRole('button', { name: 'Save featured plugin' }).click()
    const row = page.locator('tbody tr').filter({ hasText: 'vendor/package-01' })
    await expect(row).toContainText('Enabled')
    await row.getByRole('button', { name: 'Edit', exact: true }).click()
    await dialog.getByLabel('Enabled', { exact: true }).uncheck()
    await dialog.getByRole('button', { name: 'Save featured plugin' }).click()
    await page.getByRole('combobox', { name: 'Filter by status' }).selectOption('disabled')
    await expect(page.locator('tbody tr')).toHaveCount(1)
    await expect(row).toContainText('Disabled')
})

test('featured columns sort in place and retain filters', async ({ page, context }) => {
    await signIn(context)
    await page.goto('/admin/featured-plugins')
    await page.evaluate(() => {
        window.adminSortMarker = 'retained'
    })
    const ids = () =>
        page.locator('tbody tr').evaluateAll((rows) => rows.map((row) => row.dataset.featuredId))
    await page.getByRole('link', { name: /^GitHub stars/ }).click()
    await expect(page).toHaveURL(/sort=stars/)
    await expect.poll(ids).toEqual(['3', '1', '2'])
    await page.getByRole('link', { name: /^GitHub stars/ }).click()
    await expect(page).toHaveURL(/direction=desc/)
    await expect.poll(ids).toEqual(['2', '1', '3'])
    await page.getByRole('link', { name: /^Downloads/ }).click()
    await expect(page).toHaveURL(/sort=downloads/)
    await expect.poll(ids).toEqual(['1', '2', '3'])
    for (const [label, key] of [
        ['Plugin', 'package'],
        ['Featured title', 'title'],
        ['Status', 'enabled'],
    ]) {
        await page
            .getByRole('columnheader')
            .getByRole('link', { name: new RegExp(`^${label}`) })
            .click()
        if (key === 'package') {
            await expect(page).not.toHaveURL(/sort=/)
            await expect.poll(ids).toEqual(['2', '3', '1'])
        } else {
            await expect(page).toHaveURL(new RegExp(`sort=${key}`))
        }
    }
    await page.getByRole('combobox', { name: 'Filter by status' }).selectOption('enabled')
    await page.getByRole('link', { name: /^Downloads/ }).click()
    await expect(page).toHaveURL(/status=enabled/)
    await expect(page).toHaveURL(/sort=downloads/)
    expect(await page.evaluate(() => window.adminSortMarker)).toBe('retained')
})

test('compact admin sidebar keeps navigation and account controls across visits', async ({
    page,
    context,
}) => {
    await signIn(context)
    await page.route('https://github.com/admin.png*', (route) => route.abort())
    await page.goto('/admin/users')
    const sidebar = page.locator('#admin-sidebar')
    const navbar = page.getByRole('banner')
    const toggle = navbar.getByRole('button', { name: 'Compact sidebar' })
    const featured = sidebar.getByRole('link', { name: 'Featured plugins' })
    const account = sidebar.locator('footer')
    await expect(sidebar.getByRole('link', { name: 'CakePHP Plugins' })).toHaveText('Plugins')
    await expect(account).toContainText('@admin')
    await expect(account.locator('img')).toHaveAttribute('src', 'https://github.com/admin.png?size=80')
    await expect(account.locator('img')).toBeHidden()
    await expect(account.getByText('A', { exact: true })).toBeVisible()
    await expect(navbar.getByRole('button', { name: 'Toggle theme' })).toBeVisible()
    const expanded = await sidebar.evaluate((el) => el.offsetWidth)
    await toggle.press('Enter')
    await expect(toggle).toHaveAttribute('aria-pressed', 'true')
    await expect.poll(() => sidebar.evaluate((el) => el.offsetWidth)).toBeLessThan(expanded / 2)
    await expect(featured.locator('svg')).toBeVisible()
    await expect(sidebar.getByRole('link', { name: 'Unreleased changes' })).toHaveAttribute(
        'href',
        '/admin/releases',
    )
    await expect(account.getByRole('link', { name: 'Sign out' })).toBeVisible()
    await page.screenshot({ path: 'tmp/admin-compact.png', animations: 'disabled' })
    await featured.click()
    await expect(navbar.getByRole('navigation', { name: 'Breadcrumb' })).toContainText('Featured plugins')
    await expect(featured).toHaveAttribute('aria-current', 'page')
    await expect(toggle).toHaveAttribute('aria-pressed', 'true')
    await page.reload()
    await expect(toggle).toHaveAttribute('aria-pressed', 'true')
    await page.setViewportSize({ width: 390, height: 844 })
    const open = navbar.getByRole('button', { name: 'Open navigation' })
    await open.click()
    await expect(sidebar.getByRole('button', { name: 'Close navigation' })).toBeFocused()
    await expect.poll(() => sidebar.evaluate((el) => el.offsetWidth)).toBe(expanded)
    await page.keyboard.press('Escape')
    await expect(open).toBeFocused()
    await page.setViewportSize({ width: 1280, height: 720 })
    await toggle.click()
    await expect(toggle).toHaveAttribute('aria-pressed', 'false')
    await expect.poll(() => sidebar.evaluate((el) => el.offsetWidth)).toBe(expanded)
})

test('mobile sidebar and theme preference work across admin and frontend', async ({ page, context }) => {
    const browserErrors = []
    page.on('pageerror', (error) => browserErrors.push(error.message))
    await signIn(context)
    await page.setViewportSize({ width: 390, height: 844 })
    await page.goto('/admin/users')
    await page.evaluate(() => {
        window.adminNavigationMarker = 'retained'
    })
    const toggle = page.getByRole('button', { name: 'Open navigation' })
    await toggle.focus()
    await page.keyboard.press('Enter')
    await expect(toggle).toHaveAttribute('aria-expanded', 'true')
    await expect(page.getByRole('navigation', { name: 'Admin navigation' })).toBeVisible()
    await page.screenshot({ path: 'tmp/admin-mobile-navigation.png', fullPage: true, animations: 'disabled' })
    await page.getByRole('link', { name: 'Featured plugins', exact: true }).click()
    await expect(page.getByRole('heading', { name: 'Featured plugins', exact: true })).toBeVisible()
    await expect(toggle).toHaveAttribute('aria-expanded', 'false')
    await toggle.click()
    await expect(page.getByRole('link', { name: 'Featured plugins', exact: true })).toHaveAttribute(
        'aria-current',
        'page',
    )
    await page.getByRole('link', { name: 'Users', exact: true }).click()
    await expect(page.getByRole('heading', { name: 'Users', exact: true })).toBeVisible()
    await expect(toggle).toHaveAttribute('aria-expanded', 'false')
    await page.getByRole('button', { name: 'Toggle theme' }).click()
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'cakephp-dark')
    await toggle.click()
    await page.getByRole('link', { name: 'View site' }).click()
    await expect(page).toHaveURL('/')
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'cakephp-dark')
    expect(await page.evaluate(() => window.adminNavigationMarker)).toBe('retained')
    await page.goBack()
    await expect(page.getByRole('heading', { name: 'Users', exact: true })).toBeVisible()
    await expect(toggle).toHaveAttribute('aria-expanded', 'false')
    await toggle.click()
    await expect(page.getByRole('link', { name: 'Users', exact: true })).toHaveAttribute(
        'aria-current',
        'page',
    )
    await page.getByRole('link', { name: 'CakePHP Plugins', exact: true }).click()
    await expect(page).toHaveURL('/')
    expect(await page.evaluate(() => window.adminNavigationMarker)).toBe('retained')
    expect(browserErrors).toEqual([])
})
