{{--
    Settings > Database: export the database for a backup or to move it to another engine. Super admin or
    "export database backups" only.
--}}
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('settings.index') }}">Settings</a><span aria-hidden="true">›</span><span>Database</span>
                </nav>
                <h1 class="ak-title">Database export &amp; migrate</h1>
                <p class="ak-sub">Back up the whole database, or move it to another engine (MySQL / MariaDB ⇄ PostgreSQL ⇄ SQLite) with every row verified.</p>
            </div>
            <div class="ak-head-actions">
                <x-help.button topic="overview" />
                <a href="{{ route('settings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Settings</a>
            </div>
        </div>
    </x-slot>

    <x-help.window guide="database-export" topic="overview" />
    @include('settings.partials.ui-style')

    <div class="ak-page" x-data="{ format: 'portable', busy: false }">
        <x-status-message />

        <section class="ak-kpis" aria-label="Database">
            <div class="ak-kpi">
                <span class="ak-kpi-icon ak-tone-navy" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375" /></svg></span>
                <span class="ak-kpi-body"><span class="ak-kpi-label">Engine</span><span class="ak-kpi-value ak-kpi-value-sm" data-db-engine>{{ ['pgsql' => 'PostgreSQL', 'mysql' => 'MySQL', 'mariadb' => 'MariaDB', 'sqlite' => 'SQLite'][$driver] ?? $driver }} {{ \Illuminate\Support\Str::before($version, ' ') }}</span><span class="ak-kpi-hint">database {{ $database }}</span></span>
            </div>
            <div class="ak-kpi">
                <span class="ak-kpi-icon ak-tone-green" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3.375 19.5h17.25m-17.25 0a1.125 1.125 0 0 1-1.125-1.125M3.375 19.5h7.5c.621 0 1.125-.504 1.125-1.125m-9.75 0V5.625m0 12.75v-1.5c0-.621.504-1.125 1.125-1.125m18.375 2.625V5.625m0 12.75c0 .621-.504 1.125-1.125 1.125m1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125m0 3.75h-7.5A1.125 1.125 0 0 1 12 18.375m9.75-12.75c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125m19.5 0v1.5c0 .621-.504 1.125-1.125 1.125M2.25 5.625v1.5c0 .621.504 1.125 1.125 1.125m0 0h17.25" /></svg></span>
                <span class="ak-kpi-body"><span class="ak-kpi-label">Tables</span><span class="ak-kpi-value">{{ $tables->count() }}</span><span class="ak-kpi-hint">{{ number_format($tables->sum('rows')) }} rows</span></span>
            </div>
            <div class="ak-kpi">
                <span class="ak-kpi-icon ak-tone-amber" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg></span>
                <span class="ak-kpi-body"><span class="ak-kpi-label">Saved exports</span><span class="ak-kpi-value">{{ $exports->count() }}</span><span class="ak-kpi-hint">kept privately on the server</span></span>
            </div>
        </section>

        <div class="grid gap-5 lg:grid-cols-3 mt-5">
            <form method="POST" action="{{ route('settings.database.store') }}" class="ak-card p-5 lg:col-span-2" @submit="busy = true" data-db-export-form>
                @csrf
                <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">New export <x-help.info topic="formats" label="Which format" /></h2>

                <fieldset class="grid gap-3 sm:grid-cols-2 mt-3">
                    <legend class="sr-only">Format</legend>
                    <label class="block border rounded-lg p-4 cursor-pointer" :class="format === 'portable' ? 'border-blue-800 ring-2 ring-blue-100 bg-blue-50/40' : 'border-gray-300'">
                        <input type="radio" name="format" value="portable" x-model="format" class="me-2" checked>
                        <span class="font-bold">Portable (.zip) — migrate</span>
                        <span class="block text-sm text-gray-600 mt-1">For moving to another engine or a fresh server. Every table as JSON lines, with row counts and checksums that are checked when it is loaded (<code>db:import-portable</code>).</span>
                    </label>
                    <label class="block border rounded-lg p-4 cursor-pointer" :class="format === 'sql' ? 'border-blue-800 ring-2 ring-blue-100 bg-blue-50/40' : 'border-gray-300'">
                        <input type="radio" name="format" value="sql" x-model="format" class="me-2">
                        <span class="font-bold">SQL script (.sql) — phpMyAdmin style</span>
                        <span class="block text-sm text-gray-600 mt-1">CREATE TABLE, INSERT, indexes, foreign keys and sequences for the same engine ({{ $driver }}). Import it with phpMyAdmin, psql, mysql or sqlite3.</span>
                    </label>
                </fieldset>

                <div class="mt-4 space-y-2 text-sm">
                    <label class="flex items-center gap-2" x-show="format === 'portable'"><input type="hidden" name="files" value="0"><input type="checkbox" name="files" value="1"> Include uploaded files (signatures, scans, photographs) <x-help.info topic="files" label="Files" /></label>
                    <label class="flex items-center gap-2" x-show="format === 'sql'" x-cloak><input type="hidden" name="zip" value="0"><input type="checkbox" name="zip" value="1" checked> Compress the .sql into a .zip</label>
                    <label class="flex items-center gap-2"><input type="hidden" name="volatile" value="0"><input type="checkbox" name="volatile" value="1"> Include cache, sessions and job queues (not needed for a backup)</label>
                </div>

                <div class="mt-5 flex flex-wrap items-center gap-3">
                    <button type="submit" class="ak-btn ak-btn-primary" :disabled="busy" data-db-export>
                        <span x-show="! busy">Create export</span><span x-show="busy" x-cloak>Exporting… do not close this page</span>
                    </button>
                    <span class="text-sm text-gray-500">The file stays on the server until you download or delete it. Every export is logged.</span>
                </div>
            </form>

            <div class="ak-card p-5">
                <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">Move to another database <x-help.info topic="migrate" label="How to migrate" /></h2>
                <ol class="list-decimal ps-5 text-sm space-y-2 mt-3 text-gray-700">
                    <li>Create a <strong>Portable (.zip)</strong> export and download it.</li>
                    <li>On the new server set <code>DB_CONNECTION</code> etc. in <code>.env</code> to the new, empty database.</li>
                    <li>Run <code class="text-xs">php artisan db:import-portable export.zip --migrate --files</code></li>
                    <li>It creates the tables, loads every row in the right order, resets sequences and checks every table's count and checksum. Any difference is reported and the command fails.</li>
                </ol>
            </div>
        </div>

        <div class="ak-card p-5 mt-5">
            <h2 class="text-base font-bold text-gray-900">Saved exports</h2>
            <div class="overflow-x-auto mt-3">
                <table class="min-w-full text-sm" data-db-exports>
                    <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b"><th class="py-2 pr-3">File</th><th class="py-2 pr-3">Size</th><th class="py-2 pr-3">Created</th><th class="py-2"></th></tr></thead>
                    <tbody>
                        @forelse ($exports as $export)
                            <tr class="border-b border-gray-100 {{ session('exported') === $export['name'] ? 'bg-green-50' : '' }}">
                                <td class="py-2 pr-3 font-mono text-xs break-all">{{ $export['name'] }}</td>
                                <td class="py-2 pr-3 whitespace-nowrap">{{ $export['size'] }}</td>
                                <td class="py-2 pr-3 whitespace-nowrap">{{ $export['at'] }}</td>
                                <td class="py-2 text-right whitespace-nowrap">
                                    <a href="{{ route('settings.database.download', $export['name']) }}" class="ak-btn ak-btn-sm ak-btn-outline">Download</a>
                                    <form method="POST" action="{{ route('settings.database.destroy', $export['name']) }}" class="inline" x-data @submit="if (! confirm('Delete this export file?')) $event.preventDefault()">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="ak-btn ak-btn-sm ak-btn-danger-outline">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-3 text-gray-500">No exports yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <details class="ak-card p-5 mt-5">
            <summary class="font-bold cursor-pointer">Tables ({{ $tables->count() }})</summary>
            <div class="grid gap-x-6 sm:grid-cols-2 lg:grid-cols-3 mt-3 text-sm">
                @foreach ($tables as $table)
                    <div class="flex justify-between border-b border-gray-100 py-1"><span class="font-mono text-xs {{ $table['volatile'] ? 'text-gray-400' : '' }}">{{ $table['name'] }}</span><span class="ak-num">{{ number_format($table['rows']) }}</span></div>
                @endforeach
            </div>
        </details>
    </div>
</x-app-layout>
