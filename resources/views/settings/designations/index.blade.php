{{-- Settings > Designations: job titles shown with a person's name on every audit entry. --}}
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('settings.index') }}">Settings</a><span aria-hidden="true">›</span><span>Designations</span>
                </nav>
                <h1 class="ak-title">Designations</h1>
                <p class="ak-sub">Job titles. A user's designation is saved with every action they take, so the audit trail shows who they were at the time.</p>
            </div>
            <div class="ak-head-actions">
                <x-help.button topic="designations" /><a href="{{ route('settings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Settings</a></div>
        </div>
    </x-slot>

    <x-help.window guide="account-opening-workflow" topic="designations" />

    @include('settings.partials.ui-style')

    <div class="ak-page space-y-4">
        <x-status-message />
        @if ($errors->any())
            <div class="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        <section class="ak-card overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b bg-gray-50"><th class="py-2 px-3">Designation</th><th class="py-2 px-3">Status</th><th class="py-2 px-3">Users</th><th class="py-2 px-3"></th></tr></thead>
                <tbody>
                    @forelse ($designations as $designation)
                        <tr class="border-b border-gray-100 align-top" data-designation="{{ $designation->id }}">
                            <td class="py-2 px-3 font-semibold">{{ $designation->name }}</td>
                            <td class="py-2 px-3"><span class="ak-status {{ $designation->is_active ? 'ak-status-green' : 'ak-status-slate' }}">{{ $designation->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td class="py-2 px-3">{{ $designation->users_count }}</td>
                            <td class="py-2 px-3 text-right">
                                <details class="inline-block text-left">
                                    <summary class="cursor-pointer text-xs font-semibold text-blue-800">Edit</summary>
                                    <form method="POST" action="{{ route('settings.designations.update', $designation) }}" class="mt-2 flex w-[min(85vw,24rem)] flex-wrap items-end gap-2 rounded-md border bg-gray-50 p-3">
                                        @csrf @method('PUT')
                                        <input name="name" required maxlength="120" value="{{ $designation->name }}" class="min-w-0 flex-1 rounded-md border-gray-300 text-sm" aria-label="Name">
                                        <label class="flex items-center gap-1 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($designation->is_active)> Active</label>
                                        <button type="submit" class="ak-btn ak-btn-sm ak-btn-primary">Save</button>
                                    </form>
                                    @if (! $designation->users_count)
                                        <form method="POST" action="{{ route('settings.designations.destroy', $designation) }}" class="mt-1" x-data @submit="if (! confirm('Delete {{ addslashes($designation->name) }}?')) $event.preventDefault()">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-xs font-semibold text-red-700">Delete</button>
                                        </form>
                                    @endif
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 px-3 text-center text-gray-500">No designations yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="ak-card p-4">
            <h2 class="text-base font-bold">Add a designation</h2>
            <form method="POST" action="{{ route('settings.designations.store') }}" class="mt-2 flex flex-wrap items-end gap-2">
                @csrf
                <input name="name" required maxlength="120" class="min-w-0 flex-1 rounded-md border-gray-300 text-sm" placeholder="e.g. Branch Manager" aria-label="Name">
                <input type="hidden" name="is_active" value="1">
                <button type="submit" class="ak-btn ak-btn-primary">Add</button>
            </form>
        </section>
    </div>
</x-app-layout>
