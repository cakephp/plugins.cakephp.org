export const themeToggle = () => ({
    dark: document.documentElement.dataset.theme === 'cakephp-dark',
    applyTheme(event: CustomEvent<{ theme: 'cakephp' | 'cakephp-dark' }>) {
        this.dark = event.detail.theme === 'cakephp-dark'
        document.documentElement.dataset.theme = event.detail.theme
    },
})
