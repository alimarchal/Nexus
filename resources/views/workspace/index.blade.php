<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight inline-block">
            Workspace
        </h2>

        <div class="flex justify-center items-center float-right">
            <a href="{{ route('dashboard') }}" class="nexus-toolbar-action" aria-label="Back to dashboard" title="Back to dashboard">
                <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
            </a>
        </div>
    </x-slot>

    <x-menu-page-head />
    @if ($categories !== [])
        <x-menu-apple page="workspace" title="Workspace" noun="page" :categories="$categories" mode="recent" />
    @else
        <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
            <h1 class="text-xl font-semibold tracking-tight text-gray-900">No workspace access</h1>
            <p class="mt-2 max-w-lg text-sm text-slate-600">No module has been enabled for your role yet. Ask the administrator to grant access.</p>
        </div>
    @endif
</x-app-layout>
