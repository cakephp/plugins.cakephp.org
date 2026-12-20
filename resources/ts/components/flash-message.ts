export const flashMessage = () => ({
    open: true,
    close() {
        this.open = false
    },
})
