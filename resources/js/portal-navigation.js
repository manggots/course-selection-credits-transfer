// Keep the portal shell mounted for read-only navigation. Fall back to a full
// page load when the destination needs its own document lifecycle.
const deputyWorkspace = document.querySelector('[data-deputy-workspace]');
const workspace = deputyWorkspace ?? document.querySelector('[data-portal-workspace]');
const mode = deputyWorkspace ? 'deputy' : 'portal';
const sidebar = document.getElementById(`${mode}-sidebar`);
const linkSelector = `a[data-${mode}-nav]`;
const workspaceSelector = `[data-${mode}-workspace]`;
const historyKey = `${mode}Page`;

if (workspace instanceof HTMLElement && sidebar instanceof HTMLElement) {
    const navigationLinks = [...sidebar.querySelectorAll(linkSelector)];
    const pagePaths = new Set(navigationLinks.map((link) => new URL(link.href).pathname));
    const journeyLink = mode === 'deputy'
        ? navigationLinks.find((link) => link.href.includes('/transfers'))
        : null;
    const journeyPath = journeyLink ? new URL(journeyLink.href).pathname.replace(/\/$/, '') : null;
    let pendingRequest;

    const isWorkspacePage = (url) => {
        if (url.origin !== window.location.origin) return false;
        if (pagePaths.has(url.pathname)) return true;
        if (!journeyPath || !url.pathname.startsWith(journeyPath + '/')) return false;

        return /^\d+$/.test(url.pathname.slice(journeyPath.length + 1));
    };

    const updateNavigation = (nextSidebar) => {
        const activePaths = new Set([...nextSidebar.querySelectorAll(linkSelector)]
            .filter((link) => link.getAttribute('aria-current') === 'page')
            .map((link) => new URL(link.href).pathname));

        navigationLinks.forEach((link) => {
            const active = activePaths.has(new URL(link.href).pathname);
            link.classList.toggle('is-current', active);
            if (active) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
    };

    const visit = async (url, { historyMode = 'push', scrollY = 0 } = {}) => {
        pendingRequest?.abort();
        const request = new AbortController();
        pendingRequest = request;
        workspace.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(url.href, {
                signal: request.signal,
                headers: { Accept: 'text/html' },
            });
            const html = await response.text();
            if (request.signal.aborted) return;

            const nextDocument = new DOMParser().parseFromString(html, 'text/html');
            const nextWorkspace = nextDocument.querySelector(workspaceSelector);
            const nextSidebar = nextDocument.getElementById(sidebar.id);
            const finalUrl = new URL(response.url);

            if (!response.ok || !nextWorkspace || !nextSidebar || nextWorkspace.querySelector('script')
                || finalUrl.origin !== window.location.origin) {
                window.location.assign(url.href);
                return;
            }

            if (historyMode === 'push') {
                window.history.replaceState({ ...window.history.state, [historyKey]: true, scrollY: window.scrollY }, '');
                window.history.pushState({ [historyKey]: true, scrollY: 0 }, '', finalUrl.href);
            }

            workspace.replaceChildren(...[...nextWorkspace.childNodes].map((node) => document.importNode(node, true)));
            document.title = nextDocument.title;
            updateNavigation(nextSidebar);
            window.dispatchEvent(new CustomEvent('portal-workspace-updated'));
            window.scrollTo(0, scrollY);
            workspace.focus({ preventScroll: true });
        } catch (error) {
            if (error.name !== 'AbortError') window.location.assign(url.href);
        } finally {
            if (pendingRequest === request) workspace.removeAttribute('aria-busy');
        }
    };

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey
            || event.shiftKey || event.altKey || !(event.target instanceof Element)) return;

        const link = event.target.closest('a[href]');
        if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
        if (!sidebar.contains(link) && !(mode === 'deputy' && workspace.contains(link))) return;
        if (mode === 'portal' && !link.matches(linkSelector)) return;

        const url = new URL(link.href);
        if (url.hash || !isWorkspacePage(url)) return;
        event.preventDefault();
        if (url.href !== window.location.href) visit(url);
    });

    window.history.replaceState({ ...window.history.state, [historyKey]: true, scrollY: window.scrollY }, '');
    window.addEventListener('popstate', (event) => {
        const url = new URL(window.location.href);
        if (event.state?.[historyKey] && isWorkspacePage(url)) {
            visit(url, { historyMode: 'none', scrollY: event.state.scrollY ?? 0 });
        } else {
            window.location.reload();
        }
    });
}
