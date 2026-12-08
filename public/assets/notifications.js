(() => {
    const popup = document.querySelector('#notification-popup');
    const content = popup.querySelector('[data-notification-content]');
    const bell = document.querySelector('.notif-btn');
    let loading = false;

    async function loadList(url, options = {}) {
        if (loading) return;
        loading = true;
        content.inert = true;
        content.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, {cache: 'no-store', ...options});
            if (!response.ok) throw new Error();
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const list = page.querySelector('.notification-page');
            if (!list) throw new Error();
            content.replaceChildren(list);
            const updatedBell = page.querySelector('.notif-btn');
            if (updatedBell) {
                bell.replaceChildren(...updatedBell.childNodes);
                bell.title = updatedBell.title;
                bell.setAttribute('aria-label', updatedBell.getAttribute('aria-label'));
            }
        } catch {
            const retry = document.createElement('button');
            retry.className = 'btn btn-secondary';
            retry.textContent = 'Muat ulang daftar';
            retry.onclick = () => loadList(bell.href);
            content.replaceChildren('Daftar notifikasi gagal dimuat. ', retry);
        } finally {
            content.inert = false;
            content.removeAttribute('aria-busy');
        }
    }

    window.addEventListener('pageshow', event => {
        if (event.persisted) loadList(bell.href);
    });

    function positionPanel() {
        if (!bell || !popup) return;
        const anchor = bell.getBoundingClientRect();
        if (anchor.width === 0 && anchor.height === 0) {
            popup.style.top = '72px';
            popup.style.right = '16px';
            popup.style.left = 'auto';
            return;
        }

        const docWidth = document.documentElement.clientWidth;
        const popupWidth = Math.min(380, docWidth - 24);

        popup.style.position = 'fixed';
        popup.style.margin = '0';
        popup.style.bottom = 'auto';
        popup.style.width = popupWidth + 'px';
        popup.style.maxHeight = Math.max(200, window.innerHeight - anchor.bottom - 20) + 'px';
        popup.style.top = Math.round(anchor.bottom + 8) + 'px';

        // Posisikan tepat di bawah ikon lonceng (sejajarkan tepi kanan popup dengan tepi kanan lonceng)
        let left = anchor.right - popupWidth;

        // Batasi agar tidak meluap keluar layar kiri (minimal 12px) atau kanan
        if (left < 12) {
            left = 12;
        }
        if (left + popupWidth > docWidth - 12) {
            left = docWidth - popupWidth - 12;
        }

        popup.style.left = Math.round(left) + 'px';
        popup.style.right = 'auto';
    }

    window.addEventListener('resize', () => {
        if (popup && popup.matches(':popover-open')) positionPanel();
    });
    window.addEventListener('scroll', () => {
        if (popup && popup.matches(':popover-open')) positionPanel();
    }, { passive: true });

    popup.addEventListener('toggle', event => {
        document.querySelectorAll('[data-notifications]').forEach(link =>
            link.setAttribute('aria-expanded', String(event.newState === 'open')));
        if (event.newState === 'open') {
            positionPanel();
        }
    });

    document.querySelectorAll('[data-notifications]').forEach(link => {
        link.setAttribute('aria-expanded', 'false');
        link.addEventListener('click', event => {
            if (!popup.showPopover) return;
            event.preventDefault();
            if (popup.matches(':popover-open')) {
                popup.hidePopover();
                return;
            }
            popup.showPopover();
            positionPanel();
            popup.focus();
            if (!loading) content.textContent = 'Memuat notifikasi…';
            loadList(link.href);
        });
    });
    popup.addEventListener('click', event => {
        const link = event.target.closest('.pagination a');
        if (!link) return;
        event.preventDefault();
        loadList(link.href);
    });
    popup.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || form.method !== 'post') return;
        event.preventDefault();
        loadList(form.action, {method: 'POST', body: new FormData(form)});
    });
})();
