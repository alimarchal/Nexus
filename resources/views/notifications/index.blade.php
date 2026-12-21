{{-- Every notification of the signed-in user (issue #287), newest first, filterable by read or unread. --}}
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <h1 class="ak-title">Notifications</h1>
                <p class="ak-sub">Account opening forms that need you, and what happened to forms you worked on.</p>
            </div>
            <div class="ak-head-actions">
                @if ($unread > 0)
                    <form method="POST" action="{{ route('notifications.read-all') }}">
                        @csrf
                        <button type="submit" class="ak-btn ak-btn-outline">Mark all as read</button>
                    </form>
                @endif
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')

    <div class="ak-page">
        <x-status-message />

        <nav class="mb-4 flex flex-wrap gap-2" aria-label="Filter notifications">
            @foreach (['all' => 'All', 'unread' => 'Unread ('.$unread.')', 'read' => 'Read'] as $key => $label)
                <a href="{{ route('notifications.index', $key === 'all' ? [] : ['filter' => $key]) }}"
                    @class(['rounded-full border px-3 py-1 text-sm', 'border-indigo-600 bg-indigo-600 text-white' => $filter === $key, 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' => $filter !== $key])
                    @if ($filter === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        <div class="overflow-hidden rounded-lg border border-gray-200 bg-white">
            <ul class="divide-y divide-gray-100">
                @forelse ($notifications as $notification)
                    <li>
                        <a href="{{ route('notifications.open', $notification->id) }}"
                            @class(['flex items-start gap-3 px-4 py-3 hover:bg-gray-50', 'bg-indigo-50/60' => $notification->read_at === null])>
                            <span @class(['mt-2 size-2 shrink-0 rounded-full', 'bg-indigo-600' => $notification->read_at === null, 'bg-transparent' => $notification->read_at !== null])></span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium text-gray-900">{{ $notification->data['title'] ?? 'Update' }}</p>
                                <p class="text-sm text-gray-600">
                                    <span class="font-mono">{{ $notification->data['request_number'] ?? '' }}</span>
                                    @if (! empty($notification->data['customer_name']))
                                        · {{ $notification->data['customer_name'] }}
                                    @endif
                                </p>
                                <p class="text-sm text-gray-600">{{ $notification->data['message'] ?? '' }}</p>
                                @if (! empty($notification->data['reason']))
                                    <p class="text-sm text-gray-500">Reason: {{ $notification->data['reason'] }}</p>
                                @endif
                            </div>
                            <time class="shrink-0 text-xs text-gray-400" datetime="{{ $notification->created_at?->toIso8601String() }}"
                                title="{{ $notification->created_at?->bank()->format('d-m-Y H:i') }}">{{ $notification->created_at?->diffForHumans() }}</time>
                        </a>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-gray-500">No notifications here.</li>
                @endforelse
            </ul>
        </div>

        <div class="mt-4">{{ $notifications->links() }}</div>
    </div>
</x-app-layout>
