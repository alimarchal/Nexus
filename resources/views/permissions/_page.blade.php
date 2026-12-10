{{--
    Settings > User module > Permissions > Add / Edit (permissions/create and permissions/edit include
    this page). Same layout as the user and role forms: the permission card, a live "where it goes"
    summary, a sticky action bar and a review modal. Posts only name, what PermissionController validates.

    @var \Spatie\Permission\Models\Permission|null $permission
--}}
@php
    $permission = $permission ?? null;
    $isCreate = ! $permission;
    $rolesCount = $isCreate ? 0 : $permission->roles()->count();
    $usersCount = $isCreate ? 0 : $permission->users()->count();
    $moduleDefinitions = collect(\App\Support\PermissionCatalog::MODULES)->map(fn ($m) => ['label' => $m['label'], 'subjects' => $m['subjects']])->values();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('user.module') }}">User module</a><span aria-hidden="true">›</span>
                    <a href="{{ route('permissions.index') }}">Permissions</a><span aria-hidden="true">›</span>
                    <span>{{ $isCreate ? 'Add' : 'Edit' }}</span>
                </nav>
                <h1 class="ak-title">{{ $isCreate ? 'Add Permission' : 'Edit Permission: '.$permission->name }}</h1>
                <p class="ak-sub">
                    @if ($isCreate)
                        A permission does nothing until a screen checks it and it is given to a role or a user.
                    @else
                        In <span class="ak-scope">{{ $rolesCount }} {{ \Illuminate\Support\Str::plural('role', $rolesCount) }}</span> &middot; given directly to {{ $usersCount }} {{ \Illuminate\Support\Str::plural('user', $usersCount) }}
                    @endif
                </p>
            </div>
            <div class="ak-head-actions">
                <a href="{{ route('permissions.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Back to Permissions</a>
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')
    @include('settings.partials.apple-ui')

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

        <form method="POST" action="{{ $isCreate ? route('permissions.store') : route('permissions.update', $permission) }}" id="permission-form" novalidate
            x-data="permissionForm({
                name: {{ \Illuminate\Support\Js::from(old('name', $permission->name ?? '')) }},
                original: {{ \Illuminate\Support\Js::from($permission->name ?? '') }},
                modules: {{ \Illuminate\Support\Js::from($moduleDefinitions) }},
                isCreate: {{ $isCreate ? 'true' : 'false' }},
            })"
            @submit.prevent="openReview()">
            @csrf
            @unless ($isCreate)
                @method('PUT')
            @endunless

            <div class="uf-grid">
                <section class="uf-card" aria-labelledby="pf-perm">
                    <header class="uf-card-head">
                        <div>
                            <h2 class="uf-card-title" id="pf-perm"><span class="uf-step">1</span> Permission</h2>
                            <p class="uf-card-sub">Use <b>action + subject</b> in lower case, e.g. <code>approve aksic</code>.</p>
                        </div>
                    </header>
                    <div class="uf-body">
                        <div class="uf-fields">
                            <div class="uf-field">
                                <label for="name">Permission name <span class="uf-req">*</span></label>
                                <input id="name" type="text" name="name" value="{{ old('name', $permission->name ?? '') }}" x-model="name" required maxlength="255" autocomplete="off" placeholder="e.g. view aksic claims" autofocus>
                                <p class="ak-help">The subject (the words after the action) decides which module it is grouped under on the user and role screens.</p>
                                @error('name') <p class="uf-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="uf-field">
                                <label for="guard_display">Guard</label>
                                <input id="guard_display" type="text" value="web" readonly title="Permissions always use the web guard">
                                <p class="ak-help">Common actions: <code>view</code>, <code>create</code>, <code>edit</code>, <code>delete</code>, <code>approve</code>.</p>
                            </div>
                        </div>
                    </div>
                </section>

                <aside class="uf-card uf-summary" aria-labelledby="pf-summary">
                    <header class="uf-card-head">
                        <div>
                            <h2 class="uf-card-title" id="pf-summary">Where it goes</h2>
                            <p class="uf-card-sub" style="margin-left:0">Updates as you type.</p>
                        </div>
                    </header>
                    <div class="uf-body" style="display:flex; flex-direction:column; gap:16px">
                        <dl>
                            <div><dt>Action</dt><dd x-text="action() || '—'"></dd></div>
                            <div><dt>Subject</dt><dd x-text="subject() || '—'"></dd></div>
                            <div><dt>Module</dt><dd x-text="moduleLabel()"></dd></div>
                            @unless ($isCreate)
                                <div class="uf-total"><dt>In roles</dt><dd>{{ $rolesCount }}</dd></div>
                                <div><dt>Given directly to users</dt><dd>{{ $usersCount }}</dd></div>
                            @endunless
                        </dl>
                        @unless ($isCreate)
                            <p class="uf-note uf-note-warn" x-show="name.trim() !== original" x-cloak>
                                Code that checks the old name (@@can, middleware) stops matching after a rename. Rename only if the code is updated too.
                            </p>
                        @endunless
                    </div>
                </aside>
            </div>

            <div class="uf-actions" style="margin-top:20px">
                <p>Fields marked <span class="uf-req">*</span> are required. You will review before saving.</p>
                <div>
                    <a href="{{ route('permissions.index') }}" class="ak-btn ak-btn-outline">Cancel</a>
                    <button type="submit" class="ak-btn ak-btn-primary">Review &amp; save</button>
                </div>
            </div>

            <div class="uf-modal" x-show="review" x-cloak style="display:none" @keydown.escape.window="review = false" role="dialog" aria-modal="true" aria-labelledby="pf-review-title">
                <div class="uf-modal-bg" x-show="review" x-transition.opacity @click="review = false"></div>
                <div class="uf-modal-box" x-show="review" x-transition>
                    <div class="uf-modal-body">
                        <span class="uf-modal-icon" :class="!isCreate && name.trim() !== original ? 'ak-tone-amber' : 'ak-tone-green'" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                        </span>
                        <div style="flex:1; min-width:0">
                            <h3 id="pf-review-title">{{ $isCreate ? 'Create this permission?' : 'Rename this permission?' }}</h3>
                            <div class="uf-review">
                                <dl>
                                    <div class="uf-wide"><dt>Permission</dt><dd x-text="name.trim() || '—'"></dd></div>
                                    <div><dt>Module</dt><dd x-text="moduleLabel()"></dd></div>
                                    <div><dt>Guard</dt><dd>web</dd></div>
                                    @unless ($isCreate)
                                        <div class="uf-wide"><dt>Was</dt><dd x-text="original"></dd></div>
                                    @endunless
                                </dl>
                            </div>
                            @unless ($isCreate)
                                <ul class="uf-warn" x-show="name.trim() !== original">
                                    <li>⚠ Code that checks the old name will stop matching. Rename only if the code is updated too.</li>
                                </ul>
                            @endunless
                        </div>
                    </div>
                    <div class="uf-modal-foot">
                        <button type="button" class="ak-btn ak-btn-outline" @click="review = false">Back to form</button>
                        <button type="button" class="ak-btn ak-btn-success" @click="confirmSave()" :disabled="saving">
                            <span x-show="!saving">{{ $isCreate ? 'Create' : 'Save' }}</span><span x-show="saving" x-cloak>Saving…</span>
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    @push('modals')
        <script>
            function permissionForm(config) {
                return {
                    name: config.name || '',
                    original: config.original || '',
                    modules: config.modules,
                    isCreate: config.isCreate,
                    review: false,
                    saving: false,
                    action() { return this.name.trim().toLowerCase().split(/\s+/)[0] || ''; },
                    subject() { const n = this.name.trim().toLowerCase(); const i = n.indexOf(' '); return i === -1 ? '' : n.slice(i + 1).trim(); },
                    // Same rule as App\Support\PermissionCatalog::moduleKey(): the first matching subject prefix wins.
                    moduleLabel() {
                        const subject = this.subject();
                        if (!subject) return '—';
                        const hit = this.modules.find((m) => m.subjects.some((p) => subject === p || subject.startsWith(p + ' ') || subject === p + 's'));
                        return hit ? hit.label : 'Other';
                    },
                    openReview() {
                        if (!document.getElementById('permission-form').reportValidity()) return;
                        this.saving = false;
                        this.review = true;
                    },
                    confirmSave() {
                        if (this.saving) return;
                        this.saving = true;
                        document.getElementById('permission-form').submit();
                    },
                };
            }
        </script>
    @endpush
</x-app-layout>
