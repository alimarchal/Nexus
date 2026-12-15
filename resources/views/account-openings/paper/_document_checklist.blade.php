{{--
    One documents checklist of section 19 (issue #300): each document is ticked and, once ticked, its file is uploaded
    on the same row. Uploads go through their own small request (no nested form), so the form data typed above and not
    yet saved is kept. Needs $field, $name, $values, $group and $accountOpeningRequest.
--}}
@php
    $documentSlots = \App\Support\PaperForm\PaperUploads::documentSlots($values);
    $paperUploads = $accountOpeningRequest->getMedia(\App\Support\PaperForm\PaperUploads::COLLECTION)
        ->keyBy(fn ($media) => $media->getCustomProperty('slot'));
    // The upload slots follow the saved form: a checklist that the nature of account switched on but is not saved yet has none.
    $saved = isset($documentSlots['document:'.$name.'.'.array_key_first($field['options'])]);
@endphp

<ul @class(['mt-2 divide-y divide-gray-100 rounded-md border border-gray-200 bg-white', $group]) data-document-checklist="{{ $name }}">
    @foreach ($field['options'] as $value => $optionLabel)
        @php
            $slot = 'document:'.$name.'.'.$value;
            $media = $saved ? $paperUploads->get($slot) : null;
        @endphp
        <li class="px-3 py-2 text-sm" data-document-slot="{{ $slot }}"
            @if ($saved)
                x-data="paperUpload({
                    slot: @js($slot),
                    storeUrl: @js(route('account-openings.paper.uploads.store', $accountOpeningRequest)),
                    upload: @js($media ? [
                        'name' => $media->getCustomProperty('original_filename', $media->file_name),
                        'show_url' => route('account-openings.paper.uploads.show', [$accountOpeningRequest, $media->id]),
                        'destroy_url' => route('account-openings.paper.uploads.destroy', [$accountOpeningRequest, $media->id]),
                    ] : null),
                })"
            @endif>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <label class="inline-flex min-w-0 flex-1 cursor-pointer items-center gap-2">
                    <input type="checkbox" name="data[{{ $name }}][]" value="{{ $value }}" @checked(in_array((string) $value, array_map('strval', (array) ($values[$name] ?? [])), true))
                        x-model="d.{{ $name }}" class="h-5 w-5 rounded border-gray-300">
                    <span>{{ $optionLabel }}</span>
                </label>
                @if ($saved)
                    {{-- The file input has no name, so the Save button of the form never sends it. --}}
                    <div class="flex flex-wrap items-center gap-2" x-show="upload || picked(@js($name), @js((string) $value))" @if (! $media && ! in_array((string) $value, array_map('strval', (array) ($values[$name] ?? [])), true)) x-cloak @endif>
                        <a x-show="upload" @if (! $media) x-cloak @endif :href="upload?.show_url" x-text="upload?.name" target="_blank" rel="noopener"
                            class="max-w-[12rem] truncate text-xs text-blue-700 underline" href="{{ $media ? route('account-openings.paper.uploads.show', [$accountOpeningRequest, $media->id]) : '#' }}">{{ $media?->getCustomProperty('original_filename', $media->file_name) }}</a>
                        {{-- Choosing or dropping a file uploads it at once. --}}
                        <label class="paper-drop" :class="{ 'is-over': over, 'is-busy': busy }" data-document-upload
                            @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="over = false; dropInto($refs.file, $event) && sendFile($refs.file)">
                            <svg class="size-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                            <span x-text="busy ? 'Uploading…' : (upload ? 'Replace: choose or drop' : 'Choose or drop a file')">{{ $media ? 'Replace: choose or drop' : 'Choose or drop a file' }}</span>
                            <input type="file" x-ref="file" accept=".jpg,.jpeg,.png,.pdf" class="sr-only" aria-label="File for {{ $optionLabel }}" :disabled="busy" @change="sendFile($refs.file)">
                        </label>
                        <button type="button" x-show="upload" @if (! $media) x-cloak @endif :disabled="busy" @click="removeUpload()"
                            class="rounded-md border border-red-300 px-3 py-1.5 text-xs font-semibold uppercase tracking-wide text-red-700 hover:bg-red-50 disabled:opacity-50">Remove</button>
                    </div>
                @endif
            </div>
            @if ($saved)
                <p x-show="message" x-cloak x-text="message" class="mt-1 text-xs" :class="failed ? 'text-red-600' : 'text-green-700'" role="status"></p>
            @endif
        </li>
    @endforeach
</ul>
@if ($saved)
    <p class="mt-1 text-xs text-gray-500">Tick each document you collected, then upload its scan on the same row (JPG, PNG or PDF, up to {{ \App\Support\PaperForm\PaperUploads::MAX_KILOBYTES / 1024 }} MB).</p>
@else
    <p class="mt-1 text-xs font-medium text-amber-800" data-document-save-first>Save the form first. The upload buttons for these documents then appear next to each ticked document.</p>
@endif
