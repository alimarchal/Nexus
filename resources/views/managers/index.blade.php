{{--
    Settings > User module > Division managers (/settings/user-module/managers). Same Apple-style list
    as Users: Spatie query-builder filters applied with Apply, removable chips, a sortable compact table and a
    pager (10 rows by default, 50, 100 or all). Removing a manager only ends the assignment; the user account is not touched.
--}}
@php
    $filters = $filters ?? [];
    $withFilters = fn (array $f) => request()->fullUrlWithQuery(['filter' => $f ?: null, 'page' => null]);
    $sortUrl = fn (string $field) => request()->fullUrlWithQuery(['sort' => $sort === $field ? '-'.$field : $field, 'page' => null]);
    $ariaSort = fn (string $field) => $sort === $field ? 'ascending' : ($sort === '-'.$field ? 'descending' : 'none');
    $sortMark = fn (string $field) => $sort === $field ? "\u{25B2}" : ($sort === '-'.$field ? "\u{25BC}" : '');
    $divisionNames = $divisions->pluck('name', 'id');
    $userNames = $users->pluck('name', 'id');
    $chipLabels = ['search' => 'Search', 'division_id' => 'Division', 'title' => 'Title', 'created_by_user_id' => 'Assigned by', 'created_at' => 'Assigned on',
        'manager_status' => "Manager's account", 'created_from' => 'Assigned from', 'created_to' => 'Assigned to'];
    $chipValue = fn (string $key, $value) => match ($key) {
        'division_id' => $divisionNames[$value] ?? $value,
        'created_by_user_id' => $userNames[$value] ?? $value,
        'manager_status' => $value === 'Yes' ? 'Active' : 'Suspended',
        'created_at', 'created_from', 'created_to' => rescue(fn () => \Illuminate\Support\Carbon::parse($value)->format('d M Y'), $value, false),
        default => $value,
    };
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('user.module') }}">User module</a><span aria-hidden="true">›</span><span>Division managers</span>
                </nav>
                <h1 class="ak-title">Division Managers</h1>
                <p class="ak-sub">The person who heads and approves for each head-office division.</p>
            </div>
            <div class="ak-head-actions">
                <x-filter-toggle panel="list-filters" :open="(bool) $filters" />
                <a href="{{ route('user.module') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Back</a>
                <button type="button" class="ak-btn ak-btn-outline" onclick="window.print()">Print</button>
                @can('create managers')
                    <a href="{{ route('managers.create') }}" class="ak-btn ak-btn-primary"><span aria-hidden="true">＋</span> Assign manager</a>
                @endcan
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')
    @include('settings.partials.apple-ui')

    <div class="ak-page apple-ui" x-data="managerList()">
        <div class="ak-print-head">
            <div class="ak-print-bank">The Bank of Azad Jammu &amp; Kashmir</div>
            <div class="ak-print-title">Division Managers</div>
        </div>

        <x-status-message />
        @if ($errors->any())
            <div class="ak-alert ak-alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="GET" action="{{ route('managers.index') }}" id="list-filters" data-filter-panel class="nexus-filter-surface print:hidden" @if (! $filters) hidden @endif
            x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
            @if (request('sort')) <input type="hidden" name="sort" value="{{ request('sort') }}"> @endif
            <div class="ak-filter-row ak-filter-row-users">
                <div class="ak-field">
                    <label for="f_search">Search</label>
                    <div class="ak-search">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                        <input id="f_search" type="search" name="filter[search]" value="{{ $filters['search'] ?? '' }}" autocomplete="off" placeholder="Manager, email, title or division">
                    </div>
                </div>
                <div class="ak-field">
                    <label for="filter_division_id">Division</label>
                    <select id="filter_division_id" name="filter[division_id]">
                        <option value="">All divisions</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected((string) ($filters['division_id'] ?? '') === (string) $division->id)>{{ $division->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ak-field">
                    <label for="filter_created_by_user_id">Assigned by</label>
                    <select id="filter_created_by_user_id" name="filter[created_by_user_id]">
                        <option value="">Anyone</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}" @selected((string) ($filters['created_by_user_id'] ?? '') === (string) $user->id)>{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>
                @include('settings.partials.per-page-field')
                <div class="ak-filter-buttons">
                    <a href="{{ route('managers.index') }}" class="ak-btn ak-btn-ghost" title="Remove every filter">&times; Clear</a>
                    <button type="submit" class="nexus-toolbar-action nexus-toolbar-primary" :disabled="busy">
                        <span x-show="!busy">Apply</span><span x-show="busy" x-cloak>Searching…</span>
                    </button>
                </div>
            </div>
            <div class="ak-filter-advanced ak-filter-advanced-users">
                <div class="ak-field">
                    <label for="f_manager_status">Manager's account</label>
                    <select id="f_manager_status" name="filter[manager_status]">
                        <option value="">Any</option>
                        <option value="Yes" @selected(($filters['manager_status'] ?? '') === 'Yes')>Active</option>
                        <option value="No" @selected(($filters['manager_status'] ?? '') === 'No')>Suspended</option>
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_created_from">Assigned from</label>
                    <input id="f_created_from" type="date" name="filter[created_from]" value="{{ $filters['created_from'] ?? '' }}">
                </div>
                <div class="ak-field">
                    <label for="f_created_to">Assigned to</label>
                    <input id="f_created_to" type="date" name="filter[created_to]" value="{{ $filters['created_to'] ?? '' }}">
                </div>
            </div>
        </form>

        <section class="ak-card" aria-label="Division managers">
            @if ($filters)
                <div class="ak-chips" aria-label="Active filters">
                    <span class="ak-chips-label">Filtered by</span>
                    @foreach ($filters as $key => $value)
                        <a href="{{ $withFilters(\Illuminate\Support\Arr::except($filters, $key)) }}" class="ak-chip" aria-label="Remove filter {{ $chipLabels[$key] ?? $key }}">
                            <b>{{ $chipLabels[$key] ?? \Illuminate\Support\Str::headline($key) }}:</b> {{ $chipValue($key, $value) }} <span aria-hidden="true">×</span>
                        </a>
                    @endforeach
                    <a href="{{ route('managers.index') }}" class="ak-chips-clear">Clear all</a>
                </div>
            @endif

            @if ($managers->count() > 0)
                <div class="ak-table-wrap" x-data="{
                        compact: (() => { try { return localStorage.getItem('managers-density') !== 'comfortable'; } catch (e) { return true; } })(),
                        setDensity(v) { this.compact = v; try { localStorage.setItem('managers-density', v ? 'compact' : 'comfortable'); } catch (e) {} }
                    }">
                    <div class="ak-dt-toolbar">
                        <p><b>{{ number_format($managers->total()) }}</b> {{ \Illuminate\Support\Str::plural('manager', $managers->total()) }}</p>
                        <div class="ak-seg ak-seg-sm" role="group" aria-label="Row density">
                            <button type="button" @click="setDensity(false)" :aria-pressed="!compact" :class="!compact && 'is-on'">Comfortable</button>
                            <button type="button" @click="setDensity(true)" :aria-pressed="compact" :class="compact && 'is-on'">Compact</button>
                        </div>
                    </div>
                    <div class="ak-dt-scroll" :class="compact && 'is-compact'" tabindex="0" aria-label="Division managers table">
                        <table class="ak-dt">
                            <caption class="sr-only">Division managers, {{ $managers->total() }} results</caption>
                            <thead>
                                <tr>
                                    <th scope="col" class="ak-c" style="width:48px">#</th>
                                    <th scope="col" aria-sort="{{ $ariaSort('division') }}"><a href="{{ $sortUrl('division') }}">Division <span aria-hidden="true">{{ $sortMark('division') }}</span></a></th>
                                    <th scope="col" aria-sort="{{ $ariaSort('manager') }}"><a href="{{ $sortUrl('manager') }}">Manager <span aria-hidden="true">{{ $sortMark('manager') }}</span></a></th>
                                    <th scope="col" aria-sort="{{ $ariaSort('title') }}"><a href="{{ $sortUrl('title') }}">Title <span aria-hidden="true">{{ $sortMark('title') }}</span></a></th>
                                    <th scope="col" aria-sort="{{ $ariaSort('created_at') }}"><a href="{{ $sortUrl('created_at') }}">Assigned <span aria-hidden="true">{{ $sortMark('created_at') }}</span></a></th>
                                    <th scope="col" class="ak-c ak-sticky-end"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($managers as $manager)
                                    @php($label = trim(($manager->managerUser->name ?? 'Unknown user').' — '.($manager->division->name ?? 'no division')))
                                    <tr>
                                        <td class="ak-c ak-muted">{{ $managers->firstItem() + $loop->index }}</td>
                                        <td data-label="Division">
                                            <span class="ak-strong">{{ $manager->division->name ?? '—' }}</span>
                                            @if ($manager->division?->short_name)<div class="ak-muted ak-hide-compact">{{ $manager->division->short_name }}</div>@endif
                                        </td>
                                        <td data-label="Manager">
                                            @if ($manager->managerUser)
                                                @can('view users')
                                                    <a href="{{ route('users.show', $manager->managerUser) }}" class="ak-primary-link">{{ $manager->managerUser->name }}</a>
                                                @else
                                                    <span class="ak-strong">{{ $manager->managerUser->name }}</span>
                                                @endcan
                                                <div class="ak-muted">{{ $manager->managerUser->email }}</div>
                                            @else
                                                <span class="ak-muted">—</span>
                                            @endif
                                        </td>
                                        <td data-label="Title">{{ $manager->title ?: '—' }}</td>
                                        <td class="ak-mono" data-label="Assigned">
                                            {{ $manager->created_at?->format('d M Y') ?? '—' }}
                                            <div class="ak-muted ak-hide-compact">{{ $manager->createdBy ? 'by '.$manager->createdBy->name : '' }}</div>
                                        </td>
                                        <td class="ak-sticky-end" data-label="">
                                            <div class="ak-actions">
                                                <span class="ak-slot">
                                                    @can('edit managers')
                                                        <a href="{{ route('managers.edit', $manager) }}" class="ak-icon" title="Edit" aria-label="Edit {{ $label }}">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m16.86 4.49 2.65 2.65M4 20l4.2-.9 10.9-10.9a1.9 1.9 0 0 0-2.7-2.7L5.5 16.4 4 20Z" /></svg>
                                                        </a>
                                                    @endcan
                                                </span>
                                                <span class="ak-slot">
                                                    @can('delete managers')
                                                        <form method="POST" action="{{ route('managers.destroy', $manager) }}" @submit.prevent="askRemove($el, @js($label))">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="ak-icon ak-icon-danger" title="Remove manager" aria-label="Remove manager {{ $label }}">
                                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M22 10.5h-6m-2.25-4.125a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM4 19.235v-.11a6.375 6.375 0 0 1 12.75 0v.109A12.318 12.318 0 0 1 10.374 21c-2.331 0-4.512-.645-6.374-1.766Z" /></svg>
                                                            </button>
                                                        </form>
                                                    @endcan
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
                    <p>Showing <b>{{ number_format($managers->firstItem()) }}–{{ number_format($managers->lastItem()) }}</b> of <b>{{ number_format($managers->total()) }}</b> managers</p>
                    <div class="ak-pager-right"><div>{{ $managers->onEachSide(1)->links() }}</div></div>
                </div>
            @else
                <div class="ak-empty">
                    <h2>{{ $filters ? 'No managers match these filters' : 'No division managers yet' }}</h2>
                    <p>{{ $filters ? 'Remove a filter or search with part of a name.' : 'Assign the person who heads each division.' }}</p>
                    <div style="display:flex; gap:8px; justify-content:center; flex-wrap:wrap">
                        @if ($filters)<a href="{{ route('managers.index') }}" class="ak-btn ak-btn-outline">Clear filters</a>@endif
                        @can('create managers') <a href="{{ route('managers.create') }}" class="ak-btn ak-btn-primary">＋ Assign manager</a> @endcan
                    </div>
                </div>
            @endif
        </section>

        <div class="uf-modal" x-show="confirm.open" x-cloak style="display:none" @keydown.escape.window="confirm.open = false" role="dialog" aria-modal="true" aria-labelledby="mg-confirm-title">
            <div class="uf-modal-bg" x-show="confirm.open" x-transition.opacity @click="confirm.open = false"></div>
            <div class="uf-modal-box" x-show="confirm.open" x-transition>
                <div class="uf-modal-body">
                    <span class="uf-modal-icon ak-pill-red" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.01" /></svg>
                    </span>
                    <div>
                        <h3 id="mg-confirm-title">Remove this manager?</h3>
                        <p style="margin:8px 0 0; font-size:14px; color:#334155"><b x-text="confirm.name"></b> will no longer be the division manager. The user account itself is not affected.</p>
                    </div>
                </div>
                <div class="uf-modal-foot">
                    <button type="button" class="ak-btn ak-btn-outline" @click="confirm.open = false">Cancel</button>
                    <button type="button" class="ak-btn ak-btn-danger-outline" @click="runConfirm()" :disabled="confirm.busy" x-text="confirm.busy ? 'Removing…' : 'Remove manager'"></button>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            function managerList() {
                return {
                    confirm: { open: false, name: '', busy: false, form: null },
                    askRemove(form, name) { this.confirm = { open: true, name, busy: false, form }; },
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
