@props(['mobile' => false])

{{-- Top bar bell (issue #287): unread count, the latest ten, mark all read. Refreshes every minute without a reload. --}}
<div data-notification-bell class="relative {{ $mobile ? '' : 'ms-3' }}"
    x-data="{
        open: false,
        unread: {{ (int) auth()->user()->unreadNotifications()->count() }},
        items: [],
        loaded: false,
        async refresh() {
            try {
                const response = await fetch(@js(route('notifications.feed')), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                if (! response.ok) { return; }
                const data = await response.json();
                this.unread = data.unread;
                this.items = data.items;
                this.loaded = true;
            } catch (error) {}
        },
        async readAll() {
            await fetch(@js(route('notifications.read-all')), { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' } });
            this.refresh();
        },
        badge() { return this.unread > 9 ? '9+' : String(this.unread); },
    }"
    x-init="refresh(); setInterval(() => refresh(), 60000)"
    @keydown.escape.window="open = false">
    <button type="button" @click="open = ! open; if (open) refresh()"
        class="relative inline-flex items-center justify-center rounded-full p-2 text-gray-500 hover:bg-gray-100 hover:text-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500"
        :aria-expanded="open" aria-haspopup="true"
        :aria-label="unread ? unread + ' unread notifications' : 'Notifications'">
        <svg class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
        </svg>
        <span x-show="unread > 0" x-cloak x-text="badge()" data-notification-count
            class="absolute -top-0.5 -right-0.5 min-w-[1.25rem] rounded-full bg-red-600 px-1 text-center text-[11px] font-semibold leading-5 text-white"></span>
    </button>

    <div x-show="open" x-cloak @click.outside="open = false" x-transition.opacity
        class="absolute right-0 z-50 mt-2 w-[22rem] max-w-[calc(100vw-1.5rem)] overflow-hidden rounded-lg border border-gray-200 bg-white shadow-lg">
        <div class="flex items-center justify-between border-b border-gray-100 px-4 py-2">
            <p class="text-sm font-semibold text-gray-800">Notifications</p>
            <button type="button" class="text-xs font-medium text-indigo-600 hover:underline disabled:text-gray-400 disabled:no-underline"
                :disabled="unread === 0" @click="readAll()">Mark all as read</button>
        </div>
        <ul class="max-h-96 divide-y divide-gray-100 overflow-y-auto">
            <template x-for="item in items" :key="item.id">
                <li>
                    <a :href="item.url" class="block px-4 py-2.5 hover:bg-gray-50" :class="item.read ? 'bg-white' : 'bg-indigo-50/60'">
                        <div class="flex items-start gap-2">
                            <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="item.read ? 'bg-transparent' : 'bg-indigo-600'"></span>
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900" x-text="item.title"></p>
                                <p class="truncate text-xs text-gray-600">
                                    <span class="font-mono" x-text="item.request_number"></span>
                                    <span x-show="item.customer_name" x-text="'· ' + item.customer_name"></span>
                                </p>
                                <p class="text-xs text-gray-500" x-show="item.reason" x-text="'Reason: ' + item.reason"></p>
                                <p class="text-xs text-gray-400"><span x-text="item.actor_name"></span> <span x-show="item.actor_name">·</span> <span x-text="item.ago"></span></p>
                            </div>
                        </div>
                    </a>
                </li>
            </template>
            <li x-show="loaded && items.length === 0" class="px-4 py-6 text-center text-sm text-gray-500">No notifications yet.</li>
        </ul>
        <a href="{{ route('notifications.index') }}" class="block border-t border-gray-100 px-4 py-2 text-center text-sm font-medium text-indigo-600 hover:bg-gray-50">View all</a>
    </div>
</div>
