{{-- Settings > Risk categories: add, edit, deactivate; a category in use cannot be deleted. --}}
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('settings.index') }}">Settings</a><span aria-hidden="true">›</span><span>Risk categories</span>
                </nav>
                <h1 class="ak-title">Risk categories</h1>
                <p class="ak-sub">What the Regional Officer sets on each account opening. Add new ones when the SBP asks; "Compliance suggested" only hints that the desk should send the case to Compliance.</p>
            </div>
            <div class="ak-head-actions">
                <x-help.button topic="risk" /><a href="{{ route('settings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Settings</a></div>
        </div>
    </x-slot>

    <x-help.window guide="account-opening-workflow" topic="risk" />

    @include('settings.partials.ui-style')

    <div class="ak-page space-y-4">
        <x-status-message />
        @if ($errors->any())
            <div class="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        <section class="ak-card overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b bg-gray-50">
                    <th class="py-2 px-3">Level</th><th class="py-2 px-3">Category</th><th class="py-2 px-3">Compliance</th><th class="py-2 px-3">Status</th><th class="py-2 px-3">Used on</th><th class="py-2 px-3"></th>
                </tr></thead>
                <tbody>
                    @foreach ($categories as $category)
                        <tr class="border-b border-gray-100 align-top" data-risk-category="{{ $category->code }}">
                            <td class="py-2 px-3">{{ $category->level }}</td>
                            <td class="py-2 px-3"><b>{{ $category->name }}</b><div class="text-xs text-gray-500">{{ $category->code }}{{ $category->note ? ' · '.$category->note : '' }}</div></td>
                            <td class="py-2 px-3">{{ $category->requires_compliance ? 'Suggested' : '—' }}</td>
                            <td class="py-2 px-3"><span class="ak-status {{ $category->is_active ? 'ak-status-green' : 'ak-status-slate' }}">{{ $category->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td class="py-2 px-3">{{ $category->account_opening_requests_count }} {{ \Illuminate\Support\Str::plural('case', $category->account_opening_requests_count) }}</td>
                            <td class="py-2 px-3 text-right">
                                <details class="inline-block text-left">
                                    <summary class="cursor-pointer text-xs font-semibold text-blue-800">Edit</summary>
                                    <form method="POST" action="{{ route('settings.risk-categories.update', $category) }}" class="mt-2 grid w-[min(85vw,28rem)] gap-2 rounded-md border bg-gray-50 p-3 sm:grid-cols-2">
                                        @csrf @method('PUT')
                                        @include('settings.risk-categories._fields', ['category' => $category])
                                        <button type="submit" class="ak-btn ak-btn-sm ak-btn-primary w-fit">Save</button>
                                    </form>
                                    @if (! $category->account_opening_requests_count)
                                        <form method="POST" action="{{ route('settings.risk-categories.destroy', $category) }}" class="mt-1" x-data @submit="if (! confirm('Delete {{ addslashes($category->name) }}?')) $event.preventDefault()">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-xs font-semibold text-red-700">Delete</button>
                                        </form>
                                    @endif
                                </details>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="ak-card p-4">
            <h2 class="text-base font-bold">Add a category</h2>
            <form method="POST" action="{{ route('settings.risk-categories.store') }}" class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                @csrf
                @include('settings.risk-categories._fields', ['category' => null])
                <button type="submit" class="ak-btn ak-btn-primary w-fit">Add</button>
            </form>
        </section>
    </div>
</x-app-layout>
