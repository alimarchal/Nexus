{{--
    Settings > User module > Roles > Add / Edit (roles/create and roles/edit include this page).
    Same layout as the user form: 1 role, a live summary, 2 permissions as a permission matrix
    (one row per subject, one pill per action), a sticky action bar and a review modal.
    Posts name, guard_name and permissions[] (ids), exactly what RoleController validates.

    @var \Spatie\Permission\Models\Role|null $role
    @var \Illuminate\Support\Collection $permissions
    @var array $rolePermissions
--}}
@php
    $role = $role ?? null;
    $isCreate = ! $role;
    $selected = array_map('strval', old('permissions', $rolePermissions ?? []));
    $original = $isCreate ? [] : array_map('strval', $rolePermissions ?? []);
    $usersCount = $isCreate ? 0 : $role->users()->count();

    $permissionModules = \App\Support\PermissionCatalog::build($permissions);
    $idsOf = fn ($items) => collect($items)->pluck('id')->map(fn ($id) => (string) $id)->values();
    $modules = collect($permissionModules)->mapWithKeys(fn ($m) => [$m['key'] => [
        'label' => $m['label'],
        'ids' => collect($m['groups'])->flatMap(fn ($g) => $idsOf($g['permissions']))->values(),
    ]]);
    $permissionNames = $permissions->mapWithKeys(fn ($p) => [(string) $p->id => $p->name]);
    $danger = ['delete', 'revoke', 'reject', 'destroy'];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('user.module') }}">User module</a><span aria-hidden="true">›</span>
                    <a href="{{ route('roles.index') }}">Roles</a><span aria-hidden="true">›</span>
                    <span>{{ $isCreate ? 'Add' : 'Edit' }}</span>
                </nav>
                <h1 class="ak-title">{{ $isCreate ? 'Add Role' : 'Edit Role: '.$role->name }}</h1>
                <p class="ak-sub">
                    @if ($isCreate)
                        A role is a named bundle of permissions. Give users roles, and extra permissions only when needed.
                    @else
                        Changes apply at once to every user who has this role &middot; <span class="ak-scope">{{ number_format($usersCount) }} {{ \Illuminate\Support\Str::plural('user', $usersCount) }}</span>
                    @endif
                </p>
            </div>
            <div class="ak-head-actions">
                @unless ($isCreate)
                    <a href="{{ route('roles.show', $role) }}" class="ak-btn ak-btn-outline">View role</a>
                @endunless
                <a href="{{ route('roles.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Back to Roles</a>
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')
    @include('settings.partials.apple-ui')
    <style>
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

        <form method="POST" action="{{ $isCreate ? route('roles.store') : route('roles.update', $role) }}" id="role-form" novalidate
            x-data="roleForm({
                selected: {{ \Illuminate\Support\Js::from($selected) }},
                original: {{ \Illuminate\Support\Js::from($original) }},
                modules: {{ \Illuminate\Support\Js::from($modules) }},
                names: {{ \Illuminate\Support\Js::from($permissionNames) }},
                name: {{ \Illuminate\Support\Js::from(old('name', $role->name ?? '')) }},
                isCreate: {{ $isCreate ? 'true' : 'false' }},
            })"
            @submit.prevent="openReview()">
            @csrf
            @unless ($isCreate)
                @method('PUT')
            @endunless
            <input type="hidden" name="guard_name" value="{{ old('guard_name', $role->guard_name ?? 'web') }}">

            <div class="uf-grid">
                <section class="uf-card" aria-labelledby="rf-role">
                    <header class="uf-card-head">
                        <div>
                            <h2 class="uf-card-title" id="rf-role"><span class="uf-step">1</span> Role</h2>
                            <p class="uf-card-sub">Name the role. Users get every permission ticked in step 2.</p>
                        </div>
                    </header>
                    <div class="uf-body">
                        <div class="uf-fields">
                            <div class="uf-field">
                                <label for="name">Role name <span class="uf-req">*</span></label>
                                <input id="name" type="text" name="name" value="{{ old('name', $role->name ?? '') }}" x-model="name" required maxlength="255" autocomplete="off" placeholder="e.g. region" @if ($isCreate) autofocus @endif>
                                <p class="ak-help">Lower case with dashes, e.g. <code>branch</code>, <code>region</code>, <code>head-office</code>.</p>
                                @error('name') <p class="uf-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="uf-field">
                                <label for="guard_display">Guard</label>
                                <input id="guard_display" type="text" value="{{ old('guard_name', $role->guard_name ?? 'web') }}" readonly title="Roles always use the web guard">
                                <p class="ak-help">Always <b>web</b> for screens people sign in to.</p>
                            </div>
                        </div>
                    </div>
                </section>

                <aside class="uf-card uf-summary" aria-labelledby="rf-summary">
                    <header class="uf-card-head">
                        <div>
                            <h2 class="uf-card-title" id="rf-summary">Summary</h2>
                            <p class="uf-card-sub" style="margin-left:0">Updates as you tick permissions.</p>
                        </div>
                    </header>
                    <div class="uf-body" style="display:flex; flex-direction:column; gap:16px">
                        <dl>
                            <div><dt>Permissions given</dt><dd x-text="selected.length + ' of {{ $permissions->count() }}'"></dd></div>
                            <div><dt>Users with this role</dt><dd>{{ number_format($usersCount) }}</dd></div>
                            <div class="uf-total" x-show="!isCreate" x-cloak><dt><b>Changes</b></dt><dd x-text="'+' + added().length + ' / −' + removed().length"></dd></div>
                        </dl>
                        <div class="uf-mod">
                            <template x-for="(module, key) in modules" :key="key">
                                <div class="uf-mod-row">
                                    <div><span x-text="module.label"></span><b x-text="selectedIn(module.ids) + ' / ' + module.ids.length"></b></div>
                                    <div class="uf-bar"><span :style="'width:' + (module.ids.length ? Math.round(selectedIn(module.ids) / module.ids.length * 100) : 0) + '%'"></span></div>
                                </div>
                            </template>
                        </div>
                        @unless ($isCreate)
                            <p class="uf-note uf-note-warn" x-show="added().length || removed().length" x-cloak>
                                {{ number_format($usersCount) }} {{ \Illuminate\Support\Str::plural('user', $usersCount) }} will get or lose these permissions at once.
                            </p>
                        @endunless
                    </div>
                </aside>
            </div>

            <section class="uf-card" style="margin-top:20px" aria-labelledby="rf-perms">
                <header class="uf-card-head">
                    <div>
                        <h2 class="uf-card-title" id="rf-perms"><span class="uf-step">2</span> Permissions <span class="ak-count" x-text="selected.length + ' given'"></span></h2>
                        <p class="uf-card-sub">One row per subject, one pill per action. Give “view” to open a module's pages, then add create / edit / approve only where needed.</p>
                    </div>
                    <div style="display:flex; gap:8px">
                        <button type="button" class="ak-btn ak-btn-outline ak-btn-sm" @click="setMany(allIds(), true)">Select all</button>
                        <button type="button" class="ak-btn ak-btn-outline ak-btn-sm" @click="setMany(allIds(), false)">Clear</button>
                    </div>
                </header>

                <div class="pm-toolbar">
                    <div class="ak-search">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                        <input type="search" x-model.debounce.150ms="search" placeholder="Find a permission (e.g. aksic, approve, boxes)" aria-label="Search permissions" @keydown.enter.prevent>
                    </div>
                    <div class="ak-seg ak-seg-sm" role="group" aria-label="Show">
                        <button type="button" @click="onlyGranted = false" :class="!onlyGranted && 'is-on'" :aria-pressed="!onlyGranted">All</button>
                        <button type="button" @click="onlyGranted = true" :class="onlyGranted && 'is-on'" :aria-pressed="onlyGranted">Given only</button>
                    </div>
                    <div class="pm-legend" aria-hidden="true">
                        <span class="pm-act is-on"><span class="pm-tick">✓</span> Given</span>
                        <span class="pm-act">Not given</span>
                    </div>
                </div>

                <div class="pm-tabs" role="tablist" aria-label="Permission modules">
                    <button type="button" role="tab" data-module-tab="all" @click="module = 'all'" :class="module === 'all' && 'is-active'" :aria-selected="module === 'all'">
                        All modules <span class="ak-count" x-text="selected.length + ' / {{ $permissions->count() }}'"></span>
                    </button>
                    @foreach ($permissionModules as $permissionModule)
                        <button type="button" role="tab" data-module-tab="{{ $permissionModule['key'] }}" @click="module = '{{ $permissionModule['key'] }}'"
                            :class="module === '{{ $permissionModule['key'] }}' && 'is-active'" :aria-selected="module === '{{ $permissionModule['key'] }}'">
                            {{ $permissionModule['label'] }}
                            <span class="ak-count" x-text="selectedIn(modules['{{ $permissionModule['key'] }}'].ids) + ' / {{ $permissionModule['count'] }}'"></span>
                        </button>
                    @endforeach
                </div>

                <div class="pm-scroll">
                    @foreach ($permissionModules as $permissionModule)
                        @php($moduleIds = collect($permissionModule['groups'])->flatMap(fn ($g) => $idsOf($g['permissions']))->values())
                        <div class="pm-section" data-module="{{ $permissionModule['key'] }}" x-show="moduleVisible('{{ $permissionModule['key'] }}') && rowVisible({{ \Illuminate\Support\Js::from($moduleIds) }}, {{ \Illuminate\Support\Js::from(strtolower($permissionModule['label'].' '.collect($permissionModule['groups'])->flatMap(fn ($g) => $g['permissions']->pluck('name'))->implode(' '))) }})">
                            <div class="pm-section-head">
                                <h4>{{ $permissionModule['label'] }} <span x-text="selectedIn({{ \Illuminate\Support\Js::from($moduleIds) }}) + ' of {{ $moduleIds->count() }} given'"></span></h4>
                                <div class="pm-links">
                                    <button type="button" @click="setMany({{ \Illuminate\Support\Js::from($moduleIds) }}, true)">Give all</button>
                                    <button type="button" class="rem" @click="setMany({{ \Illuminate\Support\Js::from($moduleIds) }}, false)">Clear</button>
                                </div>
                            </div>
                            @foreach ($permissionModule['groups'] as $group)
                                @php($rowIds = $idsOf($group['permissions']))
                                @php($hay = strtolower($permissionModule['label'].' '.$group['label'].' '.$group['permissions']->pluck('name')->implode(' ')))
                                <div class="pm-row" x-show="rowVisible({{ \Illuminate\Support\Js::from($rowIds) }}, @js($hay))">
                                    <div class="pm-row-name">
                                        <span>{{ $group['label'] }}</span>
                                        @if ($rowIds->count() > 1)
                                            <button type="button" @click="setMany({{ \Illuminate\Support\Js::from($rowIds) }}, !rowFull({{ \Illuminate\Support\Js::from($rowIds) }}))"
                                                x-text="rowFull({{ \Illuminate\Support\Js::from($rowIds) }}) ? 'none' : 'all'" title="Give or remove every action on this row"></button>
                                        @endif
                                    </div>
                                    <div class="pm-acts">
                                        @foreach ($group['permissions'] as $permission)
                                            @php($action = \Illuminate\Support\Str::before($permission->name, ' '))
                                            <label class="pm-act {{ in_array($action, $danger, true) ? 'is-danger' : '' }}" data-permission="{{ $permission->name }}" :class="selected.includes('{{ $permission->id }}') && 'is-on'" title="{{ $permission->name }}">
                                                <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" x-model="selected">
                                                {{ $action }}
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
                @error('permissions') <p class="uf-error" style="padding:0 20px 16px">{{ $message }}</p> @enderror
            </section>

            <div class="uf-actions" style="margin-top:20px">
                <p>
                    Fields marked <span class="uf-req">*</span> are required. You will review the changes before they are saved.
                    <span class="uf-changed" x-show="!isCreate && (added().length + removed().length) > 0" x-cloak x-text="(added().length + removed().length) + ' unsaved ' + ((added().length + removed().length) === 1 ? 'change' : 'changes')"></span>
                </p>
                <div>
                    <a href="{{ route('roles.index') }}" class="ak-btn ak-btn-outline">Cancel</a>
                    <button type="submit" class="ak-btn ak-btn-primary">Review &amp; save</button>
                </div>
            </div>

            <div class="uf-modal" x-show="review" x-cloak style="display:none" @keydown.escape.window="review = false" role="dialog" aria-modal="true" aria-labelledby="rf-review-title">
                <div class="uf-modal-bg" x-show="review" x-transition.opacity @click="review = false"></div>
                <div class="uf-modal-box" x-show="review" x-transition>
                    <div class="uf-modal-body">
                        <span class="uf-modal-icon" :class="!isCreate && removed().length ? 'ak-tone-amber' : 'ak-tone-green'" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                        </span>
                        <div style="flex:1; min-width:0">
                            <h3 id="rf-review-title">{{ $isCreate ? 'Create this role?' : 'Save changes to this role?' }}</h3>
                            <div class="uf-review">
                                <dl>
                                    <div><dt>Role</dt><dd x-text="name.trim() || '—'"></dd></div>
                                    <div><dt>Permissions</dt><dd x-text="selected.length"></dd></div>
                                    <div class="uf-wide"><dt>Modules</dt><dd x-text="moduleNames().join(', ') || 'None'"></dd></div>
                                    @unless ($isCreate)
                                        <div class="uf-wide"><dt>Users with this role</dt><dd>{{ number_format($usersCount) }}</dd></div>
                                    @endunless
                                </dl>
                                <ul class="uf-diff" x-show="!isCreate && (added().length || removed().length)">
                                    <template x-for="id in added().slice(0, 8)" :key="'a' + id"><li class="add" x-text="'+ ' + names[id]"></li></template>
                                    <template x-for="id in removed().slice(0, 8)" :key="'r' + id"><li class="rem" x-text="'− ' + names[id]"></li></template>
                                    <li x-show="added().length + removed().length > 16" x-text="'… and more'"></li>
                                </ul>
                            </div>
                            @unless ($isCreate)
                                <ul class="uf-warn" x-show="added().length || removed().length">
                                    <li>⚠ Every user with this role gets or loses these permissions at once.</li>
                                </ul>
                            @endunless
                        </div>
                    </div>
                    <div class="uf-modal-foot">
                        <button type="button" class="ak-btn ak-btn-outline" @click="review = false">Back to form</button>
                        <button type="button" class="ak-btn ak-btn-success" @click="confirmSave()" :disabled="saving">
                            <span x-show="!saving">{{ $isCreate ? 'Create role' : 'Save changes' }}</span><span x-show="saving" x-cloak>Saving…</span>
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    @push('modals')
        <script>
            function roleForm(config) {
                return {
                    selected: config.selected.map(String),
                    original: config.original.map(String),
                    modules: config.modules,
                    names: config.names,
                    name: config.name || '',
                    isCreate: config.isCreate,
                    search: '',
                    module: 'all',
                    onlyGranted: false,
                    review: false,
                    saving: false,
                    allIds() { return Object.values(this.modules).flatMap((m) => m.ids); },
                    selectedIn(ids) { return ids.filter((id) => this.selected.includes(id)).length; },
                    rowFull(ids) { return ids.every((id) => this.selected.includes(id)); },
                    setMany(ids, on) {
                        this.selected = on ? [...new Set([...this.selected, ...ids])] : this.selected.filter((id) => !ids.includes(id));
                    },
                    moduleVisible(key) { return this.search.trim() !== '' || this.module === 'all' || this.module === key; },
                    rowVisible(ids, hay) {
                        const q = this.search.trim().toLowerCase();
                        if (q !== '' && !hay.includes(q)) return false;
                        return !this.onlyGranted || this.selectedIn(ids) > 0;
                    },
                    moduleNames() { return Object.values(this.modules).filter((m) => this.selectedIn(m.ids) > 0).map((m) => m.label); },
                    added() { return this.selected.filter((id) => !this.original.includes(id)); },
                    removed() { return this.original.filter((id) => !this.selected.includes(id)); },
                    openReview() {
                        if (!document.getElementById('role-form').reportValidity()) return;
                        this.saving = false;
                        this.review = true;
                    },
                    confirmSave() {
                        if (this.saving) return;
                        this.saving = true;
                        document.getElementById('role-form').submit();
                    },
                };
            }
        </script>
    @endpush
</x-app-layout>
