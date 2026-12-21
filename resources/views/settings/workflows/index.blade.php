{{-- Settings > Workflows: each workflow with its versions (draft, published, retired) and their change notes. --}}
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('settings.index') }}">Settings</a><span aria-hidden="true">›</span><span>Workflows</span>
                </nav>
                <h1 class="ak-title">Workflows</h1>
                <p class="ak-sub">The route each case follows: stages, who acts in them, and the actions between them. Changes are made in a draft and published with a note.</p>
            </div>
            <div class="ak-head-actions">
                <x-help.button topic="editor" />
                <a href="{{ route('settings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Settings</a>
            </div>
        </div>
    </x-slot>

    <x-help.window guide="account-opening-workflow" topic="editor" />

    @include('settings.partials.ui-style')

    <div class="ak-page space-y-4">
        <x-status-message />

        @foreach ($definitions as $definition)
            @php($draft = $definition->versions->firstWhere('status', \App\Models\WorkflowVersion::STATUS_DRAFT))
            <section class="ak-card p-4" data-definition="{{ $definition->key }}">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-bold">{{ $definition->name }}</h2>
                        <p class="text-xs text-gray-500">Key {{ $definition->key }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($definition->activeVersion)
                            <a href="{{ route('settings.workflows.show', $definition->active_version_id) }}" class="ak-btn ak-btn-outline">View published</a>
                        @endif
                        @if ($draft)
                            <a href="{{ route('settings.workflows.show', $draft) }}" class="ak-btn ak-btn-primary">Open draft (version {{ $draft->number }})</a>
                        @else
                            <form method="POST" action="{{ route('settings.workflows.draft', $definition) }}">
                                @csrf
                                <button type="submit" class="ak-btn ak-btn-primary">Edit (make a draft)</button>
                            </form>
                        @endif
                    </div>
                </div>

                <div class="mt-3 overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b bg-gray-50"><th class="py-2 px-3">Version</th><th class="py-2 px-3">Status</th><th class="py-2 px-3">Published</th><th class="py-2 px-3">Change note</th><th class="py-2 px-3"></th></tr></thead>
                        <tbody>
                            @foreach ($definition->versions as $version)
                                <tr class="border-b border-gray-100 align-top">
                                    <td class="py-2 px-3 font-semibold">Version {{ $version->number }}</td>
                                    <td class="py-2 px-3"><span class="ak-status {{ ['published' => 'ak-status-green', 'draft' => 'ak-status-amber'][$version->status] ?? 'ak-status-slate' }}">{{ ucfirst($version->status) }}</span></td>
                                    <td class="py-2 px-3 whitespace-nowrap">{{ $version->published_at?->bank()->format('d.m.Y H:i') ?? '—' }}<div class="text-xs text-gray-500">{{ $version->publisher?->name }}</div></td>
                                    <td class="py-2 px-3">{{ $version->change_note ?? '—' }}</td>
                                    <td class="py-2 px-3 text-right"><a href="{{ route('settings.workflows.show', $version) }}" class="ak-btn ak-btn-sm ak-btn-outline">Open</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
    </div>
</x-app-layout>
