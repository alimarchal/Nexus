{{--
    Settings > User module > Users > View (/settings/user-module/users/{user}). Same layout as the erp user page:
    "what this user can open" as a permission matrix (module tabs, one row per subject, one pill
    per action tagged role / extra, with search), the profile, recent activity and the profile change log.
    Read only; changes happen on Edit. Users are never deleted: Suspend / Activate sits in the header.
--}}
@php
    $isSuper = $user->is_super_admin === 'Yes' || $user->roles->contains('name', 'super-admin');
    $initials = collect(explode(' ', trim((string) $user->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');

    $office = match (true) {
        (bool) $user->branch => ['Branch', trim(($user->branch->code ? $user->branch->code.' - ' : '').$user->branch->name)],
        (bool) $user->region => ['Region', $user->region->name],
        (bool) $user->division => ['Division', $user->division->name],
        (bool) $user->headOffice => ['Head office', $user->headOffice->name],
        (bool) $user->is_president_office => ['President office', 'All offices'],
        default => [null, null],
    };

    // Keep only modules where the user has something.
    $grantedModules = collect($modules)->map(function (array $module) use ($grants) {
        $groups = collect($module['groups'])->map(function (array $group) use ($grants) {
            $permissions = $group['permissions']->filter(fn ($permission) => isset($grants[(string) $permission->id]))->values();

            return $permissions->isEmpty() ? null : ['label' => $group['label'], 'count' => $group['permissions']->count(), 'permissions' => $permissions];
        })->filter()->values();

        return [
            'key' => $module['key'], 'label' => $module['label'], 'groups' => $groups,
            'given' => $groups->sum(fn ($group) => $group['permissions']->count()), 'total' => $module['count'],
        ];
    })->filter(fn ($module) => $module['given'] > 0)->values();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('user.module') }}">User module</a><span aria-hidden="true">›</span>
                    <a href="{{ route('users.index') }}">Users</a><span aria-hidden="true">›</span>
                    <span>{{ $user->name }}</span>
                </nav>
                <div class="ak-person" style="align-items:center; margin-top:6px">
                    <span class="ak-avatar" style="width:48px; height:48px; font-size:16px" aria-hidden="true">{{ $initials ?: '?' }}</span>
                    <div>
                        <h1 class="ak-title" style="margin:0">{{ $user->name }}</h1>
                        <p class="ak-sub" style="margin-top:2px">
                            {{ $user->email }} &middot;
                            @if ($user->is_active === 'Yes')
                                <span class="ak-status ak-status-green"><i aria-hidden="true"></i>Active</span>
                            @else
                                <span class="ak-status ak-status-red"><i aria-hidden="true"></i>Suspended</span>
                            @endif
                            @if ($isSuper) <span class="ak-pill ak-pill-red" style="margin:0">Super admin</span> @endif
                        </p>
                    </div>
                </div>
            </div>
            <div class="ak-head-actions">
                <a href="{{ route('users.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Back to Users</a>
                <button type="button" class="ak-btn ak-btn-outline" onclick="window.print()">Print</button>
                @can('edit users')
                    @unless ($user->is(auth()->user()))
                        {{-- Users are never deleted: suspend (cannot sign in) or activate again. --}}
                        <form method="POST" action="{{ route('users.toggle-active', $user) }}" x-data="{ open: false, busy: false }" @submit.prevent="open = true" style="display:inline">
                            @csrf
                            <button type="submit" class="ak-btn {{ $user->is_active === 'Yes' ? 'ak-btn-danger-outline' : 'ak-btn-outline' }}">{{ $user->is_active === 'Yes' ? 'Suspend user' : 'Activate user' }}</button>
                            <div class="uf-modal" x-show="open" x-cloak style="display:none" @keydown.escape.window="open = false" role="dialog" aria-modal="true" aria-labelledby="us-toggle-title">
                                <div class="uf-modal-bg" @click="open = false"></div>
                                <div class="uf-modal-box">
                                    <div class="uf-modal-body">
                                        <span class="uf-modal-icon {{ $user->is_active === 'Yes' ? 'ak-pill-red' : 'ak-tone-green' }}" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.01" /></svg>
                                        </span>
                                        <div>
                                            <h3 id="us-toggle-title">{{ ($user->is_active === 'Yes' ? 'Suspend ' : 'Activate ').$user->name }}?</h3>
                                            <p style="margin:8px 0 0; font-size:14px; color:#334155">
                                                {{ $user->is_active === 'Yes'
                                                    ? 'This user will no longer be able to sign in. Their records and history are retained, and the account can be reactivated at any time.'
                                                    : 'This user will be able to sign in again with their current roles and permissions.' }}
                                            </p>
                                        </div>
                                    </div>
                                    <div class="uf-modal-foot">
                                        <button type="button" class="ak-btn ak-btn-outline" @click="open = false">Cancel</button>
                                        <button type="button" class="ak-btn {{ $user->is_active === 'Yes' ? 'ak-btn-danger-outline' : 'ak-btn-primary' }}" :disabled="busy" @click="busy = true; $el.closest('form').submit()"
                                            x-text="busy ? 'Working…' : @js($user->is_active === 'Yes' ? 'Suspend user' : 'Activate user')"></button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    @endunless
                    <a href="{{ route('users.edit', $user) }}" class="ak-btn ak-btn-primary">Edit user &amp; access</a>
                @endcan
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')
    @include('settings.partials.apple-ui')
    <style>
        .us-grid { display: grid; gap: 20px; grid-template-columns: 1fr; }
        @media (min-width: 1024px) { .us-grid { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } }
        .us-list { margin: 0; display: flex; flex-direction: column; font-size: 14px; }
        .us-list > div { display: flex; justify-content: space-between; gap: 16px; padding: 10px 0; border-bottom: 1px solid #f1f5f9; }
        .us-list > div:last-child { border-bottom: 0; }
        .us-list dt { color: var(--ak-muted); }
        .us-list dd { margin: 0; font-weight: 600; color: var(--ak-text); text-align: right; word-break: break-word; }
        .us-feed { margin: 0; padding: 0; list-style: none; }
        .us-feed li { display: flex; gap: 10px; padding: 10px 0; border-bottom: 1px solid #f1f5f9; font-size: 13px; }
        .us-feed li:last-child { border-bottom: 0; }
        .us-feed i { flex: none; width: 8px; height: 8px; margin-top: 6px; border-radius: 50%; background: var(--ak-navy); }
        .us-feed small { display: block; color: var(--ak-muted); font-size: 12px; }
        @media print { .us-grid { display: block; } .uf-card { break-inside: avoid; box-shadow: none; margin-bottom: 12px; } }
    </style>

    <div class="ak-page apple-ui">
        <x-status-message />


        <div class="us-grid">
            <section class="uf-card" aria-label="What this user can open" x-data="{ module: @js($grantedModules->first()['key'] ?? 'all'), search: '' }">
                <header class="uf-card-head">
                    <div>
                        <h2 class="uf-card-title">What this user can open</h2>
                        <p class="uf-card-sub" style="margin-left:0">
                            Arranged by module. <span class="pm-act is-role" style="height:20px; font-size:11px; cursor:default">role</span> comes from a role,
                            <span class="pm-act is-on" style="height:20px; font-size:11px; cursor:default">extra</span> was given individually.
                        </p>
                    </div>
                </header>
                @if ($isSuper)
                    <p class="pm-hint">Super admins can open everything regardless of the lists below.</p>
                @endif
                @if ($grantedModules->isEmpty())
                    <p class="pm-empty">No role or permission is assigned yet, so this user cannot open anything.</p>
                @else
                    <div class="pm-toolbar">
                        <div class="ak-search">
                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                            <input type="search" x-model.debounce.150ms="search" placeholder="Find a screen, report or permission" aria-label="Search what this user can open">
                        </div>
                    </div>
                    <div class="pm-tabs" role="tablist" aria-label="Modules" x-show="search.trim() === ''">
                        <button type="button" role="tab" data-module-tab="all" @click="module = 'all'" :class="module === 'all' && 'is-active'" :aria-selected="module === 'all'">
                            All <span class="ak-count">{{ $grantedModules->sum('given') }}</span>
                        </button>
                        @foreach ($grantedModules as $module)
                            <button type="button" role="tab" data-module-tab="{{ $module['key'] }}" @click="module = '{{ $module['key'] }}'" :class="module === '{{ $module['key'] }}' && 'is-active'" :aria-selected="module === '{{ $module['key'] }}'">
                                {{ $module['label'] }} <span class="ak-count">{{ $module['given'] }} / {{ $module['total'] }}</span>
                            </button>
                        @endforeach
                    </div>
                    <div class="pm-scroll">
                        @foreach ($grantedModules as $module)
                            <div class="pm-section" data-module="{{ $module['key'] }}" x-show="search.trim() !== '' || module === 'all' || module === '{{ $module['key'] }}'">
                                <div class="pm-section-head">
                                    <h4>{{ $module['label'] }} <span>{{ $module['given'] }} of {{ $module['total'] }} given</span></h4>
                                </div>
                                @foreach ($module['groups'] as $group)
                                    @php($hay = strtolower($module['label'].' '.$group['label'].' '.$group['permissions']->pluck('name')->implode(' ')))
                                    <div class="pm-row" x-show="search.trim() === '' || @js($hay).includes(search.trim().toLowerCase())">
                                        <div class="pm-row-name">
                                            <span>{{ $group['label'] }}</span>
                                            <span class="ak-count">{{ $group['permissions']->count() }}/{{ $group['count'] }}</span>
                                        </div>
                                        <div class="pm-acts">
                                            @foreach ($group['permissions'] as $permission)
                                                @php($grant = $grants[(string) $permission->id])
                                                @php($viaRoles = array_values(array_unique($grant['roles'] ?? [])))
                                                <span class="pm-act {{ $viaRoles ? 'is-role' : 'is-on' }}" style="cursor:default"
                                                    title="{{ $permission->name }} — {{ $viaRoles ? 'from role: '.implode(', ', $viaRoles) : '' }}{{ $viaRoles && ! empty($grant['direct']) ? ' + ' : '' }}{{ ! empty($grant['direct']) ? 'given individually' : '' }}">
                                                    <span class="pm-tick">✓</span> {{ \Illuminate\Support\Str::before($permission->name, ' ') }}
                                                    <small>{{ $viaRoles ? 'role' : 'extra' }}{{ $viaRoles && ! empty($grant['direct']) ? ' + extra' : '' }}</small>
                                                </span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            <div style="display:flex; flex-direction:column; gap:20px">
                <section class="uf-card" aria-label="Profile">
                    <header class="uf-card-head"><h2 class="uf-card-title">Profile</h2></header>
                    <dl class="us-list" style="padding: 6px 20px 12px">
                        <div><dt>Full name</dt><dd>{{ $user->name }}</dd></div>
                        <div><dt>Email (login)</dt><dd>{{ $user->email }}</dd></div>
                        <div><dt>Designation</dt><dd>{{ $user->designation?->name ?? '—' }}</dd></div>
                        <div><dt>{{ $office[0] ?? 'Office' }}</dt><dd>{{ $office[1] ?? '—' }}</dd></div>
                        <div><dt>Status</dt><dd style="color: {{ $user->is_active === 'Yes' ? '#15803d' : '#b91c1c' }}">{{ $user->is_active === 'Yes' ? 'Active' : 'Suspended (cannot sign in)' }}</dd></div>
                        <div><dt>Super admin</dt><dd>{{ $isSuper ? 'Yes' : 'No' }}</dd></div>
                        <div><dt>Access</dt><dd>{{ $isSuper ? 'Everything' : number_format(count($grants)).' '.\Illuminate\Support\Str::plural('permission', count($grants)) }}</dd></div>
                        <div><dt>Roles</dt><dd>
                            @forelse ($user->roles as $role)
                                <span class="ak-pill" style="margin:0 0 4px 4px">{{ \Illuminate\Support\Str::headline($role->name) }}</span>
                            @empty
                                —
                            @endforelse
                        </dd></div>
                        <div><dt>Two-factor sign-in</dt><dd>{{ $user->two_factor_confirmed_at ? 'On' : 'Off' }}</dd></div>
                        <div><dt>Added</dt><dd>{{ $user->created_at?->format('d M Y, h:i A') ?? '—' }}</dd></div>
                        <div><dt>Last updated</dt><dd>{{ $user->updated_at?->format('d M Y, h:i A') ?? '—' }}</dd></div>
                    </dl>
                </section>

                <section class="uf-card" aria-label="Recent activity">
                    <header class="uf-card-head"><h2 class="uf-card-title">Recent activity</h2></header>
                    <ul class="us-feed" style="padding: 6px 20px 12px">
                        @forelse ($activity as $entry)
                            <li><i aria-hidden="true"></i><div>{{ $entry->description }}<small>{{ $entry->created_at?->format('d M Y H:i') }}{{ $entry->causer ? ' · '.$entry->causer->name : '' }}</small></div></li>
                        @empty
                            <li class="ak-muted">No activity recorded yet.</li>
                        @endforelse
                    </ul>
                </section>

                <section class="uf-card" aria-label="Profile change log" id="profile-changes">
                    <header class="uf-card-head"><h2 class="uf-card-title">Profile change log</h2></header>
                    <div style="padding: 6px 20px 12px; overflow-x: auto">
                        @if ($profileChanges->isEmpty())
                            <p class="ak-muted">No change to the name, email, designation, office or roles yet.</p>
                        @else
                            <table class="min-w-full text-sm">
                                <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b"><th class="py-1 pe-2">When</th><th class="py-1 pe-2">Field</th><th class="py-1 pe-2">Before</th><th class="py-1 pe-2">After</th><th class="py-1">By</th></tr></thead>
                                <tbody>
                                    @foreach ($profileChanges as $change)
                                        <tr class="border-b border-gray-100 align-top" data-profile-change="{{ $change['field'] }}">
                                            <td class="py-1 pe-2 whitespace-nowrap">{{ $change['at']?->format('d M Y H:i') }}</td>
                                            <td class="py-1 pe-2 font-semibold">{{ $change['label'] }}</td>
                                            <td class="py-1 pe-2 text-red-800 break-words">{{ $change['old'] ?? '—' }}</td>
                                            <td class="py-1 pe-2 text-green-800 break-words">{{ $change['new'] ?? '—' }}</td>
                                            <td class="py-1">{{ $change['by'] ?? 'System' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </section>
            </div>
        </div>
    </div>
</x-app-layout>
