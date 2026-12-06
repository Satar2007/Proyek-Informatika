// Exercises the actual POS script with mock browser/API/Swal boundaries.
// No database, browser, network, or real payment is used.
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const crypto = require('node:crypto');

const blade = fs.readFileSync(path.join(__dirname, '../../resources/views/kasir/index.blade.php'), 'utf8');
const posSource = fs.readFileSync(path.join(__dirname, '../../resources/js/jimny-pos-components.js'), 'utf8');
const script = posSource.replace('export function registerPosComponents', 'function registerPosComponents');

const probe = `<b data-a="x">R&D's Latte</b>`;
const encoded = '&lt;b data-a=&quot;x&quot;&gt;R&amp;D&#39;s Latte&lt;/b&gt;';

function fixture({ success = false, answer = { isConfirmed: true, value: 20000 } } = {}) {
    const calls = [];
    const context = vm.createContext({
        crypto,
        Swal: { fire: async (...args) => { calls.push(args); return answer; } },
        fetch: async () => ({ json: async () => ({ success, message: probe }) }),
        document: { querySelector: () => ({ content: 'dummy-csrf' }) },
        console,
    });
    const app = vm.runInContext(script + '\ncreatePos()', context);
    app.routes = { attendanceStatus: '/mock/attendance.status', clockIn: '/mock/attendance.clock-in', clockOut: '/mock/attendance.clock-out', leave: '/mock/izin.store', checkout: '/mock/kasir.checkout' };
    app.cart = [{ id: 1, nama: probe, harga: 10000, qty: 1, stok: 2 }];
    app.namaPelanggan = probe;
    app.posRole = 'admin'; // isolate legacy XSS tests from the new attendance prerequisite
    return { app, calls };
}

function assertTextMessage(calls, icon) {
    const args = calls.at(-1);
    assert.equal(args.length, 1, 'Dynamic message must use named options');
    assert.equal(args[0].text, probe);
    assert.equal(args[0].icon, icon);
    assert.equal(Object.hasOwn(args[0], 'html'), false);
}

test('remove item encodes menu name in confirmation and keeps success message as text', async () => {
    const { app, calls } = fixture();
    await app.konfirmasiHapusItem(app.cart[0]);
    assert.ok(calls[0][0].html.includes(encoded));
    assert.ok(!calls[0][0].html.includes(probe));
    assert.equal(app.cart.length, 0);
    assert.ok(calls[1][0].text.includes(probe));
});

test('cancel remove item leaves cart unchanged', async () => {
    const { app, calls } = fixture({ answer: { isConfirmed: false } });
    await app.konfirmasiHapusItem(app.cart[0]);
    assert.ok(calls[0][0].html.includes(encoded));
    assert.equal(app.cart.length, 1);
});

for (const method of ['clockIn', 'clockOut', 'ajukanIzin']) {
    for (const success of [true, false]) {
        test(`${method} ${success ? 'success' : 'failure'} message uses text`, async () => {
            const { app, calls } = fixture({ success, answer: { isConfirmed: true, value: 'Dummy reason' } });
            await app[method]();
            assertTextMessage(calls, success ? 'success' : 'error');
        });
    }
}

for (const method of ['cash', 'qris']) {
    test(`${method} customer name is encoded and checkout error uses text`, async () => {
        const { app, calls } = fixture();
        await app.prosesCheckout(method);
        assert.ok(calls[0][0].html.includes(encoded));
        assert.ok(!calls[0][0].html.includes(probe));
        assertTextMessage(calls, 'error');
        assert.equal(app.cart.length, 1);
    });
}

// Native actions share this CI entry point so existing CI runs the new tests.
const actionsSource = fs.readFileSync(path.join(__dirname, '../../public/js/jimny-csp-actions.js'), 'utf8');
function actionFixture({ answer = true, swal = async () => ({ isConfirmed: true }), auto = false, ready = 'loading' } = {}) {
    const handlers = {}, windowHandlers = {}, calls = [];
    class Form {
        constructor(dataset) { this.dataset = dataset; this.submitted = 0; }
        hasAttribute(name) {
            const key = { 'data-jimny-confirm': 'jimnyConfirm', 'data-jimny-transaction-action': 'jimnyTransactionAction' }[name];
            return Object.hasOwn(this.dataset, key);
        }
        submit() { this.submitted++; }
    }
    const window = {
        confirm: message => { calls.push(message); return answer; },
        print: () => calls.push('print'),
        setTimeout: (fn, delay) => { assert.equal(delay, 500); fn(); },
        addEventListener: (name, fn) => { windowHandlers[name] = fn; },
    };
    if (swal) window.Swal = { fire: opts => { calls.push(opts); return swal(opts); } };
    const document = {
        body: { hasAttribute: name => auto && name === 'data-jimny-auto-print' },
        readyState: ready,
        addEventListener: (name, fn) => { handlers[name] = fn; },
    };
    vm.runInNewContext(actionsSource, { document, window, HTMLFormElement: Form });
    const event = target => ({ target, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } });
    return { handlers, windowHandlers, calls, Form, event };
}

test('Blade native action migration has no inline click/submit handlers and keeps both external script entry points', () => {
    const root = path.join(__dirname, '../../resources/views');
    function walk(dir) {
        for (const item of fs.readdirSync(dir, { withFileTypes: true })) {
            const full = path.join(dir, item.name);
            if (item.isDirectory()) walk(full);
            else if (item.name.endsWith('.blade.php')) {
                const source = fs.readFileSync(full, 'utf8');
                assert.doesNotMatch(source, /\s(?:onclick|onsubmit)\s*=/i, full);
            }
        }
    }
    walk(root);
    for (const file of ['layouts/app.blade.php', 'payment/struk.blade.php']) {
        assert.match(fs.readFileSync(path.join(root, file), 'utf8'), /<script src="\{\{ asset\('js\/jimny-csp-actions\.js'\) \}\}\?v=1" defer><\/script>/);
    }
    const nav = fs.readFileSync(path.join(root, 'layouts/navigation.blade.php'), 'utf8');
    assert.equal((nav.match(/<form method="POST" action="\{\{ route\('logout'\) \}\}">\s*@csrf\s*<button type="submit"/g) || []).length, 2);
});

test('native admin confirmation preserves cancel and accept behavior', async () => {
    for (const answer of [true, false]) {
        const f = actionFixture({ answer });
        const form = new f.Form({ jimnyConfirm: 'Yakin hapus akun ini?' });
        const e = f.event(form);
        await f.handlers.submit(e);
        assert.equal(e.defaultPrevented, !answer);
        assert.deepEqual(f.calls, ['Yakin hapus akun ini?']);
        assert.equal(form.submitted, 0);
    }
});

test('unmarked forms and already cancelled submits are left untouched', async () => {
    const f = actionFixture();
    const e = f.event(new f.Form({}));
    await f.handlers.submit(e);
    assert.equal(e.defaultPrevented, false);
    const cancelled = f.event(new f.Form({ jimnyConfirm: 'message' }));
    cancelled.preventDefault();
    await f.handlers.submit(cancelled);
    assert.deepEqual(f.calls, []);
});

test('transaction cancel, expire and delete require positive SweetAlert confirmation', async () => {
    for (const [action, title] of [['cancel', 'Batalkan Transaksi?'], ['expire', 'Tandai Expired?'], ['delete', 'Hapus Transaksi?']]) {
        for (const confirmed of [true, false]) {
            const f = actionFixture({ swal: async () => ({ isConfirmed: confirmed }) });
            const form = new f.Form({ jimnyTransactionAction: action });
            const e = f.event(form);
            const result = f.handlers.submit(e);
            assert.equal(e.defaultPrevented, true);
            await result;
            assert.equal(form.submitted, confirmed ? 1 : 0);
            assert.equal(f.calls[0].title, title);
            assert.equal(f.calls[0].showCancelButton, true);
        }
    }
});

test('invalid transaction action, missing Swal and rejected dialog fail closed', async () => {
    for (const [action, swal] of [['__proto__', async () => ({ isConfirmed: true })], ['delete', null], ['delete', async () => { throw Error('dialog failed'); }]]) {
        const f = actionFixture({ swal });
        const form = new f.Form({ jimnyTransactionAction: action });
        const e = f.event(form);
        await f.handlers.submit(e);
        assert.equal(e.defaultPrevented, true);
        assert.equal(form.submitted, 0);
    }
});

test('one transaction form cannot open overlapping confirmation dialogs', async () => {
    let resolve;
    const f = actionFixture({ swal: () => new Promise(r => { resolve = r; }) });
    const form = new f.Form({ jimnyTransactionAction: 'delete' });
    const first = f.handlers.submit(f.event(form));
    const second = f.event(form);
    await f.handlers.submit(second);
    assert.equal(second.defaultPrevented, true);
    assert.equal(f.calls.length, 1);
    resolve({ isConfirmed: true });
    await first;
    assert.equal(form.submitted, 1);
});

test('manual print only invokes window.print for marked enabled button', () => {
    const f = actionFixture();
    for (const button of [null, { disabled: true }, { disabled: false }]) {
        const e = f.event({ closest: () => button });
        f.handlers.click(e);
        assert.equal(e.defaultPrevented, !!button && !button.disabled);
    }
    assert.deepEqual(f.calls, ['print']);
});

test('receipt auto-print waits for page load or runs after completed load', () => {
    const f = actionFixture({ auto: true });
    assert.deepEqual(f.calls, []);
    f.windowHandlers.load();
    assert.deepEqual(f.calls, ['print']);
    assert.deepEqual(actionFixture({ auto: true, ready: 'complete' }).calls, ['print']);
    assert.deepEqual(actionFixture().calls, []);
});


// CSP preparation: test the real named providers independently of the runtime.
async function uiProviders() {
    const { registerUiComponents } = await import('../../resources/js/jimny-ui-components.js');
    const providers = new Map();
    registerUiComponents({ data: (name, factory) => providers.set(name, factory) });
    return providers;
}

test('named UI providers register before Alpine starts and are used by Blade', async () => {
    const providers = await uiProviders();
    const entry = fs.readFileSync(path.join(__dirname, '../../resources/js/app.js'), 'utf8');
    assert.ok(entry.indexOf('registerUiComponents(Alpine);') >= 0);
    assert.ok(entry.indexOf('registerUiComponents(Alpine);') < entry.indexOf('Alpine.start();'));
    for (const [view, name] of Object.entries({
        'layouts/app': 'jimnySidebar',
        'layouts/navigation': 'jimnyDisclosure',
        'components/dropdown': 'jimnyDisclosure',
        'admin/akun/index': 'jimnyAccountEditor',
        'laporan/report': 'jimnyReportMetric',
        'profile/partials/update-password-form': 'jimnySavedNotice',
        'profile/partials/update-profile-information-form': 'jimnySavedNotice',
    })) {
        const source = fs.readFileSync(path.join(__dirname, '../../resources/views', view + '.blade.php'), 'utf8');
        assert.ok(providers.has(name));
        assert.ok(source.includes(`x-data="${name}"`));
    }
});

test('sidebar toggles, closes and dispatches attendance after closing', async () => {
    const sidebar = (await uiProviders()).get('jimnySidebar')();
    assert.equal(sidebar.mobileOpen, false);
    sidebar.toggleSidebar();
    assert.equal(sidebar.mobileOpen, true);
    const events = [];
    sidebar.$dispatch = name => events.push([name, sidebar.mobileOpen]);
    sidebar.openAttendance();
    assert.deepEqual(events, [['open-presensi', false]]);
    sidebar.toggleSidebar();
    sidebar.closeSidebar();
    assert.equal(sidebar.mobileOpen, false);
});

test('navigation disclosures and account editors maintain independent local state', async () => {
    const providers = await uiProviders();
    const first = providers.get('jimnyDisclosure')();
    const second = providers.get('jimnyDisclosure')();
    first.toggleDisclosure();
    assert.equal(first.open, true);
    assert.equal(second.open, false);
    first.closeDisclosure();
    assert.equal(first.open, false);
    const editor = providers.get('jimnyAccountEditor')();
    const other = providers.get('jimnyAccountEditor')();
    editor.beginEdit();
    assert.equal(editor.edit, true);
    assert.equal(other.edit, false);
    editor.cancelEdit();
    assert.equal(editor.edit, false);
});

test('report metric switches both display and pressed states', async () => {
    const report = (await uiProviders()).get('jimnyReportMetric')();
    assert.equal(report.isTotal, true);
    assert.equal(report.isCount, false);
    report.showCount();
    assert.equal(report.isTotal, false);
    assert.equal(report.isCount, true);
    report.showTotal();
    assert.equal(report.isTotal, true);
    assert.equal(report.isCount, false);
});

test('saved notice hides after 2 seconds and clears timer on destruction', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const factory = (await uiProviders()).get('jimnySavedNotice');
    const notice = factory();
    notice.init();
    t.mock.timers.tick(1999);
    assert.equal(notice.show, true);
    t.mock.timers.tick(1);
    assert.equal(notice.show, false);
    notice.destroy();
    const removed = factory();
    removed.init();
    removed.destroy();
    t.mock.timers.tick(2000);
    assert.equal(removed.show, true);
    assert.equal(removed.timer, null);
});

test('modal and stock Blade use named providers and escaped server data', async () => {
    const providers = await uiProviders();
    for (const [view, name] of Object.entries({
        'components/modal': 'jimnyModal',
        'profile/partials/delete-user-form': 'jimnyModalTrigger',
        'admin/menu/index': 'jimnyStockModal',
    })) {
        const source = fs.readFileSync(path.join(__dirname, '../../resources/views', view + '.blade.php'), 'utf8');
        assert.ok(providers.has(name));
        assert.ok(source.includes(`x-data="${name}"`));
        assert.ok(!source.includes('x-data="{'));
    }
    const stock = fs.readFileSync(path.join(__dirname, '../../resources/views/admin/menu/index.blade.php'), 'utf8');
    assert.ok(stock.includes('data-stock-name="{{ $menu->nama_menu }}"'));
    assert.ok(stock.includes('x-text="stokMenuName"'));
    assert.ok(stock.includes('route(\'admin.menu.tambah-stok\', $menu->id)'));
    assert.ok(stock.includes('route(\'admin.menu.kurangi-stok\', $menu->id)'));
    assert.ok(stock.includes('@csrf'));
    assert.ok(stock.includes('@submit="guardStockSubmit"'));
});

test('modal trigger dispatches the literal named event', async () => {
    const trigger = (await uiProviders()).get('jimnyModalTrigger')();
    const events = [];
    trigger.$dispatch = (...args) => events.push(args);
    trigger.openModal({ currentTarget: { dataset: { modalName: 'confirm-user-deletion' } } });
    assert.deepEqual(events, [['open-modal', 'confirm-user-deletion']]);
});

test('named modal handles initial visibility, matching events, focus and cleanup', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const classes = new Set();
    const doc = { body: { classList: {
        contains: name => classes.has(name), add: name => classes.add(name), remove: name => classes.delete(name),
    } }, activeElement: null };
    const oldDocument = global.document;
    const oldStyle = global.getComputedStyle;
    global.document = doc;
    global.getComputedStyle = () => ({ visibility: 'visible' });
    t.after(() => { global.document = oldDocument; global.getComputedStyle = oldStyle; });
    const element = (disabled = false, visible = true) => ({
        matches: () => disabled, tabIndex: 0, getClientRects: () => visible ? [{}] : [],
        focus() { doc.activeElement = this; },
    });
    const first = element(), last = element();
    const factory = (await uiProviders()).get('jimnyModal');
    function create(name, show) {
        const modal = factory();
        modal.$root = { dataset: { modalName: name, modalShow: String(show), modalFocusable: 'true' }, querySelectorAll: () => [first, element(true), element(false, false), last] };
        // Mimic Alpine's watch boundary; the provider handles visibility itself.
        modal.$watch = (key, cb) => {
            let value = modal[key];
            Object.defineProperty(modal, key, { get: () => value, set: next => { if (next !== value) { value = next; cb(next); } } });
        };
        modal.init();
        return modal;
    }
    const modal = create('account', true);
    const other = create('other', false);
    assert.equal(classes.has('overflow-y-hidden'), true);
    t.mock.timers.tick(100);
    assert.equal(doc.activeElement, first);
    let prevented = 0;
    const tab = shiftKey => ({ shiftKey, preventDefault: () => prevented++ });
    other.trapTab(tab(false));
    assert.equal(prevented, 0);
    modal.trapTab(tab(true));
    assert.equal(doc.activeElement, last);
    modal.trapTab(tab(false));
    assert.equal(doc.activeElement, first);
    modal.closeNamedModal({ detail: 'other' });
    assert.equal(modal.show, true);
    other.openNamedModal({ detail: 'other' });
    modal.closeNamedModal({ detail: 'account' });
    assert.equal(modal.show, false);
    assert.equal(classes.has('overflow-y-hidden'), true);
    other.destroy();
    assert.equal(classes.has('overflow-y-hidden'), false);
    doc.activeElement = null;
    t.mock.timers.tick(100);
    assert.equal(doc.activeElement, null);
    modal.openNamedModal({ detail: 'account' });
    modal.closeModal();
    assert.equal(classes.has('overflow-y-hidden'), false);
});

test('stock modal preserves text, selects correct server route and guards closed forms', async (t) => {
    const oldDocument = global.document, oldWindow = global.window;
    global.document = { baseURI: 'http://127.0.0.1:8000/admin/menu' };
    global.window = { location: { origin: 'http://127.0.0.1:8000' } };
    t.after(() => { global.document = oldDocument; global.window = oldWindow; });
    const stock = (await uiProviders()).get('jimnyStockModal')();
    let prevented = 0;
    const submit = () => stock.guardStockSubmit({ preventDefault: () => prevented++ });
    const open = (stockMode, stockAction) => stock.openStockModal({ currentTarget: { dataset: { stockMode, stockAction, stockName: probe } } });
    submit();
    assert.equal(prevented, 1);
    open('tambah', '/admin/menu/42/tambah-stok');
    assert.equal(stock.stokModal, true);
    assert.equal(stock.isStockAdd, true);
    assert.equal(stock.stokMenuName, probe);
    assert.equal(stock.stockAction, 'http://127.0.0.1:8000/admin/menu/42/tambah-stok');
    submit();
    assert.equal(prevented, 1);
    open('kurangi', '/admin/menu/17/kurangi-stok');
    assert.equal(stock.isStockSubtract, true);
    assert.equal(stock.stockAction, 'http://127.0.0.1:8000/admin/menu/17/kurangi-stok');
    stock.closeStockModal();
    assert.equal(stock.stockAction, '');
    assert.equal(stock.stockSubmitDisabled, true);
});

test('stock modal rejects invalid modes, cross-origin and mismatched routes', async (t) => {
    const oldDocument = global.document, oldWindow = global.window;
    global.document = { baseURI: 'http://localhost/admin/menu' };
    global.window = { location: { origin: 'http://localhost' } };
    t.after(() => { global.document = oldDocument; global.window = oldWindow; });
    const stock = (await uiProviders()).get('jimnyStockModal')();
    const open = (stockMode, stockAction) => stock.openStockModal({ currentTarget: { dataset: { stockMode, stockAction } } });
    for (const [mode, action] of [
        ['delete', '/admin/menu/1/tambah-stok'],
        ['tambah', 'https://example.invalid/admin/menu/1/tambah-stok'],
        ['tambah', '/admin/menu/1/kurangi-stok'],
        ['tambah', '/admin/menu/1/tambah-stok?redirect=1'],
        ['tambah', 'javascript:alert(1)'],
    ]) {
        open('tambah', '/admin/menu/1/tambah-stok');
        assert.equal(stock.stokModal, true);
        open(mode, action);
        assert.equal(stock.stokModal, false);
        assert.equal(stock.stockSubmitDisabled, true);
        assert.equal(stock.stockAction, '');
    }
});

// POS named bindings: verify behavior separately from the Alpine expression evaluator.
function posProviders() {
    const providers = new Map();
    vm.runInNewContext(script + '\nregisterPosComponents(Alpine)', {
        Alpine: { data: (name, factory) => providers.set(name, factory) },
    });
    return providers;
}

function scopedProvider(provider, parent) {
    // Model Alpine's merged scope: inherited state writes must target the owning object.
    return new Proxy(provider, {
        get(target, key, receiver) {
            return Reflect.get(Reflect.has(target, key) ? target : parent, key, receiver);
        },
        set(target, key, value) {
            return Reflect.set(Reflect.has(target, key) ? target : parent, key, value);
        },
    });
}

test('POS registers named providers and keeps server values out of Alpine expressions', () => {
    const providers = posProviders();
    const entry = fs.readFileSync(path.join(__dirname, '../../resources/js/app.js'), 'utf8');
    assert.ok(entry.indexOf('registerPosComponents(Alpine);') >= 0);
    assert.ok(entry.indexOf('registerPosComponents(Alpine);') < entry.indexOf('Alpine.start();'));
    for (const name of ['jimnyPos', 'jimnyPosCategory', 'jimnyPosProduct', 'jimnyPosCartRow']) {
        assert.ok(providers.has(name));
        assert.ok(blade.includes(`x-data="${name}"`));
    }
    assert.ok(blade.includes('data-product-name="{{ $menu->nama_menu }}"'));
    assert.ok(blade.includes('data-menu-index="{{ json_encode('));
    assert.ok(!blade.includes('<script'));
    assert.ok(!blade.includes('Js::from'));
    for (const match of blade.matchAll(/\s(?:x-(?:data|text|show|if|model)|@[a-z][\w.-]*|:(?:class|style|disabled|title|aria-label|aria-pressed|key))="([^"]+)"/g)) {
        assert.match(match[1], /^[A-Za-z_$][\w$]*(?:\.[A-Za-z_$][\w$]*)*$/);
    }
    assert.ok(blade.includes('x-for="item in cart"'));
});

test('POS search, category and paging retain the shared catalog state', () => {
    const providers = posProviders();
    const app = providers.get('jimnyPos')();
    app.menuIndex = [{ id: 1, name: 'latte', category: '1' }, { id: 2, name: 'tea', category: '2' }];
    app.pageSize = 1;
    assert.equal(app.pageSummary, '1–1 dari 2 menu');
    app.nextPage();
    assert.equal(app.page, 2);
    app.nextPage();
    assert.equal(app.page, 2);
    app.previousPage();
    assert.equal(app.page, 1);
    const category = scopedProvider(providers.get('jimnyPosCategory')(), app);
    category.categoryId = '2';
    category.selectCategory();
    assert.equal(app.selectedCategory, '2');
    assert.equal(category.categorySelected, true);
    assert.equal(app.visibleMenuIds[0], 2);
    app.search = 'LATTE';
    assert.equal(app.noVisibleMenus, true);
    app.resetSearch();
    assert.equal(app.filteredMenus.length, 2);
});

test('POS product dataset is literal text and sold out products cannot add to cart', () => {
    const providers = posProviders();
    const calls = [];
    const app = providers.get('jimnyPos')();
    app.menuIndex = [{ id: 1, name: 'latte', category: '1' }];
    app.tambahCart = (...args) => calls.push(args);
    const child = scopedProvider(providers.get('jimnyPosProduct')(), app);
    const button = { disabled: false, dataset: { productId: '1', productName: probe, productPrice: '10000', productStock: '2' } };
    child.$el = button;
    child.init();
    assert.equal(child.productVisible, true);
    child.addProduct({ currentTarget: button });
    assert.deepEqual(calls[0], [1, probe, 10000, 2, button]);
    button.disabled = true;
    child.addProduct({ currentTarget: button });
    button.disabled = false;
    child.productStock = 0;
    child.addProduct({ currentTarget: button });
    assert.equal(calls.length, 1);
});

test('POS cart row keeps quantity guards and totals reactive to shared cart item', () => {
    const providers = posProviders();
    const app = providers.get('jimnyPos')();
    const item = { id: 1, nama: probe, harga: 10000, qty: 1, stok: 2 };
    app.cart = [item];
    app.item = item; // x-for supplies this scope in the real browser.
    app.tambahQty = id => { assert.equal(id, 1); item.qty++; };
    app.kurangiQty = id => { assert.equal(id, 1); item.qty--; };
    const row = scopedProvider(providers.get('jimnyPosCartRow')(), app);
    assert.equal(row.increaseDisabled, false);
    row.increaseCartItem();
    assert.equal(row.increaseDisabled, true);
    row.increaseCartItem();
    assert.equal(app.cartCount, 2);
    assert.equal(row.itemTotalLabel, 'Rp 20.000');
    assert.equal(app.totalLabel, 'Rp 20.600');
    row.decreaseCartItem();
    assert.equal(app.totalLabel, 'Rp 10.300');
    assert.ok(row.increaseLabel.includes(probe));
});

test('POS attendance wrappers close the dialog only for permitted actions', async () => {
    const app = posProviders().get('jimnyPos')();
    const calls = [];
    const dialog = { close: () => calls.push('close') };
    app.$refs = { presensiDialog: dialog };
    app.clockIn = () => calls.push('in');
    app.clockOut = () => calls.push('out');
    app.ajukanIzin = () => calls.push('leave');
    app.clockInFromDialog();
    assert.equal(calls.length, 0);
    app.shift = { jam_masuk: '08:00:00', jam_keluar: '16:00:00' };
    app.clockInFromDialog();
    assert.equal(app.shiftStartLabel, '08:00');
    app.clockInTime = '08:00';
    app.attendance = { status: 'hadir' };
    app.leaveFromDialog();
    app.clockOutFromDialog();
    app.attendance = { status: 'izin' };
    app.clockOutFromDialog();
    app.closePresensiBackdrop({ target: {} });
    app.closePresensiBackdrop({ target: dialog });
    assert.deepEqual(calls, ['close', 'in', 'close', 'out', 'close']);
});

for (const flow of ['cash-receipt', 'cash-new-order', 'qris']) {
    test(`POS ${flow} success preserves payload, CSRF, and navigation`, async () => {
        const requests = [], calls = [];
        const window = { location: { href: '' } };
        const answers = [{ isConfirmed: true, value: 20000 }, flow === 'cash-new-order' ? { isDenied: true } : { isConfirmed: true }];
        const context = vm.createContext({
        crypto,
            Swal: { fire: async options => { calls.push(options); return answers.shift(); } },
            fetch: async (url, options) => { requests.push([url, options]); return { json: async () => ({ success: true, payment_id: 7 }) }; },
            document: { querySelector: () => ({ content: 'dummy-csrf' }) }, window, console,
        });
        const app = vm.runInContext(script + '\ncreatePos()', context);
        app.routes = { checkout: '/mock/kasir.checkout' };
        app.posRole = 'admin'; // exercise the explicit admin exemption and existing payment flow
        app.cart = [{ id: 1, nama: probe, harga: 10000, qty: 1, stok: 2 }];
        app.namaPelanggan = probe;
        app.search = 'latte'; app.selectedCategory = '1'; app.page = 2;
        let focused = false;
        app.focusCustomerName = () => { focused = true; };
        await (flow === 'qris' ? app.checkoutQris() : app.checkoutCash());
        assert.equal(requests.length, 1);
        assert.equal(requests[0][0], '/mock/kasir.checkout');
        assert.equal(requests[0][1].headers['X-CSRF-TOKEN'], 'dummy-csrf');
        const body = JSON.parse(requests[0][1].body);
        assert.equal(body.nama_pelanggan, probe);
        assert.deepEqual(body.cart, [{ menu_id: 1, qty: 1 }]);
        assert.equal(body.metode, flow === 'qris' ? 'qris' : 'cash');
        if (flow !== 'qris') {
            assert.equal(body.uang_diterima, 20000);
            assert.equal(calls[1].confirmButtonText, 'Cetak Struk');
            assert.equal(calls[1].denyButtonText, 'Pesanan Baru');
            assert.ok(calls[1].html.includes(encoded));
        }
        assert.equal(app.cart.length, 0);
        assert.equal(app.namaPelanggan, '');
        assert.equal(app.checkoutBusy, false);
        assert.equal(window.location.href, flow === 'cash-receipt' ? '/payment/struk/7' : flow === 'qris' ? '/payment/7' : '');
        if (flow === 'cash-new-order') {
            assert.equal(focused, true);
            assert.equal(app.search, '');
            assert.equal(app.selectedCategory, '');
            assert.equal(app.page, 1);
        }
    });
}

// The dependency is pinned; the runtime itself is exercised in browser acceptance.
test('entry point uses the pinned official Alpine CSP runtime', () => {
    const entry = fs.readFileSync(path.join(__dirname, '../../resources/js/app.js'), 'utf8');
    const pkg = JSON.parse(fs.readFileSync(path.join(__dirname, '../../package.json'), 'utf8'));
    assert.match(entry, /import Alpine from '@alpinejs\/csp';/);
    assert.doesNotMatch(entry, /from ['"]alpinejs['"]/);
    assert.equal(pkg.devDependencies['@alpinejs/csp'], '3.15.12');
    assert.equal(pkg.devDependencies.alpinejs, undefined);
});


test('SweetAlert2 is pinned, bundled locally and exposed before Alpine starts; CDN removed from layouts and policy', () => {
    const root = path.join(__dirname, '../..');
    const read = file => fs.readFileSync(path.join(root, file), 'utf8');
    const pkg = JSON.parse(read('package.json'));
    assert.equal(pkg.devDependencies.sweetalert2, '11.26.26');
    const entry = read('resources/js/app.js');
    assert.match(entry, /import Swal from 'sweetalert2';/);
    assert.match(entry, /window\.Swal = Swal;/);
    assert.ok(entry.indexOf('window.Swal = Swal;') < entry.indexOf('Alpine.start();'));
    for (const layout of ['app', 'guest']) {
        const source = read(`resources/views/layouts/${layout}.blade.php`);
        assert.doesNotMatch(source, /cdn\.jsdelivr\.net|sweetalert2@11/);
        assert.match(source, /@vite\(\[/);
    }
    const header = read('app/Http/Middleware/SecurityHeaders.php');
    assert.doesNotMatch(header, /cdn\.jsdelivr\.net/);
    assert.match(header, /script-src 'self' https:\/\/app\.midtrans\.com https:\/\/app\.sandbox\.midtrans\.com/);
    assert.match(read('resources/views/payment/midtrans.blade.php'), /config\('midtrans\.snap_js_url'\)/);
});

// Attendance UI is a usability guard; the server remains the authorization boundary.
function attendanceFixture({ role = 'kasir', status = 'hadir', clockIn = '08:00:00',
    clockOut = null, payment = { success: true, payment_id: 7 } } = {}) {
    const requests = [], calls = [], window = { location: { href: '' } };
    const state = { ok: true, data: {
        shift: { jam_masuk: '08:00:00' }, attendance: status ? { status } : null,
        clock_in: clockIn, clock_out: clockOut,
    }};
    const context = vm.createContext({
        crypto,
        Swal: { fire: async (...args) => { calls.push(args); return { isConfirmed: true, value: 20000 }; } },
        fetch: async (url, options) => {
            requests.push([url, options]);
            if (url === '/status') {
                if (state.error) throw new Error('offline');
                return { ok: state.ok, json: async () => state.data };
            }
            return { ok: true, json: async () => payment };
        },
        document: { querySelector: () => ({ content: 'dummy-csrf' }) },
        window, console,
    });
    const app = vm.runInContext(script + '\ncreatePos()', context);
    app.posRole = role;
    app.routes = { attendanceStatus: '/status', checkout: '/checkout', clockOut: '/clock-out' };
    app.cart = [{ id: 1, nama: probe, harga: 10000, qty: 1, stok: 2 }];
    app.namaPelanggan = probe;
    return { app, requests, calls, state, context, window };
}

test('attendance guard: initial state and unknown role fail closed', async () => {
    const { app, requests, calls } = attendanceFixture();
    assert.equal(app.checkoutDisabled, true);
    await app.checkoutCash();
    await app.prosesCheckout('qris');
    assert.equal(requests.length, 0);
    assert.equal(calls.length, 0);
    app.posRole = '';
    await app.loadAttendanceStatus();
    assert.equal(app.checkoutDisabled, true);
});

for (const [label, status, clockIn, clockOut] of [
    ['not clocked in', null, null, null],
    ['clocked out', 'hadir', '08:00:00', '10:00:00'],
    ['leave', 'izin', null, null],
    ['absent', 'tidak_hadir', null, null],
    ['missing clock in', 'hadir', null, null],
]) {
    test(`attendance guard: ${label} blocks both payment methods`, async () => {
        const { app, requests, calls } = attendanceFixture({ status, clockIn, clockOut });
        await app.loadAttendanceStatus();
        assert.equal(app.checkoutDisabled, true);
        await app.checkoutCash();
        await app.checkoutQris();
        assert.equal(requests.filter(([url]) => url === '/checkout').length, 0);
        assert.equal(calls.length, 0);
        assert.equal(app.cart.length, 1);
    });
}

for (const [status, method] of [['hadir', 'cash'], ['terlambat', 'qris']]) {
    test(`attendance guard: ${status} cashier can pay ${method} after recheck`, async () => {
        const { app, requests, window } = attendanceFixture({ status });
        await app.loadAttendanceStatus();
        assert.equal(app.checkoutDisabled, false);
        await app.checkout(method);
        assert.deepEqual(requests.map(([url]) => url), ['/status', '/status', '/checkout']);
        assert.equal(requests[2][1].headers['X-CSRF-TOKEN'], 'dummy-csrf');
        assert.equal(JSON.parse(requests[2][1].body).metode, method);
        assert.equal(app.cart.length, 0);
        assert.equal(window.location.href, method === 'cash' ? '/payment/struk/7' : '/payment/7');
    });
}

test('attendance guard: admin exemption works even when attendance API fails', async () => {
    const { app, requests, state } = attendanceFixture({ role: 'admin' });
    state.error = true;
    await app.loadAttendanceStatus();
    assert.equal(app.checkoutDisabled, false);
    await app.checkoutQris();
    assert.deepEqual(requests.map(([url]) => url), ['/status', '/checkout']);
});

test('attendance guard: HTTP, malformed and network errors clear stale authorization', async () => {
    const { app, state } = attendanceFixture();
    await app.loadAttendanceStatus();
    assert.equal(app.checkoutDisabled, false);
    state.ok = false;
    assert.equal(await app.loadAttendanceStatus(), false);
    assert.equal(app.checkoutDisabled, true);
    state.ok = true;
    state.data.clock_out = undefined;
    assert.equal(await app.loadAttendanceStatus(), false);
    assert.equal(app.checkoutDisabled, true);
    state.error = true;
    assert.equal(await app.loadAttendanceStatus(), false);
    assert.equal(app.clockInTime, null);
});

test('attendance guard: latest response wins while status is loading', async () => {
    const { app, context, state } = attendanceFixture();
    const pending = [];
    context.fetch = () => new Promise(resolve => pending.push(resolve));
    const first = app.loadAttendanceStatus();
    const second = app.loadAttendanceStatus();
    assert.equal(app.checkoutDisabled, true);
    pending[1]({ ok: true, json: async () => ({ ...state.data, clock_out: '10:00:00' }) });
    await second;
    pending[0]({ ok: true, json: async () => state.data });
    await first;
    assert.equal(app.checkoutDisabled, true);
    assert.equal(app.clockOutTime, '10:00:00');
});

test('attendance guard: checkout rechecks clock-out after confirmation', async () => {
    const { app, requests, state, calls } = attendanceFixture();
    await app.loadAttendanceStatus();
    state.data.clock_out = '10:00:00';
    await app.checkoutQris();
    assert.equal(requests.filter(([url]) => url === '/checkout').length, 0);
    assert.equal(calls.at(-1)[0].icon, 'warning');
    assert.equal(app.checkoutDisabled, true);
    assert.equal(app.cart.length, 1);
});

test('attendance guard: server denial locks checkout and preserves cart', async () => {
    const { app, calls } = attendanceFixture({ payment: {
        success: false, code: 'ATTENDANCE_REQUIRED', message: probe,
    }});
    await app.loadAttendanceStatus();
    await app.checkoutQris();
    assert.equal(app.checkoutDisabled, true);
    assert.equal(app.cart.length, 1);
    assertTextMessage(calls, 'error');
});

test('attendance guard: clock-out mutation locks payment until refreshed', async () => {
    const { app, context, state } = attendanceFixture();
    await app.loadAttendanceStatus();
    let finish;
    context.fetch = (url) => {
        if (url === '/clock-out') return new Promise(resolve => { finish = resolve; });
        return Promise.resolve({ ok: true, json: async () => state.data });
    };
    const pending = app.clockOut();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(app.checkoutDisabled, true);
    state.data.clock_out = '10:00:00';
    finish({ ok: true, json: async () => ({ success: true, message: 'Done' }) });
    await pending;
    assert.equal(app.attendanceMutationBusy, false);
    assert.equal(app.checkoutDisabled, true);
});

test('attendance guard: Blade has literal role data, notice and initially disabled payment buttons', () => {
    assert.ok(blade.includes('data-pos-role="{{ auth()->user()->role }}"'));
    assert.ok(blade.includes('x-show="attendanceCheckoutBlocked"'));
    assert.ok(blade.includes('x-text="attendanceCheckoutMessage"'));
    for (const method of ['Cash', 'Qris']) {
        assert.ok(blade.includes(`@click="checkout${method}" :disabled="checkoutDisabled" disabled`));
    }
});

// A lost response retains the same key and exact request body.
test('checkout idempotency retains key on lost response, rejects changed payload and resets on success', async () => {
    const {app, context, requests} = attendanceFixture({role:'admin'});
    let attempts = 0;
    context.fetch = async (url, options) => {
        requests.push([url, options]);
        if (++attempts === 1) throw new Error('connection lost');
        return {ok:true, status:200, json:async()=>({success:true,payment_id:7})};
    };
    const payload = {nama_pelanggan:'test',cart:[{menu_id:1,qty:1}],metode:'cash',uang_diterima:20000};
    await assert.rejects(app.submitCheckout(payload));
    const first = requests[0][1].headers['Idempotency-Key'];
    assert.match(first,/^[a-f0-9-]{36}$/);
    const rejected = await app.submitCheckout({...payload,uang_diterima:30000});
    assert.equal(rejected.success,false);
    assert.equal(requests.length,1);
    await app.submitCheckout(payload);
    assert.equal(requests[1][1].headers['Idempotency-Key'],first);
    assert.equal(requests[0][1].body,requests[1][1].body);
    await app.submitCheckout(payload);
    assert.notEqual(requests[2][1].headers['Idempotency-Key'],first);
});
test('checkout idempotency clears key on first explicit rejection but not on an uncertain retry', async () => {
    const {app, context} = attendanceFixture({role:'admin'});
    const payload = {nama_pelanggan:'test',cart:[{menu_id:1,qty:1}],metode:'qris'};
    context.fetch = async()=>({ok:false,status:422,json:async()=>({success:false})});
    await app.submitCheckout(payload);
    assert.equal(app.pendingCheckout,null);
    context.fetch = async()=>{throw new Error('lost');};
    await assert.rejects(app.submitCheckout(payload));
    const key=app.pendingCheckout.key;
    context.fetch = async()=>({ok:false,status:403,json:async()=>({success:false})});
    await app.submitCheckout(payload);
    assert.equal(app.pendingCheckout.key,key);
});
