@php($listUrl = session('aksic.list_url', route('aksic.index')))

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ $listUrl }}">AKSIC Loan Cases</a><span aria-hidden="true">›</span><span aria-current="page">New case</span>
                </nav>
                <h1 class="ak-title">New AKSIC case</h1>
                <p class="ak-sub">Cases start as pending. Approval generates the repayment schedule.</p>
            </div>
            <a href="{{ $listUrl }}" class="nexus-toolbar-action px-4 text-sm font-medium">
                <span aria-hidden="true">←</span> Back to cases
            </a>
        </div>
    </x-slot>

    @include('aksics._ui-style')

    <div class="ak-page">
        <x-validation-errors />

        <div class="grid min-w-0 gap-5 lg:grid-cols-[13rem_minmax(0,1fr)]">
            <nav aria-label="Form sections" class="self-start lg:sticky lg:top-24">
                <ul class="flex flex-wrap gap-1 rounded-xl border border-gray-200 bg-white p-2 text-sm font-medium text-gray-700 lg:flex-col">
                    <li><a href="#aksic-applicant" class="block rounded-lg px-3 py-2 hover:bg-gray-100">Applicant</a></li>
                    <li><a href="#aksic-business" class="block rounded-lg px-3 py-2 hover:bg-gray-100">Business &amp; location</a></li>
                    <li><a href="#aksic-financing" class="block rounded-lg px-3 py-2 hover:bg-gray-100">Financing &amp; security</a></li>
                </ul>
            </nav>

            <form method="POST" action="{{ route('aksic.store') }}" class="flex min-w-0 flex-col gap-5">
                @csrf
                @include('aksics._form')

                <div class="flex flex-wrap items-center justify-end gap-2">
                    <a href="{{ $listUrl }}" class="nexus-toolbar-action px-4 text-sm font-medium">Cancel</a>
                    <button type="submit" class="nexus-toolbar-action nexus-toolbar-primary">Create case</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
