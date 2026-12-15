{{--
    The signatures and thumb impressions of the old form, shown with the Documents step (or with every section). Inside
    the main form, so each row uploads through its own request (no nested form) and its file box has no name: Save never
    sends it, and what is typed above and not yet saved stays. The documents themselves are uploaded next to each
    document in section 19 (issue #300).
--}}
@php
    $uploads = $accountOpeningRequest->getMedia(\App\Support\PaperForm\PaperUploads::COLLECTION)
        ->keyBy(fn ($media) => $media->getCustomProperty('slot'));
    $signatureSlots = \App\Support\PaperForm\PaperUploads::signatureSlots($values);
@endphp

<div class="paper-section md:col-span-2" id="paper-uploads" data-uploads x-show="showAll || current === 'documents'" x-cloak>
    <x-aof-section title="Signatures & thumb impressions"
        subtitle="A JPG, PNG or PDF (up to {{ \App\Support\PaperForm\PaperUploads::MAX_KILOBYTES / 1024 }} MB) for each applicant. Choosing or dropping a file uploads it at once; a new file replaces the old one. The list follows the form above: save the applicant names first.">
        <ul class="divide-y divide-gray-100 rounded-md border border-gray-200">
            @foreach ($signatureSlots as $slot => $label)
                @php $media = $uploads->get($slot); @endphp
                <li class="flex flex-wrap items-center justify-between gap-3 px-3 py-2.5 text-sm" data-slot="{{ $slot }}"
                    x-data="paperUpload({
                        slot: @js($slot),
                        storeUrl: @js(route('account-openings.paper.uploads.store', $accountOpeningRequest)),
                        upload: @js($media ? [
                            'name' => $media->getCustomProperty('original_filename', $media->file_name),
                            'show_url' => route('account-openings.paper.uploads.show', [$accountOpeningRequest, $media->id]),
                            'destroy_url' => route('account-openings.paper.uploads.destroy', [$accountOpeningRequest, $media->id]),
                        ] : null),
                    })">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium text-gray-800">{{ $label }}</div>
                        <a x-show="upload" @if (! $media) x-cloak @endif :href="upload?.show_url" x-text="upload?.name" target="_blank" rel="noopener" class="text-xs text-blue-700 underline"
                            href="{{ $media ? route('account-openings.paper.uploads.show', [$accountOpeningRequest, $media->id]) : '#' }}">{{ $media?->getCustomProperty('original_filename', $media->file_name) }}</a>
                        <span x-show="! upload" @if ($media) x-cloak @endif class="text-xs text-gray-400">Nothing uploaded</span>
                        <p x-show="message" x-cloak x-text="message" class="text-xs" :class="failed ? 'text-red-600' : 'text-green-700'" role="status"></p>
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="paper-drop w-64" :class="{ 'is-over': over, 'is-busy': busy }"
                            @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="over = false; dropInto($refs.file, $event) && sendFile($refs.file)">
                            <svg class="size-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                            <span x-text="busy ? 'Uploading…' : (upload ? 'Replace: choose or drop' : 'Choose or drop a file')">{{ $media ? 'Replace: choose or drop' : 'Choose or drop a file' }}</span>
                            <input type="file" x-ref="file" accept=".jpg,.jpeg,.png,.pdf" class="sr-only" aria-label="File for {{ $label }}" :disabled="busy" @change="sendFile($refs.file)">
                        </label>
                        <button type="button" x-show="upload" @if (! $media) x-cloak @endif :disabled="busy" @click="removeUpload()"
                            class="rounded-md border border-red-300 px-3 py-1.5 text-xs font-semibold uppercase tracking-wide text-red-700 hover:bg-red-50 disabled:opacity-50">Remove</button>
                    </div>
                </li>
            @endforeach
        </ul>
    </x-aof-section>
</div>

<script>
    function paperUpload(config) {
        const token = () => document.querySelector('meta[name=csrf-token]')?.content ?? '';

        return {
            upload: config.upload,
            busy: false,
            over: false,
            // A file dropped on a drop box goes into its file input; false when nothing usable was dropped.
            dropInto(input, event) {
                if (! event.dataTransfer?.files?.length) {
                    return false;
                }
                input.files = event.dataTransfer.files;

                return true;
            },
            message: '',
            failed: false,
            async call(url, body) {
                this.busy = true;
                this.message = '';
                try {
                    const response = await fetch(url, { method: 'POST', body, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    const payload = await response.json().catch(() => ({}));
                    this.failed = ! response.ok;
                    this.message = response.ok ? payload.message : (payload.errors ? Object.values(payload.errors).flat().join(' ') : (payload.message || 'The upload failed. Try again.'));

                    return response.ok ? payload : null;
                } catch (error) {
                    this.failed = true;
                    this.message = 'The upload failed. Check your connection and try again.';

                    return null;
                } finally {
                    this.busy = false;
                }
            },
            // Tells the form which slots hold a file, for the "uploaded" count of section 19.
            announce() {
                if (config.slot) {
                    window.dispatchEvent(new CustomEvent('paper-upload', { detail: { slot: config.slot, uploaded: !! this.upload } }));
                }
            },
            // An upload from a row inside the main form, which cannot hold a form of its own.
            async sendFile(input) {
                if (! input.files.length) {
                    this.failed = true;
                    this.message = 'Choose a file first.';

                    return;
                }
                const body = new FormData();
                body.append('_token', token());
                body.append('slot', config.slot);
                body.append('file', input.files[0]);
                const payload = await this.call(config.storeUrl, body);
                if (payload) {
                    this.upload = payload.upload;
                    input.value = '';
                    this.announce();
                }
            },
            async removeUpload() {
                if (! confirm('Remove this upload?')) {
                    return;
                }
                const body = new FormData();
                body.append('_token', token());
                body.append('_method', 'DELETE');
                if (await this.call(this.upload.destroy_url, body)) {
                    this.upload = null;
                    this.announce();
                }
            },
        };
    }
</script>
