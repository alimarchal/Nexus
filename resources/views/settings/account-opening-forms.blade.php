{{-- Settings > Account opening forms: switch the new and the old Account Opening Form on or off for new requests. --}}
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('settings.index') }}">Settings</a><span aria-hidden="true">›</span><span>Account opening forms</span>
                </nav>
                <h1 class="ak-title">Account opening forms</h1>
                <p class="ak-sub">Which form the branches can start a new account opening on. Switching a form off stops new requests only: a request already started on it carries on to the end.</p>
            </div>
            <div class="ak-head-actions">
                <a href="{{ route('settings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Settings</a>
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')

    <div class="ak-page space-y-4">
        <x-status-message />
        @if ($errors->any())
            <div class="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('settings.account-opening-forms.update') }}" class="ak-card space-y-4 p-5" x-data="{ on: @js(collect($forms)->map(fn ($form) => $form['enabled'])) }">
            @csrf
            @method('PUT')

            @foreach ($forms as $edition => $form)
                <div class="flex flex-wrap items-start justify-between gap-4 border-b border-gray-100 pb-4 last:border-0 last:pb-0" data-form-switch="{{ $edition }}">
                    <div class="min-w-0">
                        <input type="hidden" name="{{ $edition }}" value="0">
                        <label class="inline-flex cursor-pointer items-center gap-3 text-base font-semibold text-gray-900">
                            <input type="checkbox" name="{{ $edition }}" value="1" x-model="on.{{ $edition }}" @checked(old($edition, $form['enabled'])) class="h-5 w-5 rounded border-gray-300">
                            {{ $form['label'] }}
                        </label>
                        <p class="mt-1 text-sm text-gray-600">
                            @if ($form['saved'])
                                Set on this page.
                            @else
                                Not set on this page yet, so <code class="rounded bg-gray-100 px-1">{{ $form['env_key'] }}</code> in .env decides: {{ $form['env'] ? 'on' : 'off' }}.
                            @endif
                        </p>
                    </div>
                    <span class="rounded-full px-3 py-1 text-xs font-bold" :class="on.{{ $edition }} ? 'bg-green-100 text-green-800' : 'bg-gray-200 text-gray-700'" x-text="on.{{ $edition }} ? 'On: can be started' : 'Off: cannot be started'">{{ $form['enabled'] ? 'On: can be started' : 'Off: cannot be started' }}</span>
                </div>
            @endforeach

            <p class="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900" x-show="! on.new && ! on.old" x-cloak role="status">
                With both forms off, nobody can start a new account opening.
            </p>

            <div class="flex justify-end">
                <button type="submit" class="ak-btn ak-btn-primary">Save</button>
            </div>
        </form>
    </div>
</x-app-layout>
