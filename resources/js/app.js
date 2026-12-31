import './portal-navigation';
import './login-visuals';

const desktopLayout = window.matchMedia('(min-width: 1024px)');

document.querySelectorAll('[data-sidebar-toggle]').forEach((sidebarToggle) => {
    if (!(sidebarToggle instanceof HTMLButtonElement)) return;

    const sidebarId = sidebarToggle.getAttribute('aria-controls');
    const sidebar = sidebarId ? document.getElementById(sidebarId) : null;
    const sidebarBackdrop = document.querySelector('[data-sidebar-backdrop]');

    if (!(sidebar instanceof HTMLElement) || !(sidebarBackdrop instanceof HTMLButtonElement)) return;

    const setSidebarOpen = (isOpen) => {
        if (desktopLayout.matches) {
            sidebar.classList.remove('-translate-x-full', 'translate-x-0');
            sidebarBackdrop.hidden = true;
            sidebar.inert = false;
        } else {
            sidebar.classList.toggle('-translate-x-full', !isOpen);
            sidebar.classList.toggle('translate-x-0', isOpen);
            sidebarBackdrop.hidden = !isOpen;
            sidebar.inert = !isOpen;
        }
        sidebarToggle.setAttribute('aria-expanded', String(isOpen));
        sidebarToggle.setAttribute('aria-label', isOpen ? 'Tutup navigasi' : 'Buka navigasi');
        document.body.classList.toggle('overflow-hidden', isOpen && !desktopLayout.matches);
    };

    setSidebarOpen(false);

    sidebarToggle.addEventListener('click', () => {
        sidebar.classList.add('is-motion-ready');
        setSidebarOpen(sidebarToggle.getAttribute('aria-expanded') !== 'true');
    });
    sidebarBackdrop.addEventListener('click', () => setSidebarOpen(false));
    sidebar.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => {
            if (!desktopLayout.matches) {
                setSidebarOpen(false);
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && sidebarToggle.getAttribute('aria-expanded') === 'true') {
            setSidebarOpen(false);
            sidebarToggle.focus();
        }
    });
    desktopLayout.addEventListener('change', () => {
        sidebar.classList.remove('is-motion-ready');
        setSidebarOpen(false);
    });

    // A page restored from browser history can retain the open mobile menu.
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            sidebar.classList.remove('is-motion-ready');
            setSidebarOpen(false);
        }
    });
});

const initializeCourseConfirmation = () => {
    const form = document.querySelector('[data-course-submission-form]');
    const modal = document.querySelector('[data-course-confirmation-modal]');

    if (!(form instanceof HTMLFormElement) || !(modal instanceof HTMLElement)) return;
    if (form.dataset.confirmationInitialized === 'true') return;
    form.dataset.confirmationInitialized = 'true';

    const cancelButton = modal.querySelector('[data-course-confirmation-cancel]');
    const confirmButton = modal.querySelector('[data-course-confirmation-confirm]');
    const backdrop = modal.querySelector('[data-course-confirmation-backdrop]');
    const dialog = modal.querySelector('[role="dialog"]');
    const codeOutput = modal.querySelector('[data-confirmation-code]');
    const nameOutput = modal.querySelector('[data-confirmation-name]');
    const creditsOutput = modal.querySelector('[data-confirmation-credits]');
    let submitting = false;
    let previousFocus;

    const closeModal = () => {
        if (submitting) return;
        modal.hidden = true;
        document.body.classList.remove('overflow-hidden');
        previousFocus?.focus();
    };

    const openModal = () => {
        const code = form.elements.namedItem('course_code');
        const name = form.elements.namedItem('course_name');
        const credits = form.elements.namedItem('credits');

        if (!(code instanceof HTMLInputElement) || !(name instanceof HTMLInputElement)
            || !(credits instanceof HTMLInputElement)) return;

        if (codeOutput) codeOutput.textContent = code.value.trim() || '—';
        if (nameOutput) nameOutput.textContent = name.value.trim() || '—';
        if (creditsOutput) creditsOutput.textContent = `${credits.value.trim() || '—'} SKS`;

        previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        modal.hidden = false;
        document.body.classList.add('overflow-hidden');
        if (cancelButton instanceof HTMLButtonElement) cancelButton.focus();
        else if (dialog instanceof HTMLElement) dialog.focus();
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        openModal();
    });

    cancelButton instanceof HTMLButtonElement
        ? cancelButton.addEventListener('click', closeModal)
        : null;
    backdrop instanceof HTMLElement
        ? backdrop.addEventListener('click', closeModal)
        : null;

    confirmButton instanceof HTMLButtonElement
        ? confirmButton.addEventListener('click', () => {
            if (submitting) return;
            submitting = true;
            confirmButton.disabled = true;
            confirmButton.textContent = 'Submitting...';
            form.submit();
        })
        : null;

    document.addEventListener('keydown', (event) => {
        if (modal.hidden) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeModal();
        }

        if (event.key === 'Tab' && dialog instanceof HTMLElement) {
            const focusable = [...dialog.querySelectorAll('button:not([disabled]), [href], input, select, textarea, [tabindex]:not([tabindex="-1"])')];
            const first = focusable[0];
            const last = focusable.at(-1);

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last?.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first?.focus();
            }
        }
    });
};

initializeCourseConfirmation();
window.addEventListener('portal-workspace-updated', initializeCourseConfirmation);
