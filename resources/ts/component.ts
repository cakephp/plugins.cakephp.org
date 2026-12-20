import type { AlpineComponent } from 'alpinejs'

// Give standalone factories Alpine's contextual types before Alpine.data() registers them.
export function component<T extends object>(data: AlpineComponent<T>): T {
    return data
}
