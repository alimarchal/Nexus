{{--
    Settings > User module > Users (/settings/user-module/users). Same layout as the Suppliers list:
    Active / Suspended tabs (no KPI cards), compact rows by default, one search box, removable filter chips, a sortable
    dense table (comfortable / compact), bulk activate / suspend on the ticked rows or on every matching user
    ("Select all"), and a pager with rows-per-page. Users are never deleted: the power icon suspends a user
    (they can no longer sign in) and activates them again. Query parameters stay filter[...], sort, per_page.
--}}
@php
    $authUser = auth()->user();
    $filters = array_filter((array) request('filter', []), fn ($v) => $v !== null && $v !== '');
    $sort = (string) request('sort', '-created_at');
    $tab = $filters['is_active'] ?? '';
    $chips = \Illuminate\Support\Arr::except($filters, 'is_active');

    $withFilters = fn (array $f) => request()->fullUrlWithQuery(['filter' => $f ?: null, 'page' => null]);
    $tabUrl = function (string $key) use ($filters, $withFilters) {
        $f = \Illuminate\Support\Arr::except($filters, 'is_active');
        if ($key !== '') {
            $f['is_active'] = $key;
        }

        return $withFilters($f);
    };
    $sortUrl = fn (string $field) => request()->fullUrlWithQuery(['sort' => $sort === $field ? '-'.$field : $field, 'page' => null]);
    $ariaSort = fn (string $field) => $sort === $field ? 'ascending' : ($sort === '-'.$field ? 'descending' : 'none');
    $sortMark = fn (string $field) => $sort === $field ? "\u{25B2}" : ($sort === '-'.$field ? "\u{25BC}" : '');

    $branchNames = $branches->mapWithKeys(fn ($b) => [$b->id => trim(($b->code ? $b->code.' - ' : '').$b->name)]);
    $regionNames = $regions->pluck('name', 'id');
    $divisionNames = $divisions->pluck('name', 'id');
    $headOfficeNames = $headOffices->pluck('name', 'id');
    $designationNames = $designations->pluck('name', 'id');
    $officeTypes = ['branch' => 'Branch', 'region' => 'Region', 'division' => 'Division', 'head_office' => 'Head Office', 'president' => 'President Office', 'none' => 'No office'];
    $chipLabels = [
        'search' => 'Search', 'role' => 'Role', 'branch_id' => 'Branch', 'region_id' => 'Region', 'division_id' => 'Division',
        'head_office_id' => 'Head office', 'designation_id' => 'Designation', 'office' => 'Office type', 'permission' => 'Has permission',
        'is_super_admin' => 'Super admin', 'access' => 'Access', 'two_factor' => 'Two-factor', 'created_from' => 'Added from',
        'created_to' => 'Added to', 'name' => 'Name', 'email' => 'Email',
    ];
    $chipValue = fn (string $key, $value) => match ($key) {
        'branch_id' => $branchNames[$value] ?? $value,
        'region_id' => $regionNames[$value] ?? $value,
        'division_id' => $divisionNames[$value] ?? $value,
        'head_office_id' => $headOfficeNames[$value] ?? $value,
        'designation_id' => $designationNames[$value] ?? $value,
        'office' => $officeTypes[$value] ?? $value,
        'access' => $value === 'none' ? 'No role or permission' : $value,
        'two_factor' => $value === 'Yes' ? 'On' : 'Off',
        'created_from', 'created_to' => rescue(fn () => \Illuminate\Support\Carbon::parse($value)->format('d M Y'), $value, false),
        default => $value,
    };
    $select = fn (string $key) => (string) ($filters[$key] ?? '');
    $sortNames = ['name' => 'Name', 'email' => 'Email', 'created_at' => 'Date added'];
    $sortField = ltrim($sort, '-');
    $canBulk = $authUser->can('edit users');
    $pageIds = $canBulk ? $users->getCollection()->reject(fn ($u) => $u->id === $authUser->id)->pluck('id')->map(fn ($id) => (string) $id)->values() : [];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('user.module') }}">User module</a><span aria-hidden="true">›</span><span>Users</span>
                </nav>
                <h1 class="ak-title">Users</h1>
                <p class="ak-sub">Who can sign in, their roles and what they can open.</p>
            </div>
            <div class="ak-head-actions">
                <x-filter-toggle panel="list-filters" :open="(bool) $chips" />
                <a href="{{ route('user.module') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Back</a>
                @can('view roles')
                    <a href="{{ route('roles.index') }}" class="ak-btn ak-btn-outline">Roles &amp; permissions</a>
                @endcan
                <button type="button" class="ak-btn ak-btn-outline" onclick="window.print()">Print</button>
                @can('create users')
                    <a href="{{ route('users.create') }}" class="ak-btn ak-btn-primary"><span aria-hidden="true">＋</span> Add user</a>
                @endcan
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')
    @include('settings.partials.apple-ui')
    <style>@page { size: A4 landscape; margin: 10mm; }</style>

    <div class="ak-page apple-ui" x-data="userList()">
        <div class="ak-print-head">
            <div class="ak-print-bank">The Bank of Azad Jammu &amp; Kashmir</div>
            <div class="ak-print-title">Users</div>
            <table class="ak-print-meta">
                <tr><th>Filters</th><td>{{ $filters ? collect($filters)->map(fn ($v, $k) => ($chipLabels[$k] ?? \Illuminate\Support\Str::headline($k)).': '.$chipValue($k, $v))->implode(' · ') : 'None (all users)' }}</td>
                    <th>Printed</th><td>{{ now()->format('d.m.Y H:i') }} by {{ $authUser->name }}</td></tr>
            </table>
        </div>

        <x-status-message />
        @if ($errors->any())
            <div class="ak-alert ak-alert-error" role="alert">{{ $errors->first() }}</div>
        @endif


        <form method="GET" action="{{ route('users.index') }}" id="list-filters" data-filter-panel class="nexus-filter-surface print:hidden" @if (! $chips) hidden @endif
            x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
            @if ($tab !== '') <input type="hidden" name="filter[is_active]" value="{{ $tab }}"> @endif
            @if (request('sort')) <input type="hidden" name="sort" value="{{ request('sort') }}"> @endif

            <div class="ak-filter-row ak-filter-row-users">
                <div class="ak-field">
                    <label for="f_search">Search</label>
                    <div class="ak-search">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                        <input id="f_search" type="search" name="filter[search]" value="{{ $filters['search'] ?? '' }}" autocomplete="off"
                            placeholder="Name or email" x-ref="search"
                            @keydown.window.slash="if ($refs.search.getClientRects().length && ! ['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)) { $event.preventDefault(); $refs.search.focus(); }">
                        <kbd aria-hidden="true">/</kbd>
                    </div>
                </div>
                <div class="ak-field">
                    <label for="f_role">Role</label>
                    <select id="f_role" name="filter[role]">
                        <option value="">All roles</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->name }}" @selected($select('role') === $role->name)>{{ \Illuminate\Support\Str::headline($role->name) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_branch">Branch</label>
                    <select id="f_branch" name="filter[branch_id]">
                        <option value="">All branches</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected($select('branch_id') === (string) $branch->id)>{{ $branchNames[$branch->id] }}</option>
                        @endforeach
                    </select>
                </div>
                @include('settings.partials.per-page-field')
                <div class="ak-filter-buttons">
                    <a href="{{ route('users.index', $tab !== '' ? ['filter' => ['is_active' => $tab]] : []) }}" class="ak-btn ak-btn-ghost" title="Remove every filter">&times; Clear</a>
                    <button type="submit" class="nexus-toolbar-action nexus-toolbar-primary" :disabled="busy">
                        <span x-show="!busy">Apply</span><span x-show="busy" x-cloak>Searching…</span>
                    </button>
                </div>
            </div>

            <div id="ak-advanced" class="ak-filter-advanced ak-filter-advanced-users">
                <div class="ak-field">
                    <label for="f_office">Office type</label>
                    <select id="f_office" name="filter[office]">
                        <option value="">Any</option>
                        @foreach ($officeTypes as $value => $label)
                            <option value="{{ $value }}" @selected($select('office') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_region">Region</label>
                    <select id="f_region" name="filter[region_id]">
                        <option value="">All regions</option>
                        @foreach ($regionNames as $id => $name)
                            <option value="{{ $id }}" @selected($select('region_id') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_division">Division</label>
                    <select id="f_division" name="filter[division_id]">
                        <option value="">All divisions</option>
                        @foreach ($divisionNames as $id => $name)
                            <option value="{{ $id }}" @selected($select('division_id') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_head_office">Head office</label>
                    <select id="f_head_office" name="filter[head_office_id]">
                        <option value="">All head offices</option>
                        @foreach ($headOfficeNames as $id => $name)
                            <option value="{{ $id }}" @selected($select('head_office_id') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_designation">Designation</label>
                    <select id="f_designation" name="filter[designation_id]">
                        <option value="">All designations</option>
                        @foreach ($designationNames as $id => $name)
                            <option value="{{ $id }}" @selected($select('designation_id') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_permission">Has permission</label>
                    <select id="f_permission" name="filter[permission]">
                        <option value="">Any permission</option>
                        @foreach ($permissionNames as $permissionName)
                            <option value="{{ $permissionName }}" @selected($select('permission') === $permissionName)>{{ $permissionName }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_super">Super admin</label>
                    <select id="f_super" name="filter[is_super_admin]">
                        <option value="">Any</option>
                        <option value="Yes" @selected($select('is_super_admin') === 'Yes')>Yes</option>
                        <option value="No" @selected($select('is_super_admin') === 'No')>No</option>
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_access">Access</label>
                    <select id="f_access" name="filter[access]">
                        <option value="">Any</option>
                        <option value="none" @selected($select('access') === 'none')>No role or permission</option>
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_two_factor">Two-factor sign-in</label>
                    <select id="f_two_factor" name="filter[two_factor]">
                        <option value="">Any</option>
                        <option value="Yes" @selected($select('two_factor') === 'Yes')>On</option>
                        <option value="No" @selected($select('two_factor') === 'No')>Off</option>
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_created_from">Added from</label>
                    <input id="f_created_from" type="date" name="filter[created_from]" value="{{ $select('created_from') }}">
                </div>
                <div class="ak-field">
                    <label for="f_created_to">Added to</label>
                    <input id="f_created_to" type="date" name="filter[created_to]" value="{{ $select('created_to') }}">
                </div>
            </div>
        </form>

        <section class="ak-card" aria-label="Users">
            <div class="ak-tabs" role="tablist">
                @foreach (['' => ['All', $stats['total']], 'Yes' => ['Active', $stats['active']], 'No' => ['Suspended', $stats['inactive']]] as $key => [$label, $count])
                    <a href="{{ $tabUrl($key) }}" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" class="ak-tab {{ $tab === $key ? 'is-active' : '' }}">
                        {{ $label }} <span class="ak-count">{{ number_format($count) }}</span>
                    </a>
                @endforeach
            </div>

            {{-- Filters --}}

            @if ($chips)
                <div class="ak-chips" aria-label="Active filters">
                    <span class="ak-chips-label">Filtered by</span>
                    @foreach ($chips as $key => $value)
                        <a href="{{ $withFilters(\Illuminate\Support\Arr::except($filters, $key)) }}" class="ak-chip" aria-label="Remove filter {{ $chipLabels[$key] ?? $key }}">
                            <b>{{ $chipLabels[$key] ?? \Illuminate\Support\Str::headline($key) }}:</b> {{ $chipValue($key, $value) }} <span aria-hidden="true">×</span>
                        </a>
                    @endforeach
                    <a href="{{ $withFilters($tab !== '' ? ['is_active' => $tab] : []) }}" class="ak-chips-clear">Clear all</a>
                </div>
            @endif

            @if ($users->count() > 0)
                {{-- Bulk actions: checkboxes point at this form with form="bulk-form" (no nested forms). --}}
                @if ($canBulk)
                    <form id="bulk-form" method="POST" action="{{ route('users.bulk-update') }}" class="ak-bulk" x-show="selected.length || allMatching" x-cloak @submit.prevent="askBulk($el)">
                        @csrf
                        <input type="hidden" name="all_matching" :value="allMatching ? 1 : 0">
                        @foreach ($filters as $key => $value)
                            <input type="hidden" name="filter[{{ $key }}]" value="{{ $value }}">
                        @endforeach
                        <b x-text="selectedCount() + ' selected'"></b>
                        <span x-show="allSelected() && !allMatching && totalMatching > pageIds.length" x-cloak>
                            All <span x-text="pageIds.length"></span> on this page.
                            <button type="button" class="ak-link-btn" @click="allMatching = true">Select all {{ number_format($users->total()) }} matching users</button>
                        </span>
                        <span x-show="allMatching" x-cloak>
                            Every user matching the filters is selected (your own account is excluded).
                            <button type="button" class="ak-link-btn" @click="clearSelection()">Undo</button>
                        </span>
                        <label for="bulk_action" class="sr-only">Bulk action</label>
                        <select id="bulk_action" name="action" x-model="bulkAction" required>
                            <option value="">Choose action…</option>
                            <option value="activate">Activate</option>
                            <option value="deactivate">Suspend (cannot sign in)</option>
                        </select>
                        <button type="submit" class="ak-btn ak-btn-primary ak-btn-sm" :disabled="!bulkAction">Apply</button>
                        <button type="button" class="ak-btn ak-btn-ghost ak-btn-sm" @click="clearSelection()">Clear selection</button>
                    </form>
                @endif

                <div class="ak-table-wrap" x-data="{
                        compact: (() => { try { return localStorage.getItem('users-density') !== 'comfortable'; } catch (e) { return true; } })(),
                        setDensity(v) { this.compact = v; try { localStorage.setItem('users-density', v ? 'compact' : 'comfortable'); } catch (e) {} }
                    }">
                    <div class="ak-dt-toolbar">
                        <p>
                            <b>{{ number_format($users->total()) }}</b> {{ \Illuminate\Support\Str::plural('user', $users->total()) }}
                            &middot; sorted by <b>{{ $sortNames[$sortField] ?? 'Date added' }}</b> ({{ str_starts_with($sort, '-') ? 'newest / Z–A first' : 'oldest / A–Z first' }})
                        </p>
                        <div class="ak-seg ak-seg-sm" role="group" aria-label="Row density">
                            <button type="button" @click="setDensity(false)" :aria-pressed="!compact" :class="!compact && 'is-on'">Comfortable</button>
                            <button type="button" @click="setDensity(true)" :aria-pressed="compact" :class="compact && 'is-on'">Compact</button>
                        </div>
                    </div>
                    <div class="ak-dt-scroll" :class="compact && 'is-compact'" tabindex="0" aria-label="Users table">
                        <table class="ak-dt">
                            <caption class="sr-only">Users, {{ $users->total() }} results</caption>
                            <thead>
                                <tr>
                                    <th scope="col" class="ak-c ak-sticky-1">
                                        @if ($canBulk)
                                            <input type="checkbox" aria-label="Select all users on this page" :checked="allSelected() || allMatching" @change="toggleAll($event.target.checked)">
                                        @else
                                            #
                                        @endif
                                    </th>
                                    <th scope="col" class="ak-sticky-2" aria-sort="{{ $ariaSort('name') }}"><a href="{{ $sortUrl('name') }}">User <span aria-hidden="true">{{ $sortMark('name') }}</span></a></th>
                                    <th scope="col">Office</th>
                                    <th scope="col">Roles</th>
                                    <th scope="col" class="ak-c">Access</th>
                                    <th scope="col" aria-sort="{{ $ariaSort('created_at') }}"><a href="{{ $sortUrl('created_at') }}">Added <span aria-hidden="true">{{ $sortMark('created_at') }}</span></a></th>
                                    <th scope="col">Status</th>
                                    <th scope="col" class="ak-c ak-sticky-end"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($users as $user)
                                    @php
                                        $isSelf = $user->id === $authUser->id;
                                        $userIsSuper = $user->is_super_admin === 'Yes' || $user->roles->contains('name', 'super-admin');
                                        $fromRoles = $user->roles->flatMap(fn ($r) => $r->permissions->pluck('id'))->unique();
                                        $direct = $user->permissions->pluck('id');
                                        $total = $fromRoles->merge($direct)->unique()->count();
                                        $initials = collect(explode(' ', trim((string) $user->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
                                    @endphp
                                    <tr>
                                        <td class="ak-c ak-sticky-1" data-label="">
                                            @if ($canBulk && ! $isSelf)
                                                <input type="checkbox" name="ids[]" value="{{ $user->id }}" form="bulk-form" x-model="selected" @change="allMatching = false" aria-label="Select {{ $user->name }}">
                                            @elseif ($isSelf)
                                                <span class="ak-muted" title="Your own account">You</span>
                                            @else
                                                <span class="ak-muted">{{ $users->firstItem() + $loop->index }}</span>
                                            @endif
                                        </td>
                                        <td data-label="User" class="ak-sticky-2">
                                            <div class="ak-person">
                                                <span class="ak-avatar ak-hide-compact" aria-hidden="true">{{ $initials ?: '?' }}</span>
                                                <div style="min-width:0">
                                                    @can('view users')
                                                        <a href="{{ route('users.show', $user) }}" class="ak-primary-link">{{ $user->name }}</a>
                                                    @else
                                                        <span class="ak-strong">{{ $user->name }}</span>
                                                    @endcan
                                                    <div class="ak-muted" style="word-break:break-all">{{ $user->email }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td data-label="Office">
                                            @php
                                                $office = match (true) {
                                                    (bool) $user->branch => ['Branch', trim(($user->branch->code ? $user->branch->code.' - ' : '').$user->branch->name)],
                                                    (bool) $user->region => ['Region', $user->region->name],
                                                    (bool) $user->division => ['Division', $user->division->name],
                                                    (bool) $user->headOffice => ['Head Office', $user->headOffice->name],
                                                    (bool) $user->is_president_office => ['President Office', 'All offices'],
                                                    default => [null, null],
                                                };
                                            @endphp
                                            @if ($office[0])
                                                <div>{{ $office[1] }}</div>
                                                <div class="ak-muted ak-hide-compact">{{ $office[0] }}</div>
                                            @else
                                                <span class="ak-muted">—</span>
                                            @endif
                                        </td>
                                        <td data-label="Roles">
                                            @if ($userIsSuper)<span class="ak-pill ak-pill-red">Super admin</span>@endif
                                            @forelse ($user->roles->where('name', '!=', 'super-admin') as $role)
                                                <span class="ak-pill">{{ \Illuminate\Support\Str::headline($role->name) }}</span>
                                            @empty
                                                @unless ($userIsSuper) <span class="ak-muted">No role</span> @endunless
                                            @endforelse
                                        </td>
                                        <td class="ak-c" data-label="Access">
                                            @if ($userIsSuper)
                                                <span class="ak-strong">Everything</span>
                                            @elseif ($total === 0)
                                                <span class="ak-status ak-status-amber"><i aria-hidden="true"></i>None</span>
                                            @else
                                                <span class="ak-strong" title="{{ $fromRoles->count() }} from roles, {{ $direct->count() }} extra">{{ number_format($total) }}</span>
                                                <div class="ak-muted ak-hide-compact">{{ $direct->count() ? $direct->count().' extra' : 'from roles' }}</div>
                                            @endif
                                        </td>
                                        <td class="ak-mono" data-label="Added">
                                            {{ $user->created_at?->format('d M Y') ?? '—' }}
                                            <div class="ak-muted ak-hide-compact">{{ $user->created_at?->diffForHumans() }}</div>
                                        </td>
                                        <td data-label="Status">
                                            @if ($user->is_active === 'Yes')
                                                <span class="ak-status ak-status-green"><i aria-hidden="true"></i>Active</span>
                                            @else
                                                <span class="ak-status ak-status-red"><i aria-hidden="true"></i>Suspended</span>
                                            @endif
                                        </td>
                                        <td class="ak-sticky-end" data-label="">
                                            <div class="ak-actions">
                                                @can('view users')
                                                    <a href="{{ route('users.show', $user) }}" class="ak-icon ak-icon-view" title="View user" aria-label="View {{ $user->name }}">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-6.75 9.75-6.75S21.75 12 21.75 12 18 18.75 12 18.75 2.25 12 2.25 12Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /></svg>
                                                    </a>
                                                @else
                                                    <span class="ak-slot"></span>
                                                @endcan
                                                <span class="ak-slot">
                                                    @can('edit users')
                                                        <a href="{{ route('users.edit', $user) }}" class="ak-icon" title="Edit user & access" aria-label="Edit {{ $user->name }}">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m16.86 4.49 2.65 2.65M4 20l4.2-.9 10.9-10.9a1.9 1.9 0 0 0-2.7-2.7L5.5 16.4 4 20Z" /></svg>
                                                        </a>
                                                    @endcan
                                                </span>
                                                <span class="ak-slot">
                                                    @if (! $isSelf)
                                                        @can('edit users')
                                                            <form method="POST" action="{{ route('users.toggle-active', $user) }}" @submit.prevent="askToggle($el, @js($user->name), {{ $user->is_active === 'Yes' ? 'true' : 'false' }})">
                                                                @csrf
                                                                @if ($user->is_active === 'Yes')
                                                                    <button type="submit" class="ak-icon ak-icon-danger" title="Suspend user" aria-label="Suspend {{ $user->name }}">
                                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M18.36 6.64A9 9 0 1 1 5.64 6.64M12 3v9" /></svg>
                                                                    </button>
                                                                @else
                                                                    <button type="submit" class="ak-icon" style="color:#15803d" title="Activate user" aria-label="Activate {{ $user->name }}">
                                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                                                                    </button>
                                                                @endif
                                                            </form>
                                                        @endcan
                                                    @endif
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
                    <p>Showing <b>{{ number_format($users->firstItem()) }}–{{ number_format($users->lastItem()) }}</b> of <b>{{ number_format($users->total()) }}</b> users</p>
                    <div class="ak-pager-right">
                        <div>{{ $users->onEachSide(1)->links() }}</div>
                    </div>
                </div>
            @else
                <div class="ak-empty">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                    @if ($filters)
                        <h2>No users match these filters</h2>
                        <p>Remove a filter or search with part of a name or email.</p>
                        <a href="{{ route('users.index') }}" class="ak-btn ak-btn-primary">Clear all filters</a>
                    @else
                        <h2>No users yet</h2>
                        <p>Add the first user with “Add user”.</p>
                        @can('create users') <a href="{{ route('users.create') }}" class="ak-btn ak-btn-primary">＋ Add user</a> @endcan
                    @endif
                </div>
            @endif
        </section>

        {{-- Confirm modal (same pattern as the Approve modal) --}}
        <div class="uf-modal" x-show="confirm.open" x-cloak style="display:none" @keydown.escape.window="confirm.open = false" role="dialog" aria-modal="true" aria-labelledby="ul-confirm-title">
            <div class="uf-modal-bg" x-show="confirm.open" x-transition.opacity @click="confirm.open = false"></div>
            <div class="uf-modal-box" x-show="confirm.open" x-transition>
                <div class="uf-modal-body">
                    <span class="uf-modal-icon" :class="confirm.danger ? 'ak-pill-red' : 'ak-tone-amber'" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.01" /></svg>
                    </span>
                    <div>
                        <h3 id="ul-confirm-title" x-text="confirm.title"></h3>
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
            function userList() {
                return {
                    selected: [],
                    pageIds: {{ \Illuminate\Support\Js::from($pageIds) }},
                    totalMatching: {{ (int) $users->total() }},
                    allMatching: false,
                    bulkAction: '',
                    confirm: { open: false, title: '', message: '', button: '', danger: false, busy: false, form: null },
                    allSelected() { return this.pageIds.length > 0 && this.pageIds.every((id) => this.selected.includes(id)); },
                    toggleAll(on) { this.selected = on ? [...this.pageIds] : []; this.allMatching = false; },
                    selectedCount() { return this.allMatching ? this.totalMatching.toLocaleString() + ' (all matching)' : this.selected.length; },
                    clearSelection() { this.selected = []; this.allMatching = false; this.bulkAction = ''; },
                    ask(form, title, message, button, danger) {
                        this.confirm = { open: true, title, message, button, danger, busy: false, form };
                    },
                    askToggle(form, name, isActive) {
                        this.ask(form,
                            (isActive ? 'Suspend ' : 'Activate ') + name + '?',
                            isActive
                                ? 'This user will no longer be able to sign in. Their records and history are retained, and the account can be reactivated at any time.'
                                : 'This user will be able to sign in again with their current roles and permissions.',
                            isActive ? 'Suspend user' : 'Activate user',
                            isActive);
                    },
                    askBulk(form) {
                        if (!this.bulkAction || (!this.selected.length && !this.allMatching)) return;
                        const word = this.bulkAction === 'activate' ? 'Activate' : 'Suspend';
                        const n = this.allMatching ? this.totalMatching : this.selected.length;
                        const count = n.toLocaleString() + (n === 1 ? ' user' : ' users');
                        const message = this.bulkAction === 'deactivate'
                            ? 'The selected users will no longer be able to sign in. Their records are retained. Your own account is always excluded.'
                            : 'The selected users will be able to sign in again.';
                        this.ask(form, word + ' ' + count + '?', message, word + ' ' + count, this.bulkAction === 'deactivate');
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
