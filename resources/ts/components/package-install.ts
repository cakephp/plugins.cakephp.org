import { component } from '../component'

export const packageInstall = () =>
    component({
        copied: false,
        failed: false,
        async copy() {
            const command = this.$refs.command
            if (!command) return
            try {
                await navigator.clipboard.writeText(command.textContent.trim())
                this.copied = true
                this.failed = false
            } catch {
                this.failed = true
            }
        },
    })
