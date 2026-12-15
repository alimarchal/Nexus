{{--
    Shared by the new form's steps and the old paper form:
    - an "Unsaved changes" mark next to Save and a browser prompt when leaving with unsaved changes;
    - Enter moves to the next field instead of submitting (not in text areas, buttons or Select2 searches);
    - Ctrl+S (Cmd+S) saves.
    Call window.aofFormHelpers(form, { save, mark, dirty }) once the form is on the page.
--}}
@once
    <style>
        .aof-unsaved { display: inline-flex; align-items: center; gap: .375rem; font-size: .75rem; font-weight: 600; color: #92400e; }
        .aof-unsaved::before { content: ''; width: .5rem; height: .5rem; border-radius: 9999px; background: #f59e0b; }
        .aof-unsaved[hidden] { display: none; }
    </style>
    <script>
        // options.save: what Ctrl+S does; options.mark: the element the "Unsaved changes" label goes before;
        // options.dirty: start as unsaved (the page came back with validation errors, so its values are not stored).
        window.aofFormHelpers = (form, options) => {
            let dirty = false;
            let armed = false;
            let leaving = false;

            const label = document.createElement('span');
            label.className = 'aof-unsaved';
            label.textContent = 'Unsaved changes';
            label.hidden = true;
            label.setAttribute('role', 'status');
            label.dataset.unsaved = '';
            options.mark?.before(label);

            const setDirty = (value) => {
                dirty = value;
                label.hidden = ! value;
                form.toggleAttribute('data-dirty', value);
            };
            // File boxes upload on their own and nameless boxes are never sent, so neither makes the form unsaved.
            const counts = (field) => armed && field?.name && field.type !== 'file' && field.form === form;
            const onEdit = (event) => counts(event.target) && setDirty(true);

            form.addEventListener('input', onEdit);
            form.addEventListener('change', onEdit);
            // Scripts that fill the form on load (Select2, dates, masks) are not edits. Select2 announces a choice with
            // a jQuery change only, and jQuery arrives with the deferred bundle, so both wait for the page to load.
            const arm = () => window.setTimeout(() => {
                window.jQuery?.(form).on('change', 'select', onEdit);
                armed = true;
                if (options.dirty) {
                    setDirty(true);
                }
            }, 300);
            document.readyState === 'complete' ? arm() : window.addEventListener('load', arm);

            // Listening on window runs after the form's own submit handlers, so a submit they cancel still guards.
            window.addEventListener('submit', (event) => {
                if (event.target === form && ! event.defaultPrevented) {
                    leaving = true;
                }
            });
            window.addEventListener('beforeunload', (event) => {
                if (dirty && ! leaving) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });

            const fieldSelector = 'input, select, textarea, .select2-selection';
            const skipTypes = ['hidden', 'file', 'submit', 'button', 'reset', 'image'];
            const canFocus = (field) => ! field.disabled
                && ! field.readOnly
                && ! skipTypes.includes(field.type)
                && ! field.classList.contains('select2-hidden-accessible')
                && ! field.closest('[aria-hidden="true"], .select2-search')
                && field.getClientRects().length > 0;

            form.addEventListener('keydown', (event) => {
                const field = event.target;
                if (event.key !== 'Enter' || event.shiftKey || event.ctrlKey || event.metaKey || event.altKey || event.isComposing) {
                    return;
                }
                if (field.tagName !== 'INPUT' || skipTypes.includes(field.type) || field.closest('.select2')) {
                    return;
                }
                event.preventDefault();
                const fields = [...form.querySelectorAll(fieldSelector)].filter(canFocus);
                fields[fields.indexOf(field) + 1]?.focus();
            });

            document.addEventListener('keydown', (event) => {
                if ((event.ctrlKey || event.metaKey) && ! event.altKey && event.key.toLowerCase() === 's') {
                    event.preventDefault();
                    options.save();
                }
            });

            return { isDirty: () => dirty };
        };
    </script>
@endonce
