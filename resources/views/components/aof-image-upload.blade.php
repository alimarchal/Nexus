@props([
    'name',
    'label',
    'currentPath' => null,
    'request' => null,
    'maxKb' => 700,
    'heldPath' => null,
    'heldName' => null,
])

@php
    $inputId = 'aof-image-'.\Illuminate\Support\Str::slug($name);
    // "holders[0][signature_image]" posts under the validation key "holders.0.signature_image".
    $errorKey = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $currentUrl = $currentPath && $request ? \App\Support\AccountOpeningFiles::url($request, $currentPath) : null;
    // An image chosen before a save that failed validation, held so it need not be chosen again (issue #330).
    $heldUrl = $heldName && $request && \App\Support\AccountOpeningFiles::isHeld($request, $heldPath) ? \App\Support\AccountOpeningFiles::url($request, $heldPath) : null;
    $shownUrl = $heldUrl ?? $currentUrl;
@endphp

{{--
    Image picker for the AOF wizard. Phone photos are usually several MB, while
    the server takes 2 MB at most (both the validation rule and PHP's own upload
    limit), and the picker also offers formats such as WebP / HEIC that the
    validation rejects. So the browser shrinks the picked image to a JPEG of at
    most `maxKb` before the form is sent, and shows a preview of what will be saved.
--}}
<div {{ $attributes }} x-data="{
        previewUrl: @js($shownUrl),
        fileName: '',
        status: '',
        error: '',
        maxBytes: {{ (int) $maxKb }} * 1024,
        async picked(event) {
            const input = event.target;
            const file = input.files[0];
            this.error = '';
            this.status = '';
            this.fileName = '';

            if (! file) {
                this.previewUrl = @js($shownUrl);

                return;
            }

            if (! file.type.startsWith('image/')) {
                this.reject(input, 'Please choose an image file (JPG or PNG).');

                return;
            }

            let upload = file;

            if (! ['image/jpeg', 'image/png'].includes(file.type) || file.size > this.maxBytes) {
                this.status = 'Preparing image...';

                try {
                    upload = await this.shrink(file);
                } catch (e) {
                    this.reject(input, 'This image could not be read. Please choose a JPG or PNG file.');

                    return;
                }

                const transfer = new DataTransfer();
                transfer.items.add(upload);
                input.files = transfer.files;
            }

            this.fileName = upload.name + ' (' + Math.max(1, Math.round(upload.size / 1024)) + ' KB)';
            this.status = '';
            this.previewUrl = URL.createObjectURL(upload);
        },
        reject(input, message) {
            input.value = '';
            this.status = '';
            this.error = message;
            this.previewUrl = @js($shownUrl);
        },
        async shrink(file) {
            const bitmap = await createImageBitmap(file);
            let side = 1600;
            let quality = 0.85;
            let blob = null;

            for (let attempt = 0; attempt < 8; attempt++) {
                const scale = Math.min(1, side / Math.max(bitmap.width, bitmap.height));
                const canvas = document.createElement('canvas');
                canvas.width = Math.max(1, Math.round(bitmap.width * scale));
                canvas.height = Math.max(1, Math.round(bitmap.height * scale));
                const context = canvas.getContext('2d');
                context.fillStyle = '#ffffff';
                context.fillRect(0, 0, canvas.width, canvas.height);
                context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));

                if (blob && blob.size <= this.maxBytes) {
                    break;
                }

                side = Math.round(side * 0.8);
                quality = Math.max(0.6, quality - 0.05);
            }

            bitmap.close();

            if (! blob) {
                throw new Error('Image could not be encoded.');
            }

            return new File([blob], file.name.replace(/\.[^.]*$/, '') + '.jpg', { type: 'image/jpeg' });
        },
    }">
    <x-label :for="$inputId" :value="$label" />
    <input id="{{ $inputId }}" type="file" name="{{ $name }}" accept="image/*" x-on:change="picked($event)" data-has-preview
        class="mt-1 block w-full text-xs text-gray-700 dark:text-gray-300">
    @if ($heldUrl)
        <input type="hidden" name="{{ $heldName }}" value="{{ $heldPath }}" data-held-image>
    @endif
    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">JPG or PNG. Large photos are resized automatically.</p>

    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400" x-show="status" x-text="status" x-cloak></p>
    <p class="mt-1 text-xs text-red-600" x-show="error" x-text="error" x-cloak></p>
    <x-input-error :for="$errorKey" class="mt-1 text-xs" />

    <div class="mt-2 flex items-center gap-3" x-show="previewUrl" @if (! $shownUrl) x-cloak @endif>
        <img :src="previewUrl" @if ($shownUrl) src="{{ $shownUrl }}" @endif alt="{{ $label }} preview"
            class="h-24 w-20 rounded border border-gray-300 bg-white object-cover dark:border-gray-600">
        <div class="text-xs">
            <p class="text-gray-700 dark:text-gray-300" x-show="fileName" x-text="'Selected: ' + fileName + ' (saved when you click Save)'"></p>
            @if ($heldUrl)
                <p class="font-semibold text-green-800 dark:text-green-400" x-show="! fileName" data-held-note>Kept from your last try: saved when you click Save.</p>
            @elseif ($currentUrl)
                <a class="text-blue-600 underline dark:text-blue-400" target="_blank" href="{{ $currentUrl }}"
                    x-show="! fileName">View current</a>
            @endif
        </div>
    </div>
</div>
