{{--
    Settings > Designations (/settings/designations): job titles shown with a person's name on every audit entry.
    Same Apple-style list as the User module: Active / Inactive tabs, search, chips, a sortable compact table
    and a pager. A designation is deactivated with the power icon; only one nobody holds can be deleted.
--}}
@php
    $filters = $filters ?? [];
    $tab = $filters['status'] ?? '';
    $withFilters = fn (array $f) => request()->fullUrlWithQuery(['filter' => $f ?: null, 'page' => null]);
    $tabUrl = function (string $status) use ($filters, $withFilters) {
        $f = \Illuminate\Support\Arr::except($filters, ['status']);
        if ($status !== '') {
            $f['status'] = $status;
        }

        return $withFilters($f);
    };
    $sortUrl = fn (string $field) => request()->fullUrlWithQuery(['sort' => $sort === $field ? '-'.$field : $field, 'page' => null]);
    $ariaSort = fn (string $field) => $sort === $field ? 'ascending' : ($sort === '-'.$field ? 'descending' : 'none');
    $sortMark = fn (string $field) => $sort === $field ? "\u{25B2}" : ($sort === '-'.$field ? "\u{25BC}" : '');
    $chips = \Illuminate\Support\Arr::except($filters, ['status']);
    $chipLabels = ['search' => 'Search', 'users' => 'Held by', 'created_from' => 'Added from', 'created_to' => 'Added to'];
    $chipValue = fn (string $key, $value) => match ($key) {
        'users' => $value === 'none' ? 'Nobody' : 'At least one user',
        'created_from', 'created_to' => rescue(fn () => \Illuminate\Support\Carbon::parse($value)->format('d M Y'), $value, false),
        default => $value,
    };
@endphp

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
                <x-filter-toggle panel="list-filters" :open="(bool) $chips" />
                <x-help.button topic="designations" />
                <a href="{{ route('settings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Settings</a>
                <a href="{{ route('settings.designations.create') }}" class="ak-btn ak-btn-primary"><span aria-hidden="true">＋</span> Add designation</a>
            </div>
        </div>
    </x-slot>

    <x-help.window guide="account-opening-workflow" topic="designations" />

    @include('settings.partials.ui-style')
    @include('settings.partials.apple-ui')

    <div class="ak-page apple-ui" x-data="designationList()">
        <x-status-message />
        @if ($errors->any())
            <div class="ak-alert ak-alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="GET" action="{{ route('settings.designations.index') }}" id="list-filters" data-filter-panel class="nexus-filter-surface print:hidden" @if (! $chips) hidden @endif
            x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
            @if ($tab !== '') <input type="hidden" name="filter[status]" value="{{ $tab }}"> @endif
            @if (request('sort')) <input type="hidden" name="sort" value="{{ request('sort') }}"> @endif
            <div class="ak-filter-row ak-filter-row-users">
                <div class="ak-field">
                    <label for="f_search">Search</label>
                    <div class="ak-search">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                        <input id="f_search" type="search" name="filter[search]" value="{{ $filters['search'] ?? '' }}" autocomplete="off" placeholder="Designation name">
                    </div>
                </div>
                <div class="ak-field">
                    <label for="f_users">Held by</label>
                    <select id="f_users" name="filter[users]">
                        <option value="">Anyone or nobody</option>
                        <option value="some" @selected(($filters['users'] ?? '') === 'some')>At least one user</option>
                        <option value="none" @selected(($filters['users'] ?? '') === 'none')>Nobody</option>
                    </select>
                </div>
                @include('settings.partials.per-page-field')
                <div class="ak-filter-buttons">
                    <a href="{{ route('settings.designations.index') }}" class="ak-btn ak-btn-ghost" title="Remove every filter">&times; Clear</a>
                    <button type="submit" class="nexus-toolbar-action nexus-toolbar-primary" :disabled="busy">
                        <span x-show="!busy">Apply</span><span x-show="busy" x-cloak>Searching…</span>
                    </button>
                </div>
            </div>
            <div class="ak-filter-advanced ak-filter-advanced-users">
                <div class="ak-field">
                    <label for="f_created_from">Added from</label>
                    <input id="f_created_from" type="date" name="filter[created_from]" value="{{ $filters['created_from'] ?? '' }}">
                </div>
                <div class="ak-field">
                    <label for="f_created_to">Added to</label>
                    <input id="f_created_to" type="date" name="filter[created_to]" value="{{ $filters['created_to'] ?? '' }}">
                </div>
            </div>
        </form>

        <section class="ak-card" aria-label="Designations">
            <div class="ak-tabs" role="tablist">
                @foreach (['' => ['All', $statusCounts['active'] + $statusCounts['inactive']], 'active' => ['Active', $statusCounts['active']], 'inactive' => ['Inactive', $statusCounts['inactive']]] as $key => [$label, $count])
                    <a href="{{ $tabUrl($key) }}" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" class="ak-tab {{ $tab === $key ? 'is-active' : '' }}">
                        {{ $label }} <span class="ak-count">{{ number_format($count) }}</span>
                    </a>
                @endforeach
            </div>

            @if ($chips)
                <div class="ak-chips" aria-label="Active filters">
                    <span class="ak-chips-label">Filtered by</span>
                    @foreach ($chips as $key => $value)
                        <a href="{{ $withFilters(\Illuminate\Support\Arr::except($filters, $key)) }}" class="ak-chip" aria-label="Remove filter {{ $chipLabels[$key] ?? $key }}">
                            <b>{{ $chipLabels[$key] ?? \Illuminate\Support\Str::headline($key) }}:</b> {{ $chipValue($key, $value) }} <span aria-hidden="true">×</span>
                        </a>
                    @endforeach
                    <a href="{{ $withFilters(\Illuminate\Support\Arr::only($filters, ['status'])) }}" class="ak-chips-clear">Clear all</a>
                </div>
            @endif

            @if ($designations->count() > 0)
                <div class="ak-table-wrap" x-data="{
                        compact: (() => { try { return localStorage.getItem('designations-density') !== 'comfortable'; } catch (e) { return true; } })(),
                        setDensity(v) { this.compact = v; try { localStorage.setItem('designations-density', v ? 'compact' : 'comfortable'); } catch (e) {} }
                    }">
                    <div class="ak-dt-toolbar">
                        <p><b>{{ number_format($designations->total()) }}</b> {{ \Illuminate\Support\Str::plural('designation', $designations->total()) }}</p>
                        <div class="ak-seg ak-seg-sm" role="group" aria-label="Row density">
                            <button type="button" @click="setDensity(false)" :aria-pressed="!compact" :class="!compact && 'is-on'">Comfortable</button>
                            <button type="button" @click="setDensity(true)" :aria-pressed="compact" :class="compact && 'is-on'">Compact</button>
                        </div>
                    </div>
                    <div class="ak-dt-scroll" :class="compact && 'is-compact'" tabindex="0" aria-label="Designations table">
                        <table class="ak-dt">
                            <caption class="sr-only">Designations, {{ $designations->total() }} results</caption>
                            <thead>
                                <tr>
                                    <th scope="col" class="ak-c" style="width:48px">#</th>
                                    <th scope="col" aria-sort="{{ $ariaSort('name') }}"><a href="{{ $sortUrl('name') }}">Designation <span aria-hidden="true">{{ $sortMark('name') }}</span></a></th>
                                    <th scope="col" class="ak-num" aria-sort="{{ $ariaSort('users') }}"><a href="{{ $sortUrl('users') }}">Users <span aria-hidden="true">{{ $sortMark('users') }}</span></a></th>
                                    <th scope="col" aria-sort="{{ $ariaSort('created_at') }}"><a href="{{ $sortUrl('created_at') }}">Added <span aria-hidden="true">{{ $sortMark('created_at') }}</span></a></th>
                                    <th scope="col">Status</th>
                                    <th scope="col" class="ak-c ak-sticky-end"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($designations as $designation)
                                    <tr data-designation="{{ $designation->id }}">
                                        <td class="ak-c ak-muted">{{ $designations->firstItem() + $loop->index }}</td>
                                        <td data-label="Designation"><span class="ak-strong">{{ $designation->name }}</span></td>
                                        <td class="ak-num" data-label="Users">
                                            @if ($designation->users_count)
                                                <a href="{{ route('users.index', ['filter' => ['designation_id' => $designation->id]]) }}" class="ak-primary-link" title="Show the users who hold it">{{ number_format($designation->users_count) }}</a>
                                            @else
                                                <span class="ak-muted">0</span>
                                            @endif
                                        </td>
                                        <td class="ak-mono" data-label="Added">{{ $designation->created_at?->format('d M Y') ?? '—' }}</td>
                                        <td data-label="Status">
                                            <span class="ak-status {{ $designation->is_active ? 'ak-status-green' : 'ak-status-slate' }}"><i aria-hidden="true"></i>{{ $designation->is_active ? 'Active' : 'Inactive' }}</span>
                                        </td>
                                        <td class="ak-sticky-end" data-label="">
                                            <div class="ak-actions">
                                                <a href="{{ route('settings.designations.edit', $designation) }}" class="ak-icon" title="Edit" aria-label="Edit {{ $designation->name }}">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m16.86 4.49 2.65 2.65M4 20l4.2-.9 10.9-10.9a1.9 1.9 0 0 0-2.7-2.7L5.5 16.4 4 20Z" /></svg>
                                                </a>
                                                <form method="POST" action="{{ route('settings.designations.toggle-active', $designation) }}" @submit.prevent="askToggle($el, @js($designation->name), {{ $designation->is_active ? 'true' : 'false' }}, {{ (int) $designation->users_count }})">
                                                    @csrf
                                                    @if ($designation->is_active)
                                                        <button type="submit" class="ak-icon ak-icon-danger" title="Deactivate" aria-label="Deactivate {{ $designation->name }}">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M18.36 6.64A9 9 0 1 1 5.64 6.64M12 3v9" /></svg>
                                                        </button>
                                                    @else
                                                        <button type="submit" class="ak-icon" style="color:#15803d" title="Activate" aria-label="Activate {{ $designation->name }}">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                                                        </button>
                                                    @endif
                                                </form>
                                                <span class="ak-slot">
                                                    @unless ($designation->users_count)
                                                        <form method="POST" action="{{ route('settings.designations.destroy', $designation) }}" @submit.prevent="askDelete($el, @js($designation->name))">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="ak-icon ak-icon-danger" title="Delete (held by nobody)" aria-label="Delete {{ $designation->name }}">
                                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.35 9m-4.78 0L9.26 9m9.97-3.21c.34.05.68.11 1.02.17m-1.02-.17L18.16 19.67A2.25 2.25 0 0 1 15.92 21.75H8.08a2.25 2.25 0 0 1-2.24-2.08L4.77 5.79m14.46 0a48.1 48.1 0 0 0-3.48-.4m-12 .57c.34-.06.68-.12 1.02-.17m0 0a48.1 48.1 0 0 1 3.48-.4m7.5 0v-.92c0-1.18-.91-2.16-2.09-2.2a51.96 51.96 0 0 0-3.32 0c-1.18.04-2.09 1.02-2.09 2.2v.92m7.5 0a48.67 48.67 0 0 0-7.5 0" /></svg>
                                                            </button>
                                                        </form>
                                                    @endunless
                                                </span>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="ak-pager">
                    <p>Showing <b>{{ number_format($designations->firstItem()) }}–{{ number_format($designations->lastItem()) }}</b> of <b>{{ number_format($designations->total()) }}</b> designations</p>
                    <div class="ak-pager-right"><div>{{ $designations->onEachSide(1)->links() }}</div></div>
                </div>
            @else
                <div class="ak-empty">
                    <h2>{{ $chips || $tab ? 'No designations match these filters' : 'No designations yet' }}</h2>
                    <p>{{ $chips || $tab ? 'Remove a filter to see more.' : 'Add the job titles your staff hold.' }}</p>
                    <div style="display:flex; gap:8px; justify-content:center; flex-wrap:wrap">
                        @if ($chips || $tab)<a href="{{ route('settings.designations.index') }}" class="ak-btn ak-btn-outline">Clear filters</a>@endif
                        <a href="{{ route('settings.designations.create') }}" class="ak-btn ak-btn-primary">＋ Add designation</a>
                    </div>
                </div>
            @endif
        </section>

        <div class="uf-modal" x-show="confirm.open" x-cloak style="display:none" @keydown.escape.window="confirm.open = false" role="dialog" aria-modal="true" aria-labelledby="dg-confirm-title">
            <div class="uf-modal-bg" x-show="confirm.open" x-transition.opacity @click="confirm.open = false"></div>
            <div class="uf-modal-box" x-show="confirm.open" x-transition>
                <div class="uf-modal-body">
                    <span class="uf-modal-icon" :class="confirm.danger ? 'ak-pill-red' : 'ak-tone-green'" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.01" /></svg>
                    </span>
                    <div>
                        <h3 id="dg-confirm-title" x-text="confirm.title"></h3>
                        <p style="margin:8px 0 0; font-size:14px; color:#334155" x-text="confirm.message"></p>
                    </div>
                </div>
                <div class="uf-modal-foot">
                    <button type="button" class="ak-btn ak-btn-outline" @click="confirm.open = false">Cancel</button>
                    <button type="button" class="ak-btn" :class="confirm.danger ? 'ak-btn-danger-outline' : 'ak-btn-primary'" @click="runConfirm()" :disabled="confirm.busy" x-text="confirm.busy ? 'Working…' : confirm.button"></button>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            function designationList() {
                return {
                    confirm: { open: false, title: '', message: '', button: '', danger: false, busy: false, form: null },
                    ask(form, title, message, button, danger) { this.confirm = { open: true, title, message, button, danger, busy: false, form }; },
                    askToggle(form, name, isActive, users) {
                        this.ask(form,
                            (isActive ? 'Deactivate ' : 'Activate ') + name + '?',
                            isActive
                                ? (users ? users + ' user(s) hold this designation and will keep it, but it can no longer be assigned to anyone else.' : 'It will no longer be offered when adding or editing users.')
                                : 'It will be offered again when adding or editing users.',
                            isActive ? 'Deactivate' : 'Activate',
                            isActive);
                    },
                    askDelete(form, name) {
                        this.ask(form, 'Delete ' + name + '?', 'Nobody holds this designation, so it can be deleted permanently. This cannot be undone.', 'Delete designation', true);
                    },
                    runConfirm() {
                        if (this.confirm.busy || !this.confirm.form) return;
                        this.confirm.busy = true;
                        this.confirm.form.submit();
                    },
                };
            }
        </script>
    @endpush
</x-app-layout>
