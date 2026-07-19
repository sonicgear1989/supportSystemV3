const focusableSelector = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
].join(',');

window.opsContainFocus = (event, root) => {
    if (event.key !== 'Tab' || ! root) {
        return;
    }

    const focusable = [...root.querySelectorAll(focusableSelector)]
        .filter((element) => ! element.hidden && element.getClientRects().length > 0);

    if (focusable.length === 0) {
        event.preventDefault();
        root.focus();

        return;
    }

    const first = focusable[0];
    const last = focusable.at(-1);

    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (! event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
};

window.opsFocusScope = () => ({
    root: null,
    appShell: null,
    activate(root) {
        this.root = root;
        this.appShell = document.querySelector('[data-ops-app-shell]');
        this.appShell?.setAttribute('inert', '');
    },
    deactivate() {
        this.appShell?.removeAttribute('inert');
    },
    destroy() {
        this.deactivate();
    },
    contain(event) {
        window.opsContainFocus(event, this.root);
    },
});

const seenValidationSummaries = new WeakSet();
const seenScrollTabs = new WeakSet();
const seenInvalidControls = new WeakSet();
let enhancementQueued = false;

const enhanceInterface = () => {
    enhancementQueued = false;

    document.querySelectorAll('[data-ops-field]').forEach((field) => {
        const control = field.querySelector('input, select, textarea');

        if (! control) {
            return;
        }

        const ids = [field.dataset.opsHintId, field.dataset.opsErrorId]
            .filter((id) => id && document.getElementById(id));
        const describedBy = ids.join(' ');

        if (describedBy && control.getAttribute('aria-describedby') !== describedBy) {
            control.setAttribute('aria-describedby', describedBy);
        } else if (! describedBy && control.hasAttribute('aria-describedby')) {
            control.removeAttribute('aria-describedby');
        }

        const errorId = field.dataset.opsErrorId;

        if (errorId && document.getElementById(errorId) && control.getAttribute('aria-invalid') === 'true') {
            control.setAttribute('aria-errormessage', errorId);
        } else {
            control.removeAttribute('aria-errormessage');
        }
    });

    const validationSummaries = [...document.querySelectorAll('[data-ops-validation-summary]')];

    validationSummaries.forEach((summary) => {
        if (! seenValidationSummaries.has(summary)) {
            seenValidationSummaries.add(summary);
            summary.focus({ preventScroll: true });
            summary.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });

    const newInvalidControls = [...document.querySelectorAll('[aria-invalid="true"]')]
        .filter((control) => ! seenInvalidControls.has(control));
    newInvalidControls.forEach((control) => seenInvalidControls.add(control));

    if (validationSummaries.length === 0 && newInvalidControls[0]) {
        newInvalidControls[0].focus({ preventScroll: true });
        newInvalidControls[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    document.querySelectorAll('.ops-scroll-tabs').forEach((tabs) => {
        const updateScrollState = () => {
            tabs.dataset.scrollEnd = String(tabs.scrollLeft + tabs.clientWidth >= tabs.scrollWidth - 4);
        };

        updateScrollState();

        if (! seenScrollTabs.has(tabs)) {
            seenScrollTabs.add(tabs);
            tabs.addEventListener('scroll', updateScrollState, { passive: true });
        }
    });
};

const queueEnhancement = () => {
    if (enhancementQueued) {
        return;
    }

    enhancementQueued = true;
    requestAnimationFrame(enhanceInterface);
};

document.addEventListener('DOMContentLoaded', () => {
    queueEnhancement();

    new MutationObserver(queueEnhancement).observe(document.body, {
        attributes: true,
        childList: true,
        subtree: true,
    });
});

document.addEventListener('livewire:navigated', queueEnhancement);

window.opsNavigateRow = (event, href) => {
    const target = event.target instanceof Element ? event.target : null;
    const interactiveTarget = target?.closest('a, button, input, select, textarea, summary, [role="button"]');
    const selectedText = event.type === 'click' ? window.getSelection()?.toString().trim() : '';

    if (! href || event.defaultPrevented || interactiveTarget || selectedText) {
        return;
    }

    if (window.Livewire?.navigate) {
        window.Livewire.navigate(href);

        return;
    }

    window.location.assign(href);
};
