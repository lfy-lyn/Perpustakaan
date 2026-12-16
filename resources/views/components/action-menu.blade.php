<div
    x-data="{
        open: false,
        menuStyle: 'top: 0px; left: 0px;',
        toggleMenu() {
            this.open = !this.open

            if (!this.open) {
                return
            }

            this.$nextTick(() => {
                const trigger = this.$refs.trigger.getBoundingClientRect()
                const menu = this.$refs.menu
                const gap = 8
                const belowSpace = window.innerHeight - trigger.bottom
                const aboveSpace = trigger.top
                const openAbove = belowSpace < menu.offsetHeight + gap && aboveSpace > belowSpace
                const top = openAbove
                    ? Math.max(gap, trigger.top - menu.offsetHeight - gap)
                    : Math.min(trigger.bottom + gap, window.innerHeight - menu.offsetHeight - gap)
                const left = Math.max(
                    gap,
                    Math.min(trigger.right - menu.offsetWidth, window.innerWidth - menu.offsetWidth - gap),
                )

                this.menuStyle = 'top: ' + top + 'px; left: ' + left + 'px;'
            })
        },
    }"
    @keydown.escape.window="open = false"
    class="relative inline-flex"
>
    <button
        type="button"
        x-ref="trigger"
        @click.stop="toggleMenu()"
        :aria-expanded="open"
        aria-haspopup="true"
        aria-label="Buka menu tindakan"
        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-600 shadow-sm transition hover:bg-gray-50 hover:text-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
    >
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor" class="h-5 w-5">
            <circle cx="12" cy="5" r="1.5" />
            <circle cx="12" cy="12" r="1.5" />
            <circle cx="12" cy="19" r="1.5" />
        </svg>
    </button>

    <template x-teleport="body">
        <div
            x-ref="menu"
            x-cloak
            x-show="open"
            @click.outside="open = false"
            @click="open = false"
            :style="menuStyle"
            class="fixed z-50 max-h-[calc(100vh-1rem)] w-44 overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 shadow-lg"
        >
            {{ $slot }}
        </div>
    </template>
</div>
