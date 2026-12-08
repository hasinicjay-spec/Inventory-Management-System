const scan = document.querySelector('[data-scan-input]');
const badge = document.querySelector('[data-scan-badge]');

function keepFocus() {
    if (!scan) {
        return;
    }

    const active = document.activeElement;

    if (active && active !== document.body && (active.hasAttribute('data-no-refocus') || active.closest('[data-no-refocus]'))) {
        return;
    }

    scan.focus();
}

if (scan) {
    const paint = () => {
        if (!badge) {
            return;
        }

        badge.dataset.state = document.activeElement === scan ? 'on' : 'off';
    };

    keepFocus();
    scan.addEventListener('focus', paint);
    scan.addEventListener('blur', paint);
    document.addEventListener('pointerup', () => window.setTimeout(keepFocus, 40));
    paint();
}

document.querySelectorAll('[data-print]').forEach((button) => {
    button.addEventListener('click', () => window.print());
});
