document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-filter-toggle]');
    const panel = button && document.getElementById(button.getAttribute('aria-controls'));
    if (!panel) return;

    panel.hidden = !panel.hidden;
    button.setAttribute('aria-expanded', String(!panel.hidden));
    panel.classList.toggle('nexus-filter-reveal', !panel.hidden && event.detail > 0);
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || event.defaultPrevented) return;
    const panel = event.target.closest('[data-filter-panel]');
    if (!panel || panel.hidden || panel.querySelector('.select2-container--open')) return;

    const button = document.querySelector(`[data-filter-toggle][aria-controls="${panel.id}"]`);
    if (!button) return;

    panel.hidden = true;
    panel.classList.remove('nexus-filter-reveal');
    button.setAttribute('aria-expanded', 'false');
    button.focus();
});
