{{--
    Screen helpers shared by every step of the new account opening form (included by the aof-step component):
      - the required-fields count in the sticky save bar;
      - an "Others (please specify)" box (data-other-for="field") shows only while its list has "Other" chosen;
      - dates are typed and shown as dd-mm-yyyy (the date-inputs partial), while the form still sends yyyy-mm-dd;
      - file boxes become drop areas that show the chosen file (and a preview for an image without its own);
      - an address can be copied from another address of the same step (data-copy-address).
    Everything is progressive: without JavaScript the plain fields still work and post the same values.
--}}
@include('account-openings.partials.date-inputs')
<style>
    /* Drop-downs in the same white, bordered box as the text fields (the workspace default is a grey fill). */
    .aof-wizard .select2-container .select2-selection,
    .aof-wizard .select2-container .select2-selection--single {
        min-height: 42px; background: #fff; border: 1px solid #d1d5db; border-radius: .375rem;
        box-shadow: 0 1px 2px 0 rgba(0, 0, 0, .05);
    }
    /* Select2 draws its own box after the hidden select, so it must take over the select's gap under the label. */
    .aof-wizard select.mt-1 + .select2-container { margin-top: .25rem; }
    .aof-wizard select.mt-2 + .select2-container { margin-top: .5rem; }
    .aof-wizard .select2-container--focus .select2-selection,
    .aof-wizard .select2-container--open .select2-selection { border-color: #6366f1; outline: none; box-shadow: 0 0 0 1px #6366f1; }
    .aof-wizard .select2-container .select2-selection__placeholder,
    .aof-wizard .select2-container .select2-selection__rendered[title="-"] { color: #9ca3af; }
    .aof-wizard input:disabled, .aof-wizard select:disabled, .aof-wizard textarea:disabled { background: #f3f4f6; color: #4b5563; cursor: not-allowed; }

    /* A small caption that groups the boxes of a section ("Name & parentage", "Work"). */
    .aof-wizard .aof-group { margin-top: .25rem; padding-bottom: .25rem; border-bottom: 1px solid #f1f5f9; font-size: .6875rem; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; }
    .aof-wizard .aof-group:first-child { margin-top: 0; }
    .aof-wizard [data-other-for][hidden] { display: none; }

    /* The save bar stays at the bottom of the screen. */
    .aof-save-bar { position: sticky; bottom: 0; z-index: 20; }


    /* File drop area. */
    .aof-file { display: flex; align-items: center; gap: .75rem; border: 1.5px dashed #cbd5e1; border-radius: .5rem; padding: .625rem .75rem; background: #f8fafc; cursor: pointer; transition: border-color .15s, background .15s; }
    .aof-file:hover, .aof-file.is-over { border-color: #166534; background: #f0fdf4; }
    .aof-file input[type="file"] { position: absolute; width: 1px; height: 1px; opacity: 0; overflow: hidden; }
    .aof-file img { width: 2.75rem; height: 2.75rem; object-fit: cover; border-radius: .25rem; border: 1px solid #e5e7eb; background: #fff; }
</style>

<script>
    (() => {
        const ready = (callback) => document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', callback) : callback();

        ready(() => {
            const form = document.querySelector('form[data-aof-step-form]');
            if (! form) {
                return;
            }

            /** A field is on screen; a Select2 <select> is hidden, so its container counts instead. */
            const isShown = (field) => {
                const select2 = field.nextElementSibling?.classList.contains('select2') ? field.nextElementSibling : null;

                return (select2 ?? field).getClientRects().length > 0;
            };

            /** Listen to changes, including the ones Select2 announces through jQuery only. */
            const onChange = (callback) => {
                form.addEventListener('input', callback);
                form.addEventListener('change', callback);
                if (window.jQuery) {
                    window.jQuery(form).on('change', 'select', callback);
                }
            };

            /* "Others (please specify)": shown only while its list has an "Other" option chosen. */
            const otherPattern = /\bothers?\b/i;
            form.querySelectorAll('[data-other-for]').forEach((box) => {
                const name = box.dataset.otherFor;
                const select = form.querySelector('select[name="' + CSS.escape(name) + '"]');
                const checks = [...form.querySelectorAll('input[type="checkbox"][name="' + CSS.escape(name + '[]') + '"], input[type="radio"][name="' + CSS.escape(name + '[]') + '"]')];
                const labelOf = (checkbox) => checkbox.closest('label')?.textContent ?? '';
                const hasOtherOption = select
                    ? [...select.options].some((option) => otherPattern.test(option.textContent))
                    : checks.some((checkbox) => otherPattern.test(labelOf(checkbox)));
                const text = box.querySelector('input, textarea');

                // A list without an "Other" option keeps its box, or the box could never be filled in.
                if (! hasOtherOption || ! text) {
                    return;
                }

                const otherChosen = () => select
                    ? otherPattern.test(select.selectedOptions[0]?.textContent ?? '')
                    : checks.some((checkbox) => checkbox.checked && otherPattern.test(labelOf(checkbox)));
                const sync = (byUser) => {
                    const show = otherChosen() || (! byUser && text.value.trim() !== '');
                    box.hidden = ! show;
                    // A box that shares the row with this one takes the whole row while it is hidden.
                    form.querySelectorAll('[data-widen-when-hidden="' + CSS.escape(name) + '"]').forEach((neighbour) => {
                        neighbour.style.gridColumn = show ? '' : '1 / -1';
                    });
                    if (! show && byUser) {
                        text.value = '';
                    }
                };

                sync(false);
                if (select) {
                    select.addEventListener('change', () => sync(true));
                    window.jQuery?.(select).on('change', () => sync(true));
                } else {
                    checks.forEach((checkbox) => checkbox.addEventListener('change', () => sync(true)));
                }
            });

            window.aofDateInputs(form);

            /* File boxes as drop areas. */
            form.querySelectorAll('input[type="file"]').forEach((input) => {
                const area = document.createElement('label');
                area.className = 'aof-file relative mt-1';
                const icon = document.createElement('span');
                icon.className = 'flex size-9 flex-none items-center justify-center rounded-full bg-white text-gray-500 ring-1 ring-gray-200';
                icon.innerHTML = '<svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>';
                const preview = document.createElement('img');
                preview.alt = '';
                preview.hidden = true;
                const caption = document.createElement('span');
                caption.className = 'min-w-0 text-xs text-gray-600';
                const idle = '<b class="font-semibold text-gray-800">Choose a file</b> or drop it here';
                caption.innerHTML = idle;

                input.before(area);
                area.append(icon, preview, caption, input);

                const show = () => {
                    const file = input.files?.[0];
                    caption.innerHTML = file ? '<b class="font-semibold text-gray-800"></b><br>Saved when you click Save' : idle;
                    if (file) {
                        caption.querySelector('b').textContent = file.name + ' (' + Math.max(1, Math.round(file.size / 1024)) + ' KB)';
                    }
                    const isImage = file && file.type.startsWith('image/') && ! input.hasAttribute('data-has-preview');
                    preview.hidden = ! isImage;
                    icon.hidden = isImage;
                    if (isImage) {
                        preview.src = URL.createObjectURL(file);
                    }
                };

                input.addEventListener('change', show);
                ['dragenter', 'dragover'].forEach((type) => area.addEventListener(type, (event) => {
                    event.preventDefault();
                    area.classList.add('is-over');
                }));
                ['dragleave', 'drop'].forEach((type) => area.addEventListener(type, () => area.classList.remove('is-over')));
                area.addEventListener('drop', (event) => {
                    event.preventDefault();
                    if (event.dataTransfer?.files?.length) {
                        input.files = event.dataTransfer.files;
                        input.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });
            });

            /* "Same as ..." buttons that copy one box into another. */
            form.querySelectorAll('button[data-copy-from][data-copy-to]').forEach((button) => {
                button.addEventListener('click', () => {
                    const source = form.querySelector('[name="' + CSS.escape(button.dataset.copyFrom) + '"]');
                    const target = form.querySelector('[name="' + CSS.escape(button.dataset.copyTo) + '"]');
                    if (source && target) {
                        target.value = source.value;
                        target.dispatchEvent(new Event('input', { bubbles: true }));
                        target.focus();
                    }
                });
            });

            /* Copy one address into another ("Same as ..."). */
            form.querySelectorAll('select[data-copy-address]').forEach((picker) => {
                const copy = () => {
                    const from = picker.value;
                    const to = picker.dataset.copyAddress;
                    if (! from) {
                        return;
                    }
                    form.querySelectorAll('[name^="addresses[' + CSS.escape(from) + ']["]').forEach((source) => {
                        const target = form.querySelector('[name="' + CSS.escape(source.name.replace('addresses[' + from + ']', 'addresses[' + to + ']')) + '"]');
                        if (! target) {
                            return;
                        }
                        target.value = source.value;
                        target.dispatchEvent(new Event('input', { bubbles: true }));
                        target.dispatchEvent(new Event('change', { bubbles: true }));
                        window.jQuery?.(target).filter('.select2-hidden-accessible').trigger('change.select2');
                    });
                    picker.value = '';
                    window.jQuery?.(picker).filter('.select2-hidden-accessible').val('').trigger('change.select2');
                    refresh();
                };
                // Select2 fires jQuery's change only, so listen to both.
                picker.addEventListener('change', copy);
                window.jQuery?.(picker).on('change', copy);
            });

            /* Required boxes: a label marked with the red star, or a field marked required. */
            const requiredFields = () => {
                const fields = new Set();
                // A typed date box stands for the date field it fills.
                const add = (field) => field && fields.add(field.dataset.dateFor
                    ? form.querySelector('input[type="date"][name="' + CSS.escape(field.dataset.dateFor) + '"]')
                    : field);
                form.querySelectorAll('label span[title="Required"]').forEach((star) => {
                    const label = star.closest('label');
                    add(label.htmlFor
                        ? document.getElementById(label.htmlFor)
                        : label.parentElement?.querySelector('input:not([type="hidden"]), select, textarea'));
                });
                form.querySelectorAll('[required]').forEach(add);

                return [...fields].filter((field) => field && ! field.disabled && field.type !== 'hidden' && field.type !== 'file' && isShown(field));
            };
            const isFilled = (field) => {
                if (field.type === 'checkbox' || field.type === 'radio') {
                    return [...form.querySelectorAll('[name="' + CSS.escape(field.name) + '"]')].some((other) => other.checked);
                }

                return String(field.value ?? '').trim() !== '';
            };

            /* The required-fields count in the save bar. */
            const count = document.querySelector('[data-aof-required-count]');
            const meter = document.querySelector('[data-aof-required-meter]');

            const refresh = () => {
                const required = requiredFields();
                const filled = required.filter(isFilled).length;
                if (count) {
                    const left = required.length - filled;
                    count.textContent = required.length === 0
                        ? 'No required fields on this step'
                        : filled + ' of ' + required.length + ' required fields filled' + (left > 0 ? ' · Go to next empty field' : '');
                    count.disabled = left === 0;
                }
                if (meter) {
                    meter.style.width = (required.length === 0 ? 0 : Math.round(filled / required.length * 100)) + '%';
                    meter.parentElement.hidden = required.length === 0;
                }
            };

            /* Clicking the count jumps to the next empty required field, after the one in focus. */
            let lastField = null;
            form.addEventListener('focusin', (event) => {
                if (event.target !== count && event.target.matches('input, select, textarea')) {
                    lastField = event.target;
                }
            });
            count?.addEventListener('click', () => {
                const empty = requiredFields().filter((field) => ! isFilled(field));
                if (empty.length === 0) {
                    return;
                }
                const after = (candidate) => lastField && candidate !== lastField && (lastField.compareDocumentPosition(candidate) & Node.DOCUMENT_POSITION_FOLLOWING);
                const field = empty.find(after) ?? empty[0];
                lastField = field;
                const select2 = field.nextElementSibling?.classList.contains('select2') ? field.nextElementSibling : null;
                (select2 ?? field).scrollIntoView({ behavior: 'smooth', block: 'center' });
                if (select2 && window.jQuery) {
                    window.jQuery(field).select2('open');
                } else {
                    field.focus({ preventScroll: true });
                }
            });

            let pending = null;
            const later = () => {
                clearTimeout(pending);
                pending = setTimeout(refresh, 60);
            };
            onChange(later);
            form.addEventListener('click', later);
            window.addEventListener('load', refresh);
            refresh();
        });
    })();
</script>
