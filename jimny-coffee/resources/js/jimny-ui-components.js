// Named data providers shared by the standard and CSP Alpine runtimes.
export function registerUiComponents(Alpine) {
    Alpine.data('jimnySidebar', () => ({
        mobileOpen: false,
        closeSidebar() { this.mobileOpen = false; },
        toggleSidebar() { this.mobileOpen = !this.mobileOpen; },
        openAttendance() {
            this.closeSidebar();
            this.$dispatch('open-presensi');
        },
    }));

    Alpine.data('jimnyDisclosure', () => ({
        open: false,
        toggleDisclosure() { this.open = !this.open; },
        closeDisclosure() { this.open = false; },
    }));

    Alpine.data('jimnyAccountEditor', () => ({
        edit: false,
        beginEdit() { this.edit = true; },
        cancelEdit() { this.edit = false; },
    }));

    Alpine.data('jimnyReportMetric', () => ({
        metric: 'total',
        get isTotal() { return this.metric === 'total'; },
        get isCount() { return this.metric === 'count'; },
        showTotal() { this.metric = 'total'; },
        showCount() { this.metric = 'count'; },
    }));

    Alpine.data('jimnySavedNotice', () => ({
        show: true,
        timer: null,
        init() {
            this.timer = setTimeout(() => { this.show = false; }, 2000);
        },
        destroy() {
            clearTimeout(this.timer);
            this.timer = null;
        },
    }));

    // The body lock belongs only to currently visible named modals.
    const visibleModals = new Set();
    let ownsBodyLock = false;
    Alpine.data('jimnyModal', () => ({
        show: false,
        name: '',
        focusOnOpen: false,
        root: null,
        focusTimer: null,
        init() {
            this.root = this.$root;
            this.name = this.root.dataset.modalName;
            this.focusOnOpen = this.root.dataset.modalFocusable === 'true';
            this.show = this.root.dataset.modalShow === 'true';
            this.$watch('show', value => this.syncVisibility(value));
            this.syncVisibility(this.show);
        },
        syncVisibility(value) {
            clearTimeout(this.focusTimer);
            this.focusTimer = null;
            if (value) {
                if (visibleModals.size === 0) {
                    ownsBodyLock = !document.body.classList.contains('overflow-y-hidden');
                }
                visibleModals.add(this.root);
                document.body.classList.add('overflow-y-hidden');
                if (this.focusOnOpen) {
                    this.focusTimer = setTimeout(() => {
                        if (this.show) this.focusables()[0]?.focus();
                    }, 100);
                }
            } else {
                visibleModals.delete(this.root);
                if (visibleModals.size === 0 && ownsBodyLock) {
                    document.body.classList.remove('overflow-y-hidden');
                    ownsBodyLock = false;
                }
            }
        },
        destroy() { this.syncVisibility(false); },
        openNamedModal(event) {
            if (event.detail === this.name) this.show = true;
        },
        closeNamedModal(event) {
            if (event.detail === this.name) this.closeModal();
        },
        closeModal() { this.show = false; },
        focusables() {
            const selector = 'a[href], button, input:not([type="hidden"]), textarea, select, details, [tabindex]';
            return Array.from(this.root.querySelectorAll(selector)).filter(el =>
                !el.matches(':disabled') && el.tabIndex >= 0 && el.getClientRects().length > 0
                && getComputedStyle(el).visibility !== 'hidden');
        },
        trapTab(event) {
            if (!this.show) return;
            const elements = this.focusables();
            if (elements.length === 0) return;
            const current = elements.indexOf(document.activeElement);
            const next = event.shiftKey
                ? (current <= 0 ? elements.length - 1 : current - 1)
                : (current + 1) % elements.length;
            event.preventDefault();
            elements[next].focus();
        },
    }));

    Alpine.data('jimnyModalTrigger', () => ({
        openModal(event) {
            this.$dispatch('open-modal', event.currentTarget.dataset.modalName);
        },
    }));

    Alpine.data('jimnyStockModal', () => ({
        stokModal: false,
        stokMode: 'tambah',
        stokMenuName: '',
        stockAction: '',
        get isStockAdd() { return this.stokMode === 'tambah'; },
        get isStockSubtract() { return this.stokMode === 'kurangi'; },
        get stockSubmitDisabled() { return !this.stokModal || !this.stockAction; },
        openStockModal(event) {
            const { stockMode, stockName, stockAction } = event.currentTarget.dataset;
            this.closeStockModal();
            if (!['tambah', 'kurangi'].includes(stockMode) || !stockAction) return;
            let url;
            try { url = new URL(stockAction, document.baseURI); } catch { return; }
            if (url.origin !== window.location.origin || url.username || url.password || url.search || url.hash
                || !new RegExp('/admin/menu/[0-9]+/' + stockMode + '-stok$').test(url.pathname)) return;
            this.stokMode = stockMode;
            this.stokMenuName = stockName ?? '';
            this.stockAction = url.href;
            this.stokModal = true;
        },
        closeStockModal() {
            this.stokModal = false;
            this.stockAction = '';
        },
        guardStockSubmit(event) {
            if (this.stockSubmitDisabled) event.preventDefault();
        },
    }));
}
