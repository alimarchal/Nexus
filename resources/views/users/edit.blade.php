{{--
    Settings > User module > Users > Add / Edit (users/create includes this view with a new User).
    Same layout as the erp user form: 1 account, 2 roles & office, 3 extra permissions as a
    permission matrix (one row per subject, one pill per action), a live access summary, a sticky
    action bar and a review modal before saving.

    Posts exactly the fields UserController@store / @update validate: name, email, designation_id,
    password, is_active, is_super_admin, roles[] (ids), branch_id / region_id / division_id /
    head_office_id, is_president_office, permissions[] (ids) and denied_permissions[] (ids).
    Styles are plain CSS (settings.partials.ui-style).
--}}
@php
    $isCreate = ! $user->exists;
    $isSelf = ! $isCreate && $user->is(auth()->user());
    $roles->loadMissing('permissions:id');

    $selectedRoleIds = array_map('strval', old('roles', $userRoles ?? []));
    $selectedPermissionIds = array_map('strval', old('permissions', $userPermissions ?? []));
    $deniedPermissionIds = array_map('strval', old('denied_permissions', $userDenied ?? []));

    // Permissions arranged by product module (File management, Account opening ...), then by
    // subject ("view aksic claims" -> "Aksic Claims"). One row per subject, one pill per action.
    $permissionModules = \App\Support\PermissionCatalog::build($permissions);
    $idsOf = fn ($items) => collect($items)->pluck('id')->map(fn ($id) => (string) $id)->values();

    $rolePermissionMap = $roles->mapWithKeys(fn ($role) => [(string) $role->id => $idsOf($role->permissions)]);
    $permissionNames = $permissions->mapWithKeys(fn ($p) => [(string) $p->id => $p->name]);

    // Every module's permission ids, so the screen shows what the user will really have in a
    // module (role permissions + extra permissions - revoked), not only extras.
    $moduleAccess = collect($permissionModules)->mapWithKeys(fn ($permissionModule) => [
        $permissionModule['key'] => [
            'label' => $permissionModule['label'],
            'ids' => collect($permissionModule['groups'])->flatMap(fn ($g) => $idsOf($g['permissions']))->values(),
            // The module's pages open with a "view ..." permission; create/edit alone does not show them.
            'entry' => collect($permissionModule['groups'])->flatMap(fn ($g) => $g['permissions'])->filter(fn ($p) => str_starts_with($p->name, 'view '))->pluck('id')->map(fn ($id) => (string) $id)->values(),
        ],
    ]);

    $roleHelp = [
        'super-admin' => 'Full access to everything',
        'head-office' => 'Head office user, bank-wide access',
        'division' => 'Scoped to one division',
        'region' => 'Scoped to one region',
        'branch' => 'Scoped to one branch',
        'president-office' => 'Not tied to any branch or office',
    ];
    $danger = ['delete', 'revoke', 'reject', 'destroy'];

    $original = [
        'roles' => $isCreate ? [] : array_map('strval', $userRoles ?? []),
        'permissions' => $isCreate ? [] : array_map('strval', $userPermissions ?? []),
        'denied' => $isCreate ? [] : array_map('strval', $userDenied ?? []),
        'isActive' => $user->is_active ?: 'Yes',
        'isSuperAdmin' => $user->is_super_admin ?: 'No',
    ];
    $initials = collect(explode(' ', trim((string) $user->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    $designations = \App\Models\Designation::query()->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $user->designation_id))->orderBy('name')->get();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('user.module') }}">User module</a><span aria-hidden="true">›</span>
                    <a href="{{ route('users.index') }}">Users</a><span aria-hidden="true">›</span>
                    <span>{{ $isCreate ? 'Add' : 'Edit' }}</span>
                </nav>
                <h1 class="ak-title">{{ $isCreate ? 'Add New User' : 'Edit User: '.$user->name }}</h1>
                <p class="ak-sub">
                    @if ($isCreate)
                        Create the login, pick roles and the office, then add any extra permissions.
                    @else
                        {{ $user->email }} &middot; <span class="ak-scope">{{ $user->is_active === 'No' ? 'Suspended' : 'Active' }}</span>
                    @endif
                </p>
            </div>
            <div class="ak-head-actions">
                @unless ($isCreate)
                    @can('view users')
                        <a href="{{ route('users.show', $user) }}" class="ak-btn ak-btn-outline">View profile</a>
                    @endcan
                @endunless
                <a href="{{ route('users.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Back to Users</a>
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')
    @include('settings.partials.apple-ui')
    <style>
        .uf-office { display: grid; gap: 16px; grid-template-columns: 1fr; margin-top: 18px; }
        @media (min-width: 768px) { .uf-office { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .pm-act.is-role { cursor: pointer; }
        .pm-act.is-revoked { background: #fee2e2; border-color: #fca5a5; color: #991b1b; cursor: pointer; }
        .pm-act.is-revoked .pm-name { text-decoration: line-through; }
        .pm-module-tools { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 20px; background: #fcfcfd; border-bottom: 1px solid var(--ak-line); font-size: 12.5px; color: var(--ak-muted); }
        .pm-module-tools p { margin: 0; }
        .pm-module-tools .pm-summary { margin-top: 2px; font-weight: 700; color: var(--ak-text); }
        .pm-module-tools .pm-summary.is-none { color: var(--ak-muted); }
        .uf-summary .uf-mod > div + div { margin-top: 10px; }
        .uf-mod-row { display: block !important; }
    </style>

    <div class="ak-page apple-ui">
        <x-status-message />
        @if ($errors->any())
            <div class="ak-alert ak-alert-error" role="alert">
                <b>Please fix the following before saving:</b>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ $isCreate ? route('users.store') : route('users.update', $user) }}" id="user-edit-form" novalidate
            x-data="userEditForm({
                roles: {{ \Illuminate\Support\Js::from($selectedRoleIds) }},
                permissions: {{ \Illuminate\Support\Js::from($selectedPermissionIds) }},
                denied: {{ \Illuminate\Support\Js::from($deniedPermissionIds) }},
                roleMap: {{ \Illuminate\Support\Js::from($roles->mapWithKeys(fn ($r) => [(string) $r->id => $r->name])) }},
                rolePermissions: {{ \Illuminate\Support\Js::from($rolePermissionMap) }},
                permissionNames: {{ \Illuminate\Support\Js::from($permissionNames) }},
                modules: {{ \Illuminate\Support\Js::from($moduleAccess) }},
                original: {{ \Illuminate\Support\Js::from($original) }},
                isActive: {{ \Illuminate\Support\Js::from(old('is_active', $original['isActive'])) }},
                isSuperAdmin: {{ \Illuminate\Support\Js::from(old('is_super_admin', $original['isSuperAdmin'])) }},
                isCreate: {{ $isCreate ? 'true' : 'false' }},
                name: {{ \Illuminate\Support\Js::from(old('name', $user->name ?? '')) }},
                email: {{ \Illuminate\Support\Js::from(old('email', $user->email ?? '')) }},
            })"
            @submit.prevent="openReview()">
            @csrf
            @unless ($isCreate)
                @method('PUT')
            @endunless

            <div class="uf-grid">
                {{-- 1. Account -------------------------------------------------------- --}}
                <section class="uf-card" aria-labelledby="uf-account">
                    <header class="uf-card-head">
                        <div>
                            <h2 class="uf-card-title" id="uf-account"><span class="uf-step">1</span> Account</h2>
                            <p class="uf-card-sub">Login details and whether the user can sign in.</p>
                        </div>
                    </header>
                    <div class="uf-body">
                        <div class="uf-fields">
                            <div class="uf-field">
                                <label for="name">Full name <span class="uf-req">*</span></label>
                                <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" x-model="name" required maxlength="255" autocomplete="off" @if ($isCreate) autofocus @endif>
                                @error('name') <p class="uf-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="uf-field">
                                <label for="email">Email (login) <span class="uf-req">*</span></label>
                                <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" x-model="email" required autocomplete="off">
                                @error('email') <p class="uf-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="uf-field">
                                <label for="designation_id">Designation</label>
                                <select id="designation_id" name="designation_id">
                                    <option value="">—</option>
                                    @foreach ($designations as $designation)
                                        <option value="{{ $designation->id }}" @selected((string) old('designation_id', $user->designation_id) === (string) $designation->id)>{{ $designation->name }}</option>
                                    @endforeach
                                </select>
                                <p class="ak-help">Shown with the user's name on every audit entry (Settings › Designations).</p>
                                @error('designation_id') <p class="uf-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="uf-field" x-data="{ show: false }">
                                <label for="password">{{ $isCreate ? 'Password' : 'New password' }} @if ($isCreate)<span class="uf-req">*</span>@endif</label>
                                <div class="uf-pass">
                                    <input id="password" :type="show ? 'text' : 'password'" type="password" name="password" autocomplete="new-password" @if ($isCreate) required minlength="8" @endif
                                        x-model="password" placeholder="{{ $isCreate ? 'At least 8 characters' : 'Leave blank to keep current' }}">
                                    <button type="button" @click="show = !show" x-text="show ? 'Hide' : 'Show'" :aria-label="show ? 'Hide password' : 'Show password'"></button>
                                </div>
                                <p class="ak-help">Minimum 8 characters.{{ $isCreate ? '' : ' Leave blank to keep the current password.' }}</p>
                                @error('password') <p class="uf-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="uf-fields" style="grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px;">
                                <div class="uf-field">
                                    <label for="is_active">Status <span class="uf-req">*</span></label>
                                    <select id="is_active" name="is_active" x-model="isActive" @if ($isSelf) title="You cannot suspend your own account" @endif>
                                        <option value="Yes">Active</option>
                                        <option value="No" @disabled($isSelf)>Suspended</option>
                                    </select>
                                    @error('is_active') <p class="uf-error">{{ $message }}</p> @enderror
                                </div>
                                <div class="uf-field">
                                    <label for="is_super_admin">Super admin <span class="uf-req">*</span></label>
                                    <select id="is_super_admin" name="is_super_admin" x-model="isSuperAdmin">
                                        <option value="No">No</option>
                                        <option value="Yes">Yes</option>
                                    </select>
                                    @error('is_super_admin') <p class="uf-error">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Access summary ----------------------------------------------------- --}}
                <aside class="uf-card uf-summary" aria-labelledby="uf-summary">
                    <header class="uf-card-head">
                        <div>
                            <h2 class="uf-card-title" id="uf-summary">
                                <span class="ak-avatar" aria-hidden="true" x-text="initials()">{{ $initials ?: '+' }}</span>
                                Access summary
                            </h2>
                            <p class="uf-card-sub">Updates as you change roles and permissions.</p>
                        </div>
                    </header>
                    <div class="uf-body" style="display:flex; flex-direction:column; gap:16px">
                        <dl>
                            <div><dt>Status</dt><dd :style="isActive === 'Yes' ? 'color:#15803d' : 'color:#b91c1c'" x-text="isActive === 'Yes' ? 'Active' : 'Suspended'"></dd></div>
                            <div><dt>Super admin</dt><dd x-text="isSuperAdmin"></dd></div>
                            <div><dt>Roles</dt><dd x-text="roleNames().join(', ') || 'None'"></dd></div>
                            <div><dt>From roles</dt><dd x-text="fromRolesCount()"></dd></div>
                            <div><dt>Extra (individual)</dt><dd x-text="extraCount()"></dd></div>
                            <div><dt>Revoked for this user</dt><dd x-text="revokedCount()"></dd></div>
                            <div class="uf-total"><dt><b>Total access</b></dt><dd x-text="isSuperAdminRole() || isSuperAdmin === 'Yes' ? 'Everything' : totalCount() + ' permissions'"></dd></div>
                        </dl>
                        <div class="uf-mod">
                            <template x-for="(module, key) in modules" :key="key">
                                <div class="uf-mod-row">
                                    <div><span x-text="module.label"></span><b x-text="effectiveIn(module.ids) + ' / ' + module.ids.length"></b></div>
                                    <div class="uf-bar"><span :style="'width:' + (module.ids.length ? Math.round(effectiveIn(module.ids) / module.ids.length * 100) : 0) + '%'"></span></div>
                                </div>
                            </template>
                        </div>
                        <p class="uf-note uf-note-warn" x-show="isSuperAdmin === 'Yes' || isSuperAdminRole()" x-cloak>
                            Super admin skips every permission check; the permissions below do not limit this user.
                        </p>
                        <p class="uf-note uf-note-warn" x-show="isActive === 'No'" x-cloak>Suspended users cannot sign in.</p>
                    </div>
                </aside>
            </div>

            {{-- 2. Roles & office ----------------------------------------------------------- --}}
            <section class="uf-card" style="margin-top:20px" aria-labelledby="uf-roles">
                <header class="uf-card-head">
                    <div>
                        <h2 class="uf-card-title" id="uf-roles"><span class="uf-step">2</span> Roles &amp; office</h2>
                        <p class="uf-card-sub">Roles decide what the user can do; the office decides which records they see. Use step 3 only for what the role does not cover.</p>
                    </div>
                    @can('view roles')
                        <a href="{{ route('roles.index') }}" class="ak-btn ak-btn-ghost ak-btn-sm" target="_blank" rel="noopener">Manage roles ↗</a>
                    @endcan
                </header>
                <div class="uf-body">
                    <div class="uf-roles">
                        @foreach ($roles as $role)
                            <label class="uf-role" :class="roles.includes('{{ $role->id }}') && 'is-on'">
                                <input type="checkbox" name="roles[]" value="{{ $role->id }}" x-model="roles">
                                <span>
                                    <b>{{ \Illuminate\Support\Str::headline($role->name) }}</b>
                                    <small>{{ $roleHelp[$role->name] ?? 'Custom role' }} &middot; {{ $role->permissions->count() }} permissions</small>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('roles') <p class="uf-error">{{ $message }}</p> @enderror
                    <p class="uf-note uf-note-info" style="margin-top:14px" x-show="roles.length === 0" x-cloak>
                        No role selected: the user will only have the extra permissions ticked in step 3.
                    </p>

                    {{-- Office fields appear only for the role that needs them --}}
                    <div class="uf-office" x-show="!hasRole('president-office')" x-cloak>
                        <div class="uf-field" x-show="hasRole('branch')">
                            <label for="branch_id">Branch <span class="uf-req">*</span></label>
                            <select id="branch_id" name="branch_id">
                                <option value="">Select branch</option>
                                @foreach ($branches->sortBy('code') as $branch)
                                    <option value="{{ $branch->id }}" @selected((string) old('branch_id', $user->branch_id) === (string) $branch->id)>{{ $branch->code }} - {{ $branch->name }}</option>
                                @endforeach
                            </select>
                            @error('branch_id') <p class="uf-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="uf-field" x-show="hasRole('region')">
                            <label for="region_id">Region <span class="uf-req">*</span></label>
                            <select id="region_id" name="region_id">
                                <option value="">Select region</option>
                                @foreach ($regions as $region)
                                    <option value="{{ $region->id }}" @selected((string) old('region_id', $user->region_id) === (string) $region->id)>{{ $region->name }}</option>
                                @endforeach
                            </select>
                            @error('region_id') <p class="uf-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="uf-field" x-show="hasRole('division')">
                            <label for="division_id">Division <span class="uf-req">*</span></label>
                            <select id="division_id" name="division_id">
                                <option value="">Select division</option>
                                @foreach ($divisions as $division)
                                    <option value="{{ $division->id }}" @selected((string) old('division_id', $user->division_id) === (string) $division->id)>{{ $division->name }}</option>
                                @endforeach
                            </select>
                            @error('division_id') <p class="uf-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="uf-field" x-show="hasRole('head-office')">
                            <label for="head_office_id">Head office <span class="uf-req">*</span></label>
                            <select id="head_office_id" name="head_office_id">
                                <option value="">Select head office</option>
                                @foreach ($headOffices as $headOffice)
                                    <option value="{{ $headOffice->id }}" @selected((string) old('head_office_id', $user->head_office_id) === (string) $headOffice->id)>{{ $headOffice->name }}</option>
                                @endforeach
                            </select>
                            @error('head_office_id') <p class="uf-error">{{ $message }}</p> @enderror
                        </div>
                        <p class="ak-help" style="grid-column: 1 / -1; margin:0"
                            x-show="!hasRole('branch') && !hasRole('region') && !hasRole('division') && !hasRole('head-office')">
                            Select the Branch, Region, Division or Head Office role to link the user to an office.
                        </p>
                    </div>
                    <p class="uf-note uf-note-info" style="margin-top:14px" x-show="hasRole('president-office')" x-cloak>
                        President Office users are not tied to a branch, region, division or head office.
                    </p>
                    <input type="hidden" name="is_president_office" :value="hasRole('president-office') ? 1 : 0">
                </div>
            </section>

            {{-- 3. Extra permissions ------------------------------------------------------- --}}
            <section class="uf-card" style="margin-top:20px" aria-labelledby="uf-perms">
                <header class="uf-card-head">
                    <div>
                        <h2 class="uf-card-title" id="uf-perms"><span class="uf-step">3</span> Extra permissions</h2>
                        <p class="uf-card-sub">Green pills already come from a role (click one to revoke it for this user only); tick blue ones to give more.</p>
                    </div>
                </header>

                <div class="pm-toolbar">
                    <div class="ak-search">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                        <input type="search" x-model.debounce.150ms="search" placeholder="Find a permission (e.g. aksic, approve, boxes)" aria-label="Search permissions" @keydown.enter.prevent>
                    </div>
                    <div class="ak-seg ak-seg-sm" role="group" aria-label="Show">
                        <button type="button" @click="onlyGranted = false" :class="!onlyGranted && 'is-on'" :aria-pressed="!onlyGranted">All</button>
                        <button type="button" @click="onlyGranted = true" :class="onlyGranted && 'is-on'" :aria-pressed="onlyGranted">Granted only</button>
                    </div>
                    <div class="pm-legend" aria-hidden="true">
                        <span class="pm-act is-on"><span class="pm-tick">✓</span> Extra</span>
                        <span class="pm-act is-role"><span class="pm-tick">✓</span> <small>role</small> From role</span>
                        <span class="pm-act is-revoked"><span class="pm-tick">✕</span> <span class="pm-name">Revoked</span></span>
                        <span class="pm-act">Not given</span>
                    </div>
                </div>

                <div class="pm-tabs" role="tablist" aria-label="Permission modules">
                    <button type="button" role="tab" data-module-tab="all" @click="module = 'all'" :class="module === 'all' && 'is-active'" :aria-selected="module === 'all'">
                        All modules <span class="ak-count">{{ $permissions->count() }}</span>
                    </button>
                    @foreach ($permissionModules as $permissionModule)
                        <button type="button" role="tab" data-module-tab="{{ $permissionModule['key'] }}" @click="module = '{{ $permissionModule['key'] }}'"
                            :class="module === '{{ $permissionModule['key'] }}' && 'is-active'" :aria-selected="module === '{{ $permissionModule['key'] }}'"
                            title="Permissions this user will have in the module: from roles and extra, minus revoked">
                            {{ $permissionModule['label'] }}
                            {{-- Effective access (role + extra - revoked), so a role-granted module never reads as 0. --}}
                            <span class="ak-count"><span data-module-effective="{{ $permissionModule['key'] }}" x-text="effectiveIn(modules['{{ $permissionModule['key'] }}'].ids)"></span> / {{ $permissionModule['count'] }}</span>
                        </button>
                    @endforeach
                </div>

                @foreach ($permissionModules as $permissionModule)
                    <div class="pm-module-tools" x-show="module === '{{ $permissionModule['key'] }}'" x-cloak data-module-access="{{ $permissionModule['key'] }}">
                        <div>
                            <p>{{ $permissionModule['hint'] }}</p>
                            <p class="pm-summary" :class="effectiveIn(modules['{{ $permissionModule['key'] }}'].ids) ? '' : 'is-none'" x-text="moduleSummary('{{ $permissionModule['key'] }}')"></p>
                        </div>
                        <div style="display:flex; flex-wrap:wrap; gap:8px">
                            <button type="button" class="ak-btn ak-btn-outline ak-btn-sm" @click="giveModule('{{ $permissionModule['key'] }}')">Give all</button>
                            <button type="button" class="ak-btn ak-btn-danger-outline ak-btn-sm" data-module-remove="{{ $permissionModule['key'] }}" @click="removeModuleAccess('{{ $permissionModule['key'] }}')"
                                x-show="effectiveIn(modules['{{ $permissionModule['key'] }}'].ids) > 0" :disabled="isSuperAdminRole()"
                                :title="isSuperAdminRole() ? 'A super admin keeps every permission; remove the super-admin role first.' : ''">Remove all access to this module</button>
                            <button type="button" class="ak-btn ak-btn-outline ak-btn-sm" data-module-restore="{{ $permissionModule['key'] }}" @click="restoreModuleAccess('{{ $permissionModule['key'] }}')"
                                x-show="revokedIn(modules['{{ $permissionModule['key'] }}'].ids) > 0">Give back role access</button>
                        </div>
                    </div>
                @endforeach

                <div class="pm-scroll">
                    @foreach ($permissionModules as $permissionModule)
                        @php($moduleIds = collect($permissionModule['groups'])->flatMap(fn ($g) => $idsOf($g['permissions']))->values())
                        <div class="pm-section" data-module="{{ $permissionModule['key'] }}" x-show="moduleVisible('{{ $permissionModule['key'] }}') && sectionVisible({{ \Illuminate\Support\Js::from($moduleIds) }}, {{ \Illuminate\Support\Js::from(strtolower($permissionModule['label'].' '.collect($permissionModule['groups'])->flatMap(fn ($g) => $g['permissions']->pluck('name'))->implode(' '))) }})">
                            <div class="pm-section-head">
                                <h4>{{ $permissionModule['label'] }} <span x-text="effectiveIn({{ \Illuminate\Support\Js::from($moduleIds) }}) + ' of {{ $moduleIds->count() }} given'"></span></h4>
                            </div>
                            @foreach ($permissionModule['groups'] as $group)
                                @php($rowIds = $idsOf($group['permissions']))
                                @php($hay = strtolower($permissionModule['label'].' '.$group['label'].' '.$group['permissions']->pluck('name')->implode(' ')))
                                <div class="pm-row" x-show="rowVisible({{ \Illuminate\Support\Js::from($rowIds) }}, @js($hay))">
                                    <div class="pm-row-name">
                                        <span>{{ $group['label'] }}</span>
                                        @if ($rowIds->count() > 1)
                                            <button type="button" @click="toggleRow({{ \Illuminate\Support\Js::from($rowIds) }})"
                                                x-text="rowFull({{ \Illuminate\Support\Js::from($rowIds) }}) ? 'none' : 'all'" title="Give or remove every extra action on this row"></button>
                                        @endif
                                    </div>
                                    <div class="pm-acts">
                                        @foreach ($group['permissions'] as $permission)
                                            @php($id = (string) $permission->id)
                                            @php($action = \Illuminate\Support\Str::before($permission->name, ' '))
                                            {{-- Not from a role: tick to give it as an extra permission. --}}
                                            <label class="pm-act {{ in_array($action, $danger, true) ? 'is-danger' : '' }}" data-permission="{{ $permission->name }}" x-show="!viaRole('{{ $id }}')"
                                                :class="permissions.includes('{{ $id }}') && 'is-on'" title="{{ $permission->name }}">
                                                <input type="checkbox" name="permissions[]" value="{{ $id }}" x-model="permissions">
                                                {{ $action }}
                                            </label>
                                            {{-- From a role: click to revoke it for this user only (and click again to give it back). --}}
                                            <label class="pm-act" data-permission="{{ $permission->name }}" x-show="viaRole('{{ $id }}')" x-cloak
                                                :class="denied.includes('{{ $id }}') ? 'is-revoked' : 'is-role'"
                                                :title="(denied.includes('{{ $id }}') ? 'Revoked for this user (click to give back): ' : 'Given by role (click to revoke for this user): ') + rolesGranting('{{ $id }}').join(', ') + ' — {{ $permission->name }}'">
                                                <input type="checkbox" name="denied_permissions[]" value="{{ $id }}" x-model="denied" class="sr-only">
                                                <span class="pm-tick" x-text="denied.includes('{{ $id }}') ? '✕' : '✓'"></span>
                                                <span class="pm-name">{{ $action }}</span>
                                                <small x-text="denied.includes('{{ $id }}') ? 'revoked' : 'role'"></small>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                    <div class="pm-empty" x-show="!anyVisible()" x-cloak>
                        <span x-show="search.trim() !== ''">No permission matches “<span x-text="search"></span>”.</span>
                        <span x-show="search.trim() === ''">Nothing given here yet. Switch to <b>All</b> to choose permissions.</span>
                    </div>
                </div>
                @error('permissions') <p class="uf-error" style="padding:0 20px 16px">{{ $message }}</p> @enderror
            </section>

            {{-- Sticky action bar ------------------------------------------------------------ --}}
            <div class="uf-actions" style="margin-top:20px">
                <p>
                    Fields marked <span class="uf-req">*</span> are required. You will review the changes before they are saved.
                    <span class="uf-changed" x-show="!isCreate && changeCount() > 0" x-cloak x-text="changeCount() + ' unsaved ' + (changeCount() === 1 ? 'change' : 'changes')"></span>
                </p>
                <div>
                    <a href="{{ route('users.index') }}" class="ak-btn ak-btn-outline">Cancel</a>
                    <button type="submit" class="ak-btn ak-btn-primary">Review &amp; save</button>
                </div>
            </div>

            {{-- Review modal ---------------------------------------------------------------- --}}
            <div class="uf-modal" x-show="review" x-cloak style="display:none" @keydown.escape.window="review = false" role="dialog" aria-modal="true" aria-labelledby="uf-review-title">
                <div class="uf-modal-bg" x-show="review" x-transition.opacity @click="review = false"></div>
                <div class="uf-modal-box" x-show="review" x-transition>
                    <div class="uf-modal-body">
                        <span class="uf-modal-icon" :class="warnings().length ? 'ak-tone-amber' : 'ak-tone-green'" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                        </span>
                        <div style="flex:1; min-width:0">
                            <h3 id="uf-review-title">{{ $isCreate ? 'Create this user?' : 'Save changes to '.$user->name.'?' }}</h3>
                            <div class="uf-review">
                                <dl>
                                    <div><dt>Name</dt><dd x-text="name.trim() || '—'"></dd></div>
                                    <div><dt>Email</dt><dd x-text="email.trim() || '—'" style="word-break:break-all"></dd></div>
                                    <div><dt>Status</dt><dd x-text="isActive === 'Yes' ? 'Active' : 'Suspended'"></dd></div>
                                    <div><dt>Super admin</dt><dd x-text="isSuperAdmin"></dd></div>
                                    <div class="uf-wide"><dt>Roles</dt><dd x-text="roleNames().join(', ') || 'None'"></dd></div>
                                    <div><dt>Extra permissions</dt><dd x-text="extraCount()"></dd></div>
                                    <div><dt>Revoked</dt><dd x-text="revokedCount()"></dd></div>
                                    <div class="uf-wide"><dt>Modules the user can open</dt><dd data-review-modules x-text="accessibleModules().join(', ') || 'None'"></dd></div>
                                    <div class="uf-wide"><dt>Password</dt><dd x-text="password ? '{{ $isCreate ? 'Set' : 'Will be changed' }}' : '{{ $isCreate ? 'Not set' : 'Unchanged' }}'"></dd></div>
                                </dl>
                                <ul class="uf-diff" x-show="!isCreate && diff().length">
                                    <template x-for="line in diff().slice(0, 12)" :key="line.type + line.text">
                                        <li :class="line.type" x-text="(line.type === 'add' ? '+ ' : '− ') + line.text"></li>
                                    </template>
                                    <li x-show="diff().length > 12" x-text="'… and ' + (diff().length - 12) + ' more'"></li>
                                </ul>
                            </div>
                            <ul class="uf-warn" x-show="warnings().length">
                                <template x-for="w in warnings()" :key="w"><li>⚠ <span x-text="w"></span></li></template>
                            </ul>
                        </div>
                    </div>
                    <div class="uf-modal-foot">
                        <button type="button" class="ak-btn ak-btn-outline" @click="review = false">Back to form</button>
                        <button type="button" class="ak-btn ak-btn-success" @click="confirmSave()" :disabled="saving">
                            <span x-show="!saving">{{ $isCreate ? 'Create user' : 'Save changes' }}</span><span x-show="saving" x-cloak>Saving…</span>
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    @push('modals')
        <script>
            function userEditForm(config) {
                return {
                    roles: config.roles.map(String),
                    permissions: config.permissions.map(String),
                    denied: (config.denied || []).map(String),
                    roleMap: config.roleMap,
                    rolePermissions: config.rolePermissions,
                    permissionNames: config.permissionNames,
                    modules: config.modules || {},
                    original: config.original,
                    isActive: config.isActive || 'Yes',
                    isSuperAdmin: config.isSuperAdmin || 'No',
                    isCreate: config.isCreate,
                    name: config.name || '',
                    email: config.email || '',
                    password: '',
                    search: '',
                    module: 'all',
                    onlyGranted: false,
                    review: false,
                    saving: false,
                    inherited: {},
                    init() {
                        this.refreshInherited();
                        this.$watch('roles', () => this.refreshInherited());
                    },
                    // permission id => role names that grant it
                    refreshInherited() {
                        const map = {};
                        this.roles.forEach((roleId) => (this.rolePermissions[roleId] || []).forEach((id) => {
                            (map[id] = map[id] || []).push(this.roleMap[roleId]);
                        }));
                        this.inherited = map;
                    },
                    initials() {
                        const parts = this.name.trim().split(/\s+/).filter(Boolean).slice(0, 2);
                        return parts.map((part) => part[0].toUpperCase()).join('') || '+';
                    },
                    hasRole(name) { return this.roles.some((id) => this.roleMap[id] === name); },
                    roleNames() { return this.roles.map((id) => this.roleMap[id]).filter(Boolean); },
                    viaRole(id) { return id in this.inherited; },
                    rolesGranting(id) { return this.inherited[id] || []; },
                    inheritedIds() { return Object.keys(this.inherited); },
                    // A super admin passes every check (Gate::before), whatever is revoked.
                    isSuperAdminRole() { return this.hasRole('super-admin'); },
                    // A revoked permission is denied even when it is also ticked as an extra (User::hasPermissionTo).
                    hasEffective(id) {
                        if (this.isSuperAdminRole()) return true;
                        return !this.denied.includes(id) && (this.permissions.includes(id) || this.viaRole(id));
                    },
                    effectiveIn(ids) { return ids.filter((id) => this.hasEffective(id)).length; },
                    revokedIn(ids) { return ids.filter((id) => this.viaRole(id) && this.denied.includes(id)).length; },
                    fromRolesCount() { return this.inheritedIds().filter((id) => !this.denied.includes(id)).length; },
                    extraCount() { return this.permissions.filter((id) => !this.viaRole(id)).length; },
                    revokedCount() { return this.inheritedIds().filter((id) => this.denied.includes(id)).length; },
                    totalCount() { return Object.values(this.modules).reduce((sum, m) => sum + this.effectiveIn(m.ids), 0); },
                    canOpen(module) { return this.effectiveIn(module.entry && module.entry.length ? module.entry : module.ids) > 0; },
                    accessibleModules() { return Object.values(this.modules).filter((m) => this.canOpen(m)).map((m) => m.label); },
                    moduleSummary(key) {
                        const ids = this.modules[key].ids;
                        if (this.isSuperAdminRole()) {
                            return 'Super admin role: full access here, whatever is revoked. Remove the role to limit it.';
                        }
                        if (this.effectiveIn(ids) === 0) {
                            return 'No access: the user will not see this module.';
                        }
                        const fromRoles = ids.filter((id) => this.viaRole(id) && !this.denied.includes(id)).length;
                        const extra = ids.filter((id) => this.permissions.includes(id) && !this.denied.includes(id) && !this.viaRole(id)).length;
                        const summary = 'The user has ' + this.effectiveIn(ids) + ' permission(s) here: ' + fromRoles + ' from roles, ' + extra + ' extra.';
                        return this.canOpen(this.modules[key]) ? summary : summary + ' No "view" permission, so the module\'s pages stay closed.';
                    },
                    // Give every permission of the module: extras for what no role gives, and un-revoke the rest.
                    giveModule(key) {
                        const ids = this.modules[key].ids;
                        this.denied = this.denied.filter((id) => !ids.includes(id));
                        this.permissions = [...new Set([...this.permissions, ...ids.filter((id) => !this.viaRole(id))])];
                    },
                    // Revoke every role permission of the module for this user and untick its extras.
                    removeModuleAccess(key) {
                        const ids = this.modules[key].ids;
                        this.permissions = this.permissions.filter((id) => !ids.includes(id));
                        this.denied = [...new Set([...this.denied, ...ids.filter((id) => this.viaRole(id))])];
                    },
                    restoreModuleAccess(key) {
                        const ids = this.modules[key].ids;
                        this.denied = this.denied.filter((id) => !ids.includes(id));
                    },
                    extrasOf(ids) { return ids.filter((id) => !this.viaRole(id)); },
                    rowFull(ids) { const extras = this.extrasOf(ids); return extras.length > 0 && extras.every((id) => this.permissions.includes(id)); },
                    toggleRow(ids) {
                        const extras = this.extrasOf(ids);
                        this.permissions = this.rowFull(ids)
                            ? this.permissions.filter((id) => !extras.includes(id))
                            : [...new Set([...this.permissions, ...extras])];
                    },
                    moduleVisible(key) { return this.search.trim() !== '' || this.module === 'all' || this.module === key; },
                    rowVisible(ids, hay) {
                        const q = this.search.trim().toLowerCase();
                        if (q !== '' && !hay.includes(q)) return false;
                        return !this.onlyGranted || this.effectiveIn(ids) > 0 || this.revokedIn(ids) > 0;
                    },
                    sectionVisible(ids, hay) { return this.rowVisible(ids, hay); },
                    anyVisible() {
                        return Object.entries(this.modules).some(([key, m]) => this.moduleVisible(key)
                            && m.ids.some((id) => this.rowVisible([id], (m.label + ' ' + (this.permissionNames[id] || '')).toLowerCase())));
                    },
                    diff() {
                        const lines = [];
                        const name = (id) => this.permissionNames[id] || ('#' + id);
                        this.roles.filter((id) => !this.original.roles.includes(id)).forEach((id) => lines.push({ type: 'add', text: 'Role ' + this.roleMap[id] }));
                        this.original.roles.filter((id) => !this.roles.includes(id)).forEach((id) => lines.push({ type: 'rem', text: 'Role ' + this.roleMap[id] }));
                        this.permissions.filter((id) => !this.original.permissions.includes(id)).forEach((id) => lines.push({ type: 'add', text: name(id) }));
                        this.original.permissions.filter((id) => !this.permissions.includes(id)).forEach((id) => lines.push({ type: 'rem', text: name(id) }));
                        this.denied.filter((id) => !this.original.denied.includes(id)).forEach((id) => lines.push({ type: 'rem', text: name(id) + ' (revoked)' }));
                        this.original.denied.filter((id) => !this.denied.includes(id)).forEach((id) => lines.push({ type: 'add', text: name(id) + ' (given back)' }));
                        return lines;
                    },
                    changeCount() {
                        return this.diff().length
                            + (this.isActive !== this.original.isActive ? 1 : 0)
                            + (this.isSuperAdmin !== this.original.isSuperAdmin ? 1 : 0)
                            + (this.password ? 1 : 0);
                    },
                    warnings() {
                        const list = [];
                        if (this.isActive === 'No' && this.original.isActive !== 'No') list.push('The user will be suspended and can no longer sign in.');
                        if (this.isSuperAdmin !== this.original.isSuperAdmin) list.push('Super admin will change to ' + this.isSuperAdmin + '.');
                        if (this.roles.length === 0 && this.permissions.length === 0 && this.isSuperAdmin !== 'Yes') list.push('No role or permission is selected: the user can sign in but cannot open any module.');
                        if (this.original.roles.length && this.original.roles.some((id) => !this.roles.includes(id))) list.push('A role is being removed; the user loses the permissions that came only from it.');
                        const needsOffice = { branch: 'branch_id', region: 'region_id', division: 'division_id', 'head-office': 'head_office_id' };
                        Object.entries(needsOffice).forEach(([role, field]) => {
                            const el = document.getElementById(field);
                            if (this.hasRole(role) && el && !el.value) list.push('No ' + role.replace('-', ' ') + ' is selected for the ' + role + ' role.');
                        });
                        return list;
                    },
                    openReview() {
                        const form = document.getElementById('user-edit-form');
                        if (!form.reportValidity()) return;
                        this.saving = false;
                        this.review = true;
                    },
                    confirmSave() {
                        if (this.saving) return;
                        this.saving = true;
                        document.getElementById('user-edit-form').submit();
                    },
                };
            }
        </script>
    @endpush
</x-app-layout>
