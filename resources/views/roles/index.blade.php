{{--
    Settings > User module > Roles (/settings/user-module/roles). Same list pattern as the Users list:
    One search box with removable chips, a sortable dense table with comfortable / compact
    density, All / Active / Inactive tabs, view / edit / deactivate actions by permission and rows per page.
    Roles are never deleted: a role nobody holds can be deactivated, and an inactive role is not offered on
    the user form. A role page shows what the role grants by module and who has it.
--}}
@php
    $filters = array_filter((array) request('filter', []), fn ($v) => $v !== null && $v !== '');
    $sort = $sort ?? 'name';
    $tab = $filters['status'] ?? '';
    $chips = \Illuminate\Support\Arr::except($filters, ['status']);
    $tabUrl = function (string $status) use ($filters) {
        $f = \Illuminate\Support\Arr::except($filters, ['status']);
        if ($status !== '') {
            $f['status'] = $status;
        }

        return request()->fullUrlWithQuery(['filter' => $f ?: null, 'page' => null]);
    };
    $moduleLabels = $modules->pluck('label', 'key');
    $chipLabels = ['search' => 'Search', 'name' => 'Name', 'created_at' => 'Created', 'users' => 'Users', 'permission' => 'Has permission',
        'module' => 'Module', 'created_from' => 'Added from', 'created_to' => 'Added to'];
    $chipValue = fn (string $key, $value) => match ($key) {
        'users' => $value === 'none' ? 'Not used by anyone' : 'Held by at least one user',
        'module' => $moduleLabels[$value] ?? $value,
        'created_at', 'created_from', 'created_to' => rescue(fn () => \Illuminate\Support\Carbon::parse($value)->format('d M Y'), $value, false),
        default => $value,
    };
    $select = fn (string $key) => (string) ($filters[$key] ?? '');
    $withFilters = fn (array $f) => request()->fullUrlWithQuery(['filter' => $f ?: null, 'page' => null]);
    $sortUrl = fn (string $field) => request()->fullUrlWithQuery(['sort' => $sort === $field ? '-'.$field : $field, 'page' => null]);
    $ariaSort = fn (string $field) => $sort === $field ? 'ascending' : ($sort === '-'.$field ? 'descending' : 'none');
    $sortMark = fn (string $field) => $sort === $field ? "\u{25B2}" : ($sort === '-'.$field ? "\u{25BC}" : '');
    $sortNames = ['name' => 'Name', 'created_at' => 'Date added', 'users_count' => 'Users'];
    $sortField = ltrim($sort, '-');
    // Where each built-in role sits in the bank's organogram.
    $roleLevel = [
        'super-admin' => ['System', 'Full access (IT administrators only)'],
        'president-office' => ['President Office', 'Bank-wide view, not tied to an office'],
        'head-office' => ['Head Office', 'Bank-wide access for head-office staff'],
        'division' => ['Division', 'Scoped to one head-office division'],
        'region' => ['Region', 'Scoped to one regional office and its branches'],
        'branch' => ['Branch', 'Scoped to one branch'],
    ];
@endphp
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('user.module') }}">User module</a><span aria-hidden="true">›</span><span>Roles</span>
                </nav>
                <h1 class="ak-title">Roles</h1>
                <p class="ak-sub">A role is a named bundle of permissions. Give users roles, and extra permissions only when needed.</p>
            </div>
            <div class="ak-head-actions">
                <x-filter-toggle panel="list-filters" :open="(bool) $filters" />
                <a href="{{ route('user.module') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Back</a>
                @can('view permissions')
                    <a href="{{ route('permissions.index') }}" class="ak-btn ak-btn-outline">Permissions</a>
                @endcan
                <button type="button" class="ak-btn ak-btn-outline" onclick="window.print()">Print</button>
                @can('create roles')
                    <a href="{{ route('roles.create') }}" class="ak-btn ak-btn-primary"><span aria-hidden="true">＋</span> Add role</a>
                @endcan
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')
    @include('settings.partials.apple-ui')
    <style>@page { size: A4 landscape; margin: 10mm; }</style>

    <div class="ak-page apple-ui" x-data="{ confirm: { open: false, url: '', name: '', users: 0, active: true, busy: false } }"
        @open-toggle-role-modal.window="confirm = { open: true, url: $event.detail.url, name: $event.detail.name, users: $event.detail.users, active: $event.detail.active, busy: false }">
        <div class="ak-print-head">
            <div class="ak-print-bank">The Bank of Azad Jammu &amp; Kashmir</div>
            <div class="ak-print-title">Roles</div>
            <table class="ak-print-meta">
                <tr><th>Filters</th><td>{{ $filters ? collect($filters)->map(fn ($v, $k) => ($chipLabels[$k] ?? \Illuminate\Support\Str::headline($k)).': '.$chipValue($k, $v))->implode(' · ') : 'None (all roles)' }}</td>
                    <th>Printed</th><td>{{ now()->format('d.m.Y H:i') }} by {{ auth()->user()->name }}</td></tr>
            </table>
        </div>

        <x-status-message />


        <form method="GET" action="{{ route('roles.index') }}" id="list-filters" data-filter-panel class="nexus-filter-surface print:hidden" @if (! $chips) hidden @endif x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
            @if (request('sort')) <input type="hidden" name="sort" value="{{ request('sort') }}"> @endif
            @if ($tab !== '') <input type="hidden" name="filter[status]" value="{{ $tab }}"> @endif
            <div class="ak-filter-row ak-filter-row-users">
                <div class="ak-field">
                    <label for="f_search">Search</label>
                    <div class="ak-search">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                        <input id="f_search" type="search" name="filter[search]" value="{{ $filters['search'] ?? ($filters['name'] ?? '') }}" autocomplete="off" placeholder="Role name" x-ref="search"
                            @keydown.window.slash="if ($refs.search.getClientRects().length && ! ['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)) { $event.preventDefault(); $refs.search.focus(); }">
                        <kbd aria-hidden="true">/</kbd>
                    </div>
                </div>
                <div class="ak-field">
                    <label for="f_module">Module</label>
                    <select id="f_module" name="filter[module]">
                        <option value="">Any module</option>
                        @foreach ($modules as $module)
                            <option value="{{ $module['key'] }}" @selected($select('module') === $module['key'])>{{ $module['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_users">Users</label>
                    <select id="f_users" name="filter[users]">
                        <option value="">Any</option>
                        <option value="some" @selected($select('users') === 'some')>Held by at least one user</option>
                        <option value="none" @selected($select('users') === 'none')>Not used by anyone</option>
                    </select>
                </div>
                @include('settings.partials.per-page-field')
                <div class="ak-filter-buttons">
                    <a href="{{ route('roles.index', $tab !== '' ? ['filter' => ['status' => $tab]] : []) }}" class="ak-btn ak-btn-ghost" title="Remove every filter">&times; Clear</a>
                    <button type="submit" class="nexus-toolbar-action nexus-toolbar-primary" :disabled="busy"><span x-show="!busy">Apply</span><span x-show="busy" x-cloak>Searching…</span></button>
                </div>
            </div>
            <div id="role-advanced" class="ak-filter-advanced ak-filter-advanced-users">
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
                    <label for="f_created_from">Added from</label>
                    <input id="f_created_from" type="date" name="filter[created_from]" value="{{ $select('created_from') }}">
                </div>
                <div class="ak-field">
                    <label for="f_created_to">Added to</label>
                    <input id="f_created_to" type="date" name="filter[created_to]" value="{{ $select('created_to') }}">
                </div>
            </div>
        </form>

        <section class="ak-card" aria-label="Roles">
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
                    <a href="{{ route('roles.index') }}" class="ak-chips-clear">Clear all</a>
                </div>
            @endif

            @if ($roles->count() > 0)
                <div class="ak-table-wrap" x-data="{
                        compact: (() => { try { return localStorage.getItem('roles-density') !== 'comfortable'; } catch (e) { return true; } })(),
                        setDensity(v) { this.compact = v; try { localStorage.setItem('roles-density', v ? 'compact' : 'comfortable'); } catch (e) {} }
                    }">
                    <div class="ak-dt-toolbar">
                        <p><b>{{ number_format($roles->total()) }}</b> {{ \Illuminate\Support\Str::plural('role', $roles->total()) }}
                            &middot; sorted by <b>{{ $sortNames[$sortField] ?? 'Name' }}</b> ({{ str_starts_with($sort, '-') ? 'Z–A / most first' : 'A–Z / fewest first' }})</p>
                        <div class="ak-seg ak-seg-sm" role="group" aria-label="Row density">
                            <button type="button" @click="setDensity(false)" :aria-pressed="!compact" :class="!compact && 'is-on'">Comfortable</button>
                            <button type="button" @click="setDensity(true)" :aria-pressed="compact" :class="compact && 'is-on'">Compact</button>
                        </div>
                    </div>
                    <div class="ak-dt-scroll" :class="compact && 'is-compact'" tabindex="0" aria-label="Roles table">
                        <table class="ak-dt">
                            <caption class="sr-only">Roles, {{ $roles->total() }} results</caption>
                            <thead>
                                <tr>
                                    <th scope="col" class="ak-c ak-sticky-1">#</th>
                                    <th scope="col" class="ak-sticky-2" aria-sort="{{ $ariaSort('name') }}"><a href="{{ $sortUrl('name') }}">Role <span aria-hidden="true">{{ $sortMark('name') }}</span></a></th>
                                    <th scope="col">Organogram level</th>
                                    <th scope="col" class="ak-c">Permissions</th>
                                    <th scope="col" class="ak-c" aria-sort="{{ $ariaSort('users_count') }}"><a href="{{ $sortUrl('users_count') }}">Users <span aria-hidden="true">{{ $sortMark('users_count') }}</span></a></th>
                                    <th scope="col" aria-sort="{{ $ariaSort('created_at') }}"><a href="{{ $sortUrl('created_at') }}">Added <span aria-hidden="true">{{ $sortMark('created_at') }}</span></a></th>
                                    <th scope="col">Status</th>
                                    <th scope="col" class="ak-c ak-sticky-end print:hidden"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($roles as $role)
                                    @php
                                        $level = $roleLevel[$role->name] ?? ['Custom', 'Custom role'];
                                        $moduleCount = collect(\App\Support\PermissionCatalog::build($role->permissions))->count();
                                    @endphp
                                    <tr>
                                        <td class="ak-c ak-sticky-1 ak-muted" data-label="#">{{ $roles->firstItem() + $loop->index }}</td>
                                        <td class="ak-sticky-2" data-label="Role">
                                            @can('view roles')
                                                <a href="{{ route('roles.show', $role) }}" class="ak-primary-link">{{ \Illuminate\Support\Str::headline($role->name) }}</a>
                                            @else
                                                <span class="ak-strong">{{ \Illuminate\Support\Str::headline($role->name) }}</span>
                                            @endcan
                                            <div class="ak-muted ak-hide-compact ak-mono">{{ $role->name }}</div>
                                        </td>
                                        <td data-label="Organogram level">
                                            <div>{{ $level[0] }}</div>
                                            <div class="ak-muted ak-hide-compact">{{ $level[1] }}</div>
                                        </td>
                                        <td class="ak-c" data-label="Permissions">
                                            @if ($role->permissions->isEmpty())
                                                <span class="ak-status ak-status-amber"><i aria-hidden="true"></i>None</span>
                                            @else
                                                <span class="ak-strong">{{ number_format($role->permissions->count()) }}</span>
                                                <div class="ak-muted ak-hide-compact">in {{ $moduleCount }} {{ \Illuminate\Support\Str::plural('module', $moduleCount) }}</div>
                                            @endif
                                        </td>
                                        <td class="ak-c" data-label="Users">
                                            @can('view users')
                                                <a href="{{ route('users.index', ['filter' => ['role' => $role->name]]) }}" class="ak-primary-link">{{ number_format($role->users_count) }}</a>
                                            @else
                                                {{ number_format($role->users_count) }}
                                            @endcan
                                        </td>
                                        <td class="ak-mono" data-label="Added">
                                            {{ $role->created_at?->format('d M Y') ?? '—' }}
                                            <div class="ak-muted ak-hide-compact">{{ $role->created_at?->diffForHumans() }}</div>
                                        </td>
                                        <td data-label="Status">
                                            <span class="ak-status {{ $role->is_active ? 'ak-status-green' : 'ak-status-slate' }}"><i aria-hidden="true"></i>{{ $role->is_active ? 'Active' : 'Inactive' }}</span>
                                        </td>
                                        <td class="ak-sticky-end print:hidden" data-label="">
                                            <div class="ak-actions">
                                                @can('view roles')
                                                    <a href="{{ route('roles.show', $role) }}" class="ak-icon ak-icon-view" title="View role" aria-label="View {{ $role->name }}">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-6.75 9.75-6.75S21.75 12 21.75 12 18 18.75 12 18.75 2.25 12 2.25 12Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /></svg>
                                                    </a>
                                                @else
                                                    <span class="ak-slot"></span>
                                                @endcan
                                                <span class="ak-slot">
                                                    @can('edit roles')
                                                        <a href="{{ route('roles.edit', $role) }}" class="ak-icon" title="Edit role" aria-label="Edit {{ $role->name }}">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m16.86 4.49 2.65 2.65M4 20l4.2-.9 10.9-10.9a1.9 1.9 0 0 0-2.7-2.7L5.5 16.4 4 20Z" /></svg>
                                                        </a>
                                                    @endcan
                                                </span>
                                                <span class="ak-slot">
                                                    @can('edit roles')
                                                        @if ($role->name !== 'super-admin')
                                                            @if ($role->is_active)
                                                                <button type="button" class="ak-icon ak-icon-danger" title="Deactivate role" aria-label="Deactivate {{ $role->name }}"
                                                                    @click="$dispatch('open-toggle-role-modal', { url: @js(route('roles.toggle-active', $role)), name: @js($role->name), users: {{ (int) $role->users_count }}, active: true })">
                                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M18.36 6.64A9 9 0 1 1 5.64 6.64M12 3v9" /></svg>
                                                                </button>
                                                            @else
                                                                <button type="button" class="ak-icon" style="color:#15803d" title="Activate role" aria-label="Activate {{ $role->name }}"
                                                                    @click="$dispatch('open-toggle-role-modal', { url: @js(route('roles.toggle-active', $role)), name: @js($role->name), users: 0, active: false })">
                                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                                                                </button>
                                                            @endif
                                                        @endif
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
                    <p>Showing <b>{{ number_format($roles->firstItem()) }}–{{ number_format($roles->lastItem()) }}</b> of <b>{{ number_format($roles->total()) }}</b> roles</p>
                    <div class="ak-pager-right">
                        <div>{{ $roles->onEachSide(1)->links() }}</div>
                    </div>
                </div>
            @else
                <div class="ak-empty">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                    @if ($filters)
                        <h2>No roles match these filters</h2>
                        <p>Remove a filter or search with part of a role name.</p>
                        <a href="{{ route('roles.index') }}" class="ak-btn ak-btn-primary">Clear all filters</a>
                    @else
                        <h2>No roles yet</h2>
                        <p>Add the first role with “Add role”.</p>
                        @can('create roles') <a href="{{ route('roles.create') }}" class="ak-btn ak-btn-primary">＋ Add role</a> @endcan
                    @endif
                </div>
            @endif
        </section>

        {{-- Deactivate / activate confirmation. A role someone holds cannot be deactivated. --}}
        <div class="uf-modal" x-show="confirm.open" x-cloak style="display:none" @keydown.escape.window="confirm.open = false" role="dialog" aria-modal="true" aria-labelledby="role-toggle-title">
            <div class="uf-modal-bg" x-show="confirm.open" x-transition.opacity @click="confirm.open = false"></div>
            <div class="uf-modal-box" x-show="confirm.open" x-transition>
                <form method="POST" :action="confirm.url" @submit="confirm.busy = true">
                    @csrf
                    <div class="uf-modal-body">
                        <span class="uf-modal-icon" :class="confirm.active ? 'ak-pill-red' : 'ak-tone-green'" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.01" /></svg></span>
                        <div>
                            <h3 id="role-toggle-title" x-text="(confirm.active ? (confirm.users > 0 ? 'This role is in use' : 'Deactivate ') : 'Activate ') + (confirm.active && confirm.users > 0 ? '' : confirm.name + '?')"></h3>
                            <p style="margin:8px 0 0; font-size:14px; color:#334155"
                                x-text="confirm.active
                                    ? (confirm.users > 0
                                        ? confirm.name + ' is assigned to ' + confirm.users + ' user(s). Remove it from them before deactivating it, so nobody loses access.'
                                        : 'The role will no longer be offered when adding or editing users. It can be activated again at any time.')
                                    : 'The role will be offered again when adding or editing users.'"></p>
                        </div>
                    </div>
                    <div class="uf-modal-foot">
                        <button type="button" class="ak-btn ak-btn-outline" @click="confirm.open = false" x-text="confirm.active && confirm.users > 0 ? 'Close' : 'Cancel'"></button>
                        <button type="submit" class="ak-btn" :class="confirm.active ? 'ak-btn-danger-outline' : 'ak-btn-primary'" x-show="!(confirm.active && confirm.users > 0)" :disabled="confirm.busy"
                            x-text="confirm.busy ? 'Working…' : (confirm.active ? 'Deactivate role' : 'Activate role')"></button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
