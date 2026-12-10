{{--
    Dates typed and shown as dd-mm-yyyy, the way the bank writes them, on both the new and the old account opening form.
    Each <input type="date"> inside the given root gets a typed text box in front of it; the named date box stays in the
    form, hidden, and still sends yyyy-mm-dd, so nothing changes on the server. Call window.aofDateInputs(root) once.
--}}
@once
    <style>
        /* The browser's own picker sits behind the calendar button of the typed box. */
        .aof-date-native { position: absolute; right: 0; bottom: 0; width: 2.5rem; height: 2.625rem; opacity: 0; pointer-events: none; }
    </style>
    <script>
        window.aofDateInputs = (root) => {
            const toDisplay = (iso) => /^\d{4}-\d{2}-\d{2}$/.test(iso) ? iso.split('-').reverse().join('-') : '';

            root.querySelectorAll('input[type="date"]').forEach((date, index) => {
                const wrapper = document.createElement('div');
                const layout = [...date.classList].filter((name) => /^(mt-|mb-|block$|w-full$)/.test(name));
                wrapper.className = 'relative ' + layout.join(' ');
                date.before(wrapper);

                const text = document.createElement('input');
                text.type = 'text';
                text.inputMode = 'numeric';
                text.placeholder = 'dd-mm-yyyy';
                text.maxLength = 10;
                text.autocomplete = 'off';
                text.id = (date.id || 'aof-date-' + index) + '-display';
                text.className = [...date.classList].filter((name) => ! layout.includes(name)).join(' ') + ' block w-full pe-10';
                text.disabled = date.disabled;
                text.readOnly = date.readOnly;
                text.value = toDisplay(date.value);
                text.dataset.dateFor = date.name;
                // The browser cannot point at a hidden box when a required date is empty, so the typed box carries it.
                text.required = date.required;
                date.required = false;

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'absolute inset-y-0 end-0 flex items-center px-3 text-gray-500 hover:text-green-800';
                button.setAttribute('aria-label', 'Open calendar');
                button.tabIndex = -1;
                button.innerHTML = '<svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5"/></svg>';
                button.disabled = date.disabled || date.readOnly;

                date.classList.add('aof-date-native');
                date.tabIndex = -1;
                date.setAttribute('aria-hidden', 'true');
                wrapper.append(text, date, button);

                // The field's label now points at the box the user types in.
                if (date.id) {
                    document.querySelectorAll('label[for="' + CSS.escape(date.id) + '"]').forEach((label) => label.htmlFor = text.id);
                }

                button.addEventListener('click', () => {
                    try {
                        date.showPicker();
                    } catch (error) {
                        text.focus();
                    }
                });
                // A date picked in the calendar.
                date.addEventListener('change', () => {
                    text.value = toDisplay(date.value);
                    text.classList.remove('border-red-500');
                });
                text.addEventListener('input', () => {
                    const digits = text.value.replace(/\D/g, '').slice(0, 8);
                    text.value = [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)].filter(Boolean).join('-');
                    const [day, month, year] = text.value.split('-');
                    const iso = digits.length === 8 ? year + '-' + month + '-' + day : '';
                    const valid = iso !== '' && ! Number.isNaN(Date.parse(iso)) && new Date(iso).toISOString().startsWith(iso);
                    date.value = valid ? iso : '';
                    text.classList.toggle('border-red-500', digits.length === 8 && ! valid);
                    date.dispatchEvent(new Event('input', { bubbles: true }));
                });
            });
        };
    </script>
@endonce
