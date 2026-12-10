{{--
    Settings > User module > Permissions (/settings/user-module/permissions). Same list pattern as Users and Roles:
    One search box with module / role filters and removable chips, a sortable dense table with
    comfortable / compact density, All / Active / Inactive tabs, edit / deactivate actions with an in-page
    confirmation, rows per page and a print layout. Permissions are never deleted: one that no role and no
    user holds can be deactivated, and an inactive permission is not offered on the role and user forms.
--}}
@php
    $filters = array_filter((array) request('filter', []), fn ($v) => $v !== null && $v !== '');
    $sort = $sort ?? 'name';
    $moduleLabels = $modules->pluck('label', 'key');
    $roleNames = $roles->pluck('name', 'id');
    $tab = $filters['status'] ?? '';
    $chips = \Illuminate\Support\Arr::except($filters, ['status']);
    $tabUrl = function (string $status) use ($filters) {
        $f = \Illuminate\Support\Arr::except($filters, ['status']);
        if ($status !== '') {
            $f['status'] = $status;
        }

        return request()->fullUrlWithQuery(['filter' => $f ?: null, 'page' => null]);
    };
    $chipLabels = ['search' => 'Search', 'name' => 'Name', 'module' => 'Module', 'role_id' => 'Role', 'created_at' => 'Created', 'usage' => 'Usage',
        'direct' => 'Direct users', 'created_from' => 'Added from', 'created_to' => 'Added to'];
    $chipValue = fn (string $key, $value) => match ($key) {
        'module' => $moduleLabels[$value] ?? $value,
        'role_id' => $roleNames[$value] ?? $value,
        'usage' => $value === 'orphan' ? 'Not in any role or user' : $value,
        'direct' => $value === 'some' ? 'Given directly to someone' : 'Not given directly',
        'created_at', 'created_from', 'created_to' => rescue(fn () => \Illuminate\Support\Carbon::parse($value)->format('d M Y'), $value, false),
        default => $value,
    };
    $withFilters = fn (array $f) => request()->fullUrlWithQuery(['filter' => $f ?: null, 'page' => null]);
    $sortUrl = fn (string $field) => request()->fullUrlWithQuery(['sort' => $sort === $field ? '-'.$field : $field, 'page' => null]);
    $ariaSort = fn (string $field) => $sort === $field ? 'ascending' : ($sort === '-'.$field ? 'descending' : 'none');
    $sortMark = fn (string $field) => $sort === $field ? "\u{25B2}" : ($sort === '-'.$field ? "\u{25BC}" : '');
    $sortNames = ['name' => 'Name', 'created_at' => 'Date added', 'users_count' => 'Direct users'];
    $sortField = ltrim($sort, '-');
@endphp
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('user.module') }}">User module</a><span aria-hidden="true">›</span><span>Permissions</span>
                </nav>
                <h1 class="ak-title">Permissions</h1>
                <p class="ak-sub">The individual things a user can do. They are given through roles, or directly to a user.</p>
            </div>
            <div class="ak-head-actions">
                <x-filter-toggle panel="list-filters" :open="(bool) $filters" />
                <a href="{{ route('user.module') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Back</a>
                @can('view roles')
                    <a href="{{ route('roles.index') }}" class="ak-btn ak-btn-outline">Roles</a>
                @endcan
                <button type="button" class="ak-btn ak-btn-outline" onclick="window.print()">Print</button>
                @can('create permissions')
                    <a href="{{ route('permissions.create') }}" class="ak-btn ak-btn-primary"><span aria-hidden="true">＋</span> Add permission</a>
                @endcan
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')
    @include('settings.partials.apple-ui')
    <style>@page { size: A4 landscape; margin: 10mm; }</style>

    <div class="ak-page apple-ui" x-data="{ confirm: { open: false, url: '', name: '', roles: 0, users: 0, active: true, critical: false, busy: false } }"
        @open-toggle-permission-modal.window="confirm = { open: true, url: $event.detail.url, name: $event.detail.name, roles: $event.detail.roles, users: $event.detail.users || 0, active: $event.detail.active, critical: $event.detail.critical || false, busy: false }">
        <div class="ak-print-head">
            <div class="ak-print-bank">The Bank of Azad Jammu &amp; Kashmir</div>
            <div class="ak-print-title">Permissions</div>
            <table class="ak-print-meta">
                <tr><th>Filters</th><td>{{ $filters ? collect($filters)->map(fn ($v, $k) => ($chipLabels[$k] ?? \Illuminate\Support\Str::headline($k)).': '.$chipValue($k, $v))->implode(' · ') : 'None (all permissions)' }}</td>
                    <th>Printed</th><td>{{ now()->format('d.m.Y H:i') }} by {{ auth()->user()->name }}</td></tr>
            </table>
        </div>

        <x-status-message />


        <form method="GET" action="{{ route('permissions.index') }}" id="list-filters" data-filter-panel class="nexus-filter-surface print:hidden" @if (! $chips) hidden @endif x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
            @if (request('sort')) <input type="hidden" name="sort" value="{{ request('sort') }}"> @endif
            @if ($tab !== '') <input type="hidden" name="filter[status]" value="{{ $tab }}"> @endif
            <div class="ak-filter-row ak-filter-row-users">
                <div class="ak-field ak-field-search">
                    <label for="f_search">Search</label>
                    <div class="ak-search">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                        <input id="f_search" type="search" name="filter[search]" value="{{ $filters['search'] ?? ($filters['name'] ?? '') }}" autocomplete="off" placeholder="e.g. view aksic" x-ref="search"
                            @keydown.window.slash="if ($refs.search.getClientRects().length && ! ['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)) { $event.preventDefault(); $refs.search.focus(); }">
                        <kbd aria-hidden="true">/</kbd>
                    </div>
                </div>
                <div class="ak-field">
                    <label for="f_module">Module</label>
                    <select id="f_module" name="filter[module]">
                        <option value="">All modules</option>
                        @foreach ($modules as $module)
                            <option value="{{ $module['key'] }}" @selected(($filters['module'] ?? '') === $module['key'])>{{ $module['label'] }} ({{ $module['count'] }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_role">Used by role</label>
                    <select id="f_role" name="filter[role_id]">
                        <option value="">Any role</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}" @selected((string) ($filters['role_id'] ?? '') === (string) $role->id)>{{ \Illuminate\Support\Str::headline($role->name) }}</option>
                        @endforeach
                    </select>
                </div>
                @include('settings.partials.per-page-field')
                <div class="ak-filter-buttons">
                    <a href="{{ route('permissions.index', $tab !== '' ? ['filter' => ['status' => $tab]] : []) }}" class="ak-btn ak-btn-ghost" title="Remove every filter">&times; Clear</a>
                    <button type="submit" class="nexus-toolbar-action nexus-toolbar-primary" :disabled="busy"><span x-show="!busy">Apply</span><span x-show="busy" x-cloak>Searching…</span></button>
                </div>
            </div>
            <div id="perm-advanced" class="ak-filter-advanced ak-filter-advanced-users">
                <div class="ak-field">
                    <label for="f_usage">Usage</label>
                    <select id="f_usage" name="filter[usage]">
                        <option value="">Any</option>
                        <option value="orphan" @selected(($filters['usage'] ?? '') === 'orphan')>Not in any role or user</option>
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_direct">Direct users</label>
                    <select id="f_direct" name="filter[direct]">
                        <option value="">Any</option>
                        <option value="some" @selected(($filters['direct'] ?? '') === 'some')>Given directly to someone</option>
                        <option value="none" @selected(($filters['direct'] ?? '') === 'none')>Not given directly</option>
                    </select>
                </div>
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

        <section class="ak-card" aria-label="Permissions">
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
                    <a href="{{ route('permissions.index') }}" class="ak-chips-clear">Clear all</a>
                </div>
            @endif

            @if ($permissions->count() > 0)
                <div class="ak-table-wrap" x-data="{
                        compact: (() => { try { return localStorage.getItem('permissions-density') !== 'comfortable'; } catch (e) { return true; } })(),
                        setDensity(v) { this.compact = v; try { localStorage.setItem('permissions-density', v ? 'compact' : 'comfortable'); } catch (e) {} }
                    }">
                    <div class="ak-dt-toolbar">
                        <p><b>{{ number_format($permissions->total()) }}</b> {{ \Illuminate\Support\Str::plural('permission', $permissions->total()) }}
                            &middot; sorted by <b>{{ $sortNames[$sortField] ?? 'Name' }}</b> ({{ str_starts_with($sort, '-') ? 'Z–A / most first' : 'A–Z / fewest first' }})</p>
                        <div class="ak-seg ak-seg-sm" role="group" aria-label="Row density">
                            <button type="button" @click="setDensity(false)" :aria-pressed="!compact" :class="!compact && 'is-on'">Comfortable</button>
                            <button type="button" @click="setDensity(true)" :aria-pressed="compact" :class="compact && 'is-on'">Compact</button>
                        </div>
                    </div>
                    <div class="ak-dt-scroll" :class="compact && 'is-compact'" tabindex="0" aria-label="Permissions table">
                        <table class="ak-dt">
                            <caption class="sr-only">Permissions, {{ $permissions->total() }} results</caption>
                            <thead>
                                <tr>
                                    <th scope="col" class="ak-c ak-sticky-1">#</th>
                                    <th scope="col" class="ak-sticky-2" aria-sort="{{ $ariaSort('name') }}"><a href="{{ $sortUrl('name') }}">Permission <span aria-hidden="true">{{ $sortMark('name') }}</span></a></th>
                                    <th scope="col">Module</th>
                                    <th scope="col">Given by roles</th>
                                    <th scope="col" class="ak-c" aria-sort="{{ $ariaSort('users_count') }}"><a href="{{ $sortUrl('users_count') }}">Direct users <span aria-hidden="true">{{ $sortMark('users_count') }}</span></a></th>
                                    <th scope="col" aria-sort="{{ $ariaSort('created_at') }}"><a href="{{ $sortUrl('created_at') }}">Added <span aria-hidden="true">{{ $sortMark('created_at') }}</span></a></th>
                                    <th scope="col">Status</th>
                                    <th scope="col" class="ak-c ak-sticky-end print:hidden"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($permissions as $permission)
                                    @php
                                        $moduleKey = \App\Support\PermissionCatalog::moduleKey($permission->name);
                                        $moduleLabel = $moduleLabels[$moduleKey] ?? \Illuminate\Support\Str::headline($moduleKey);
                                    @endphp
                                    <tr>
                                        <td class="ak-c ak-sticky-1 ak-muted" data-label="#">{{ $permissions->firstItem() + $loop->index }}</td>
                                        <td class="ak-sticky-2" data-label="Permission">
                                            <span class="ak-strong">{{ $permission->name }}</span>
                                            <div class="ak-muted ak-hide-compact">{{ \App\Support\Ui::permissionModule($permission->name) }}</div>
                                        </td>
                                        <td data-label="Module">{{ $moduleLabel }}</td>
                                        <td data-label="Given by roles">
                                            @forelse ($permission->roles as $role)
                                                <span class="ak-pill">{{ \Illuminate\Support\Str::headline($role->name) }}</span>
                                            @empty
                                                <span class="ak-muted">Not in any role</span>
                                            @endforelse
                                        </td>
                                        <td class="ak-c" data-label="Direct users">{{ $permission->users_count ?: '—' }}</td>
                                        <td class="ak-mono" data-label="Added" style="white-space:nowrap">
                                            {{ $permission->created_at?->format('d M Y') ?? '—' }}
                                            <div class="ak-muted ak-hide-compact">{{ $permission->created_at?->diffForHumans() }}</div>
                                        </td>
                                        <td data-label="Status">
                                            <span class="ak-status {{ $permission->is_active ? 'ak-status-green' : 'ak-status-slate' }}"><i aria-hidden="true"></i>{{ $permission->is_active ? 'Active' : 'Inactive' }}</span>
                                        </td>
                                        <td class="ak-sticky-end print:hidden" data-label="">
                                            <div class="ak-actions">
                                                <span class="ak-slot"></span>
                                                <span class="ak-slot">
                                                    @can('edit permissions')
                                                        <a href="{{ route('permissions.edit', $permission) }}" class="ak-icon" title="Edit permission" aria-label="Edit {{ $permission->name }}">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m16.86 4.49 2.65 2.65M4 20l4.2-.9 10.9-10.9a1.9 1.9 0 0 0-2.7-2.7L5.5 16.4 4 20Z" /></svg>
                                                        </a>
                                                    @endcan
                                                </span>
                                                <span class="ak-slot">
                                                    @can('edit permissions')
                                                        @php($toggle = ['url' => route('permissions.toggle-active', $permission), 'name' => $permission->name, 'roles' => $permission->roles->count(), 'users' => (int) $permission->users_count, 'active' => (bool) $permission->is_active, 'critical' => in_array($permission->name, \App\Http\Controllers\PermissionController::CRITICAL, true)])
                                                        @if ($permission->is_active)
                                                            <button type="button" class="ak-icon ak-icon-danger" title="Deactivate permission" aria-label="Deactivate {{ $permission->name }}"
                                                                @click="$dispatch('open-toggle-permission-modal', {{ \Illuminate\Support\Js::from($toggle) }})">
                                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M18.36 6.64A9 9 0 1 1 5.64 6.64M12 3v9" /></svg>
                                                            </button>
                                                        @else
                                                            <button type="button" class="ak-icon" style="color:#15803d" title="Activate permission" aria-label="Activate {{ $permission->name }}"
                                                                @click="$dispatch('open-toggle-permission-modal', {{ \Illuminate\Support\Js::from($toggle) }})">
                                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                                                            </button>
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
                    <p>Showing <b>{{ number_format($permissions->firstItem()) }}–{{ number_format($permissions->lastItem()) }}</b> of <b>{{ number_format($permissions->total()) }}</b> permissions</p>
                    <div class="ak-pager-right">
                        <div>{{ $permissions->onEachSide(1)->links() }}</div>
                    </div>
                </div>
            @else
                <div class="ak-empty">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                    @if ($filters)
                        <h2>No permissions match these filters</h2>
                        <p>Remove a filter or search with part of a permission name.</p>
                        <a href="{{ route('permissions.index') }}" class="ak-btn ak-btn-primary">Clear all filters</a>
                    @else
                        <h2>No permissions yet</h2>
                        <p>Add the first one with “Add permission”.</p>
                        @can('create permissions') <a href="{{ route('permissions.create') }}" class="ak-btn ak-btn-primary">＋ Add permission</a> @endcan
                    @endif
                </div>
            @endif
        </section>

        {{-- Deactivate / activate confirmation. A permission any role or user holds cannot be deactivated. --}}
        <div class="uf-modal" x-show="confirm.open" x-cloak style="display:none" @keydown.escape.window="confirm.open = false" role="dialog" aria-modal="true" aria-labelledby="perm-toggle-title"
            x-data="{ get blocked() { return confirm.active && (confirm.critical || confirm.roles > 0 || confirm.users > 0); } }">
            <div class="uf-modal-bg" x-show="confirm.open" x-transition.opacity @click="confirm.open = false"></div>
            <div class="uf-modal-box" x-show="confirm.open" x-transition>
                <form method="POST" :action="confirm.url" @submit="confirm.busy = true">
                    @csrf
                    <div class="uf-modal-body">
                        <span class="uf-modal-icon" :class="confirm.active ? 'ak-pill-red' : 'ak-tone-green'" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.01" /></svg></span>
                        <div>
                            <h3 id="perm-toggle-title" x-text="blocked ? (confirm.critical ? 'This permission is required' : 'This permission is in use') : ((confirm.active ? 'Deactivate ' : 'Activate ') + confirm.name + '?')"></h3>
                            <p style="margin:8px 0 0; font-size:14px; color:#334155"
                                x-text="confirm.critical && confirm.active
                                    ? confirm.name + ' is required by the user module and cannot be deactivated.'
                                    : (blocked
                                        ? confirm.name + ' is in ' + confirm.roles + ' role(s) and given directly to ' + confirm.users + ' user(s). Remove it from them before deactivating it, so nobody loses access.'
                                        : (confirm.active
                                            ? 'The permission will no longer be offered on the role and user forms. It can be activated again at any time.'
                                            : 'The permission will be offered again on the role and user forms.'))"></p>
                        </div>
                    </div>
                    <div class="uf-modal-foot">
                        <button type="button" class="ak-btn ak-btn-outline" @click="confirm.open = false" x-text="blocked ? 'Close' : 'Cancel'"></button>
                        <button type="submit" class="ak-btn" :class="confirm.active ? 'ak-btn-danger-outline' : 'ak-btn-primary'" x-show="!blocked" :disabled="confirm.busy"
                            x-text="confirm.busy ? 'Working…' : (confirm.active ? 'Deactivate permission' : 'Activate permission')"></button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
