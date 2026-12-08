function startSelect2() {
    const $ = window.jQuery;
    if (!$?.fn.select2 || !document.body.classList.contains('nexus-workspace')) return;

    const selector = 'select';
    let labelCount = 0;
    const update = (select) => $(select).trigger('change.select2');

    function initialize(root) {
        const selects = root.matches?.(selector) ? [root] : root.querySelectorAll?.(selector) ?? [];
        for (const select of selects) {
            if (select.classList.contains('select2-hidden-accessible')) continue;

            const $select = $(select);
            const placeholder = $select.data('placeholder') || select.querySelector('option[value=""]')?.textContent.trim();
            const customerSearch = select.dataset.customerSearch;
            const dialog = select.closest('[role="dialog"], dialog');

            $select.select2({
                width: '100%',
                minimumResultsForSearch: select.dataset.search === 'always' ? 0 : 8,
                ...(placeholder && { placeholder, allowClear: $select.data('allow-clear') ?? true }),
                ...(dialog && { dropdownParent: $(dialog) }),
                ...(customerSearch && {
                    minimumInputLength: 2,
                    ajax: {
                        url: customerSearch,
                        dataType: 'json',
                        delay: 250,
                        data: ({ term }) => ({ q: term }),
                    },
                }),
            });

            const label = select.labels?.[0];
            const control = select.nextElementSibling.querySelector('.select2-selection');
            if (label) {
                label.id ||= `nexus-select-label-${++labelCount}`;
                const renderedLabel = control.getAttribute('aria-labelledby');
                control.setAttribute('aria-labelledby', renderedLabel ? `${label.id} ${renderedLabel}` : label.id);
            }

            let notifying = false;
            $select.on('select2:select select2:unselect select2:clear', () => {
                if (notifying || select.onchange) return;
                notifying = true;
                queueMicrotask(() => {
                    notifying = false;
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                });
            });
        }
    }

    let formUpdates = new Set();
    let updateScheduled = false;
    function scheduleFormUpdate(event) {
        const form = event.target.form || event.target.closest?.('form');
        if (!form) return;
        formUpdates.add(form);
        if (updateScheduled) return;

        updateScheduled = true;
        requestAnimationFrame(() => {
            const forms = formUpdates;
            formUpdates = new Set();
            updateScheduled = false;
            for (const form of forms) form.querySelectorAll('select.select2-hidden-accessible').forEach(update);
        });
    }

    document.addEventListener('change', scheduleFormUpdate);
    document.addEventListener('reset', scheduleFormUpdate);
    document.addEventListener('click', (event) => {
        const select = event.target.closest('label')?.control;
        if (!select?.classList.contains('select2-hidden-accessible') || select.disabled || event.target.closest('.select2-container')) return;
        event.preventDefault();
        $(select).select2('open');
    });

    const observer = new MutationObserver((mutations) => {
        const changed = new Set();
        for (const mutation of mutations) {
            const select = mutation.target.closest?.(selector);
            if (select) {
                changed.add(select);
                continue;
            }
            for (const node of mutation.addedNodes) {
                if (node.nodeType === Node.ELEMENT_NODE) initialize(node);
            }
        }
        changed.forEach(update);
    });

    initialize(document);
    observer.observe(document.body, { childList: true, subtree: true });
    document.addEventListener('livewire:navigated', () => initialize(document));
}

if (window.jQuery?.fn.select2) {
    startSelect2();
} else {
    document.addEventListener('DOMContentLoaded', startSelect2, { once: true });
}
