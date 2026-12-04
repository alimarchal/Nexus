{{-- Typing masks for the account opening forms; inputs opt in with data-mask or data-mask-from. --}}
@once
<script>
                // Typing masks (old and new form): CNIC 12345-1234567-1, digits, phone, codes, post codes and names.
                // data-mask names the mask; data-mask-from names the document type <select> whose option carries it.
                window.aofMask = window.aofMask || function (el) {
                    let mask = el && el.dataset ? el.dataset.mask : null;
                    if (el && el.dataset && el.dataset.maskFrom && el.form) {
                        const select = el.form.querySelector('select[name="' + CSS.escape(el.dataset.maskFrom) + '"]');
                        mask = select && select.selectedOptions[0] ? (select.selectedOptions[0].dataset.mask || null) : null;
                    }
                    if (! mask || typeof el.value !== 'string') { return; }
                    const before = el.value;
                    let value = before;
                    if (mask === 'cnic') {
                        const digits = value.replace(/\D/g, '').slice(0, 13);
                        value = digits.length > 12 ? digits.slice(0, 5) + '-' + digits.slice(5, 12) + '-' + digits.slice(12) : (digits.length > 5 ? digits.slice(0, 5) + '-' + digits.slice(5) : digits);
                    } else if (mask === 'digits' || mask === 'postcode') {
                        value = value.replace(/\D/g, '');
                    } else if (mask === 'ntn') {
                        value = value.replace(/[^\d-]/g, '');
                    } else if (mask === 'local_phone') {
                        value = value.replace(/[^\d -]/g, '');
                    } else if (mask === 'postal') {
                        value = value.replace(/[^A-Za-z0-9 -]/g, '').toUpperCase();
                    } else if (mask === 'phone') {
                        value = value.replace(/[^\d+ -]/g, '').replace(/(?!^)\+/g, '');
                    } else if (mask === 'code' || mask === 'passport') {
                        value = value.replace(mask === 'passport' ? /[^A-Za-z0-9]/g : /[^A-Za-z0-9\/-]/g, '').toUpperCase();
                    } else if (mask === 'name') {
                        value = value.replace(/[^\p{L}\p{M} .'-]/gu, '');
                    }
                    if (value !== before) {
                        const end = el.selectionEnd === before.length;
                        el.value = value;
                        if (end) { el.setSelectionRange(value.length, value.length); }
                    }
                };
    // One listener for every form on the page, in the capture phase so the tidy value is what Alpine's x-model sees.
    document.addEventListener('input', (event) => window.aofMask(event.target), true);
</script>
@endonce
