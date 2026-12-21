<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('aksic.index') }}">AKSIC Loan Cases</a><span aria-hidden="true">›</span><span aria-current="page">Imports</span>
                </nav>
                <h1 class="ak-title">Excel imports</h1>
                <p class="ak-sub">Every uploaded file runs in the background; open one to see its progress and skipped rows.</p>
            </div>
            <a href="{{ route('aksic.index') }}" class="nexus-toolbar-action px-4 text-sm font-medium"><span aria-hidden="true">←</span> Back to cases</a>
        </div>
    </x-slot>

    @include('aksics._ui-style')

    <div class="ak-page">
        <div class="ak-card ak-table-wrap">
            <table class="ak-dt">
                <caption class="sr-only">AKSIC Excel imports</caption>
                <thead>
                    <tr><th>#</th><th>File</th><th>Uploaded</th><th>By</th><th>Status</th><th>Imported</th><th>Skipped</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($imports as $import)
                        <tr>
                            <td>{{ $import->id }}</td>
                            <td>{{ $import->original_name }}</td>
                            <td>{{ $import->created_at->format('d.m.Y H:i') }}</td>
                            <td>{{ $import->user?->name }}</td>
                            <td>{{ ucfirst($import->status) }}@if (! $import->isFinished()) ({{ $import->percent() }}%)@endif</td>
                            <td>{{ number_format($import->imported) }}</td>
                            <td>{{ number_format($import->skipped) }}</td>
                            <td><a class="ak-btn ak-btn-outline ak-btn-sm" href="{{ route('aksic-imports.show', $import) }}">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" style="padding:24px;text-align:center">No imports yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div style="margin-top:12px">{{ $imports->links() }}</div>
    </div>
</x-app-layout>
