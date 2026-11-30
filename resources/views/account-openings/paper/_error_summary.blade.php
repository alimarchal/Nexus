{{-- A short summary of the fields that failed; each message is shown in full under its own field. --}}
@if ($errors->any())
    @php
        $labels = \App\Support\PaperForm\PaperFormSchema::labelsFor($values);
        $failed = [];
        $otherErrors = [];

        foreach ($errors->keys() as $key) {
            // data.a1_dob, data.kyc_source_of_funds.0, data.recommendation.0.name and data.x_other all belong to one field.
            $name = explode('.', \Illuminate\Support\Str::after($key, 'data.'))[0];
            if (! isset($labels[$name]) && str_ends_with($name, '_other')) {
                $name = \Illuminate\Support\Str::beforeLast($name, '_other');
            }

            if (str_starts_with($key, 'data.') && isset($labels[$name])) {
                $failed[$name] = $labels[$name];
            } else {
                $otherErrors = [...$otherErrors, ...$errors->get($key)];
            }
        }

        $count = count($failed) + count($otherErrors);
    @endphp

    <div class="mb-4 rounded-md border border-red-200 bg-red-50 p-4" role="alert" data-error-summary
        x-data="{ jump(name) { const field = [...document.querySelectorAll(`[data-field='${name}']`)].find((element) => element.offsetParent !== null); if (field) { field.scrollIntoView({ behavior: 'smooth', block: 'center' }); field.querySelector('input:not([type=hidden]), select, textarea')?.focus({ preventScroll: true }); } } }">
        <div class="font-medium text-red-700">Please correct the highlighted {{ \Illuminate\Support\Str::plural('field', $count) }} ({{ $count }}).</div>

        @if ($failed !== [])
            <ul class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                @foreach ($failed as $name => $label)
                    <li><a href="#" class="text-red-700 underline hover:text-red-900" x-on:click.prevent="jump(@js($name))">{{ $label }}</a></li>
                @endforeach
            </ul>
        @endif

        @if ($otherErrors !== [])
            <ul class="mt-2 list-inside list-disc text-sm text-red-700">
                @foreach ($otherErrors as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
