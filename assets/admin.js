/* Link Front Page — admin script */
(() => {
    'use strict';

    /* ------------------------------------------------------------ Theme
       Sleeky's backend sets <meta name="sleeky_theme" content="dark|light">.
       Without it this is the stock YOURLS admin. */
    const sleekyMeta = document.querySelector('meta[name="sleeky_theme"]');
    const root = document.documentElement;
    if (sleekyMeta) {
        root.classList.add('lfp-sleeky', sleekyMeta.content === 'dark' ? 'lfp-theme-dark' : 'lfp-theme-light');
    } else {
        root.classList.add('lfp-yourls', 'lfp-theme-light');
    }

    const boot      = JSON.parse(document.getElementById('lfp-bootstrap').textContent);
    const allLinks  = Array.isArray(boot.allLinks) ? boot.allLinks : [];
    const linkMap   = Object.create(null);
    for (const l of allLinks) linkMap[l.keyword] = l;
    const platforms = boot.platforms || {};
    const pages     = Array.isArray(boot.pages) ? boot.pages : [];

    let items    = Array.isArray(boot.items) ? structuredClone(boot.items) : [];
    let socials  = Array.isArray(boot.socials) ? structuredClone(boot.socials) : [];
    let imgItems = Array.isArray(boot.imageGrid) ? structuredClone(boot.imageGrid) : [];
    const moves  = []; // [{page, item}] items sent to another page on save

    const form = document.getElementById('lfp-form');
    const tree = document.getElementById('lfp-tree');

    /* ------------------------------------------------------------ Helpers */

    const uid = (prefix) => prefix + '_' + Math.random().toString(36).slice(2, 10) + Date.now().toString(36).slice(-4);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const cssUrl = (u) => 'url(' + JSON.stringify(String(u)) + ')';
    const isDataUrl = (v) => typeof v === 'string' && v.startsWith('data:');
    const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;

    const hostOf = (url) => {
        const m = String(url || '').match(/^(?:[a-z][a-z0-9+.-]*:\/\/)?([^\/?#]+)/i);
        return m ? m[1].replace(/^www\./, '') : '';
    };
    const faviconFor = (url) => {
        const host = hostOf(url);
        return host ? `https://www.google.com/s2/favicons?sz=128&domain=${encodeURIComponent(host)}` : '';
    };
    const readFile = (file) => new Promise((resolve, reject) => {
        const r = new FileReader();
        r.addEventListener('load', () => resolve(String(r.result)));
        r.addEventListener('error', () => reject(r.error));
        r.readAsDataURL(file);
    });

    const ICONS = {
        grip:  '<g fill="currentColor" stroke="none"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></g>',
        up:    '<polyline points="18 15 12 9 6 15"/>',
        down:  '<polyline points="6 9 12 15 18 9"/>',
        eye:   '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        eyeOff:'<path d="M9.9 4.2A9.6 9.6 0 0 1 12 4c6.4 0 10 8 10 8a17 17 0 0 1-2.2 3.2M6.6 6.6A17 17 0 0 0 2 12s3.6 8 10 8a9.7 9.7 0 0 0 5.4-1.6"/><line x1="2" y1="2" x2="22" y2="22"/>',
        copy:  '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        trash: '<polyline points="3 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>',
        plus:  '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        link:  '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
        caret: '<polyline points="6 9 12 15 18 9"/>',
        folder:'<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
    };
    const icon = (name) => `<svg viewBox="0 0 24 24" aria-hidden="true">${ICONS[name]}</svg>`;

    /* ------------------------------------------------------------ Dirty state */

    const saveStatus = document.querySelector('[data-lfp-dirty-status]');
    const saveBar    = document.querySelector('[data-lfp-savebar]');
    let dirty = false;
    let submitting = false;

    const markDirty = () => {
        dirty = true;
        saveBar?.classList.add('is-dirty');
        if (saveStatus) {
            saveStatus.textContent = moves.length
                ? `Unsaved changes · ${plural(moves.length, 'item')} will move to another page`
                : 'Unsaved changes';
        }
    };
    form.addEventListener('input', (e) => { if (e.target.type !== 'search') markDirty(); });
    form.addEventListener('change', (e) => { if (e.target.type !== 'search') markDirty(); });
    window.addEventListener('beforeunload', (e) => {
        if (dirty && !submitting) { e.preventDefault(); e.returnValue = ''; }
    });

    /* ------------------------------------------------------------ Dialogs */

    const openDialog = (dlg) => {
        if (typeof dlg.showModal === 'function') dlg.showModal(); else dlg.setAttribute('open', '');
    };
    document.querySelectorAll('[data-lfp-dialog-close]').forEach((btn) => {
        btn.addEventListener('click', () => btn.closest('dialog')?.close());
    });

    const confirmDialog = document.getElementById('lfp-confirm');
    const confirmOk     = document.getElementById('lfp-confirm-ok');
    const confirmCancel = document.getElementById('lfp-confirm-cancel');

    function lfpConfirm({ title = 'Are you sure?', message = '', confirmLabel = 'Confirm', danger = false } = {}) {
        return new Promise((resolve) => {
            document.getElementById('lfp-confirm-title').textContent = title;
            document.getElementById('lfp-confirm-message').textContent = message;
            confirmOk.textContent = confirmLabel;
            confirmOk.classList.toggle('lfp-btn-danger', danger);
            confirmOk.classList.toggle('lfp-btn-primary', !danger);
            const done = (result) => {
                confirmOk.removeEventListener('click', ok);
                confirmCancel.removeEventListener('click', cancel);
                confirmDialog.removeEventListener('cancel', cancel);
                if (confirmDialog.open) confirmDialog.close();
                resolve(result);
            };
            const ok = (e) => { e.preventDefault(); done(true); };
            const cancel = (e) => { e?.preventDefault(); done(false); };
            confirmOk.addEventListener('click', ok);
            confirmCancel.addEventListener('click', cancel);
            confirmDialog.addEventListener('cancel', cancel);
            openDialog(confirmDialog);
            // Focus Cancel so a stray Enter doesn't destroy anything.
            setTimeout(() => confirmCancel.focus(), 30);
        });
    }

    /* ------------------------------------------------------------ Shortlink picker */

    const picker      = document.getElementById('lfp-picker');
    const pickerInput = document.getElementById('lfp-picker-q');
    const pickerList  = document.getElementById('lfp-picker-list');
    let pickerCallback = null;

    const renderPicker = (query) => {
        const q = query.toLowerCase().trim();
        const matches = (q === '' ? allLinks : allLinks.filter((l) =>
            l.keyword.toLowerCase().includes(q) || (l.title || '').toLowerCase().includes(q) || (l.url || '').toLowerCase().includes(q),
        )).slice(0, 200);
        pickerList.innerHTML = matches.length === 0
            ? '<li class="lfp-picker-empty">No matching shortlinks.</li>'
            : matches.map((l) => `
                <li role="option" tabindex="0" data-keyword="${esc(l.keyword)}">
                    <span class="lfp-pick-keyword">${esc(l.keyword)}</span>
                    <span class="lfp-pick-title">${esc(l.title || '(no title)')}</span>
                    <span class="lfp-pick-url">${esc(l.url)}</span>
                </li>`).join('');
    };
    const openPicker = (cb) => {
        pickerCallback = cb;
        pickerInput.value = '';
        renderPicker('');
        openDialog(picker);
        setTimeout(() => pickerInput.focus(), 30);
    };
    pickerInput.addEventListener('input', () => renderPicker(pickerInput.value));
    pickerInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') { e.preventDefault(); pickerList.querySelector('li[data-keyword]')?.click(); }
        if (e.key === 'ArrowDown') { e.preventDefault(); pickerList.querySelector('li[data-keyword]')?.focus(); }
    });
    pickerList.addEventListener('click', (e) => {
        const li = e.target.closest('li[data-keyword]');
        if (!li) return;
        picker.close();
        pickerCallback?.(li.dataset.keyword);
    });
    pickerList.addEventListener('keydown', (e) => {
        const li = e.target.closest('li[data-keyword]');
        if (!li) return;
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); li.click(); }
        if (e.key === 'ArrowDown') { e.preventDefault(); li.nextElementSibling?.focus(); }
        if (e.key === 'ArrowUp') { e.preventDefault(); (li.previousElementSibling || pickerInput).focus(); }
    });

    /* ------------------------------------------------------------ Sortable (pointer events: mouse, touch, pen)
       Drags the real element through the DOM; the caller rebuilds its data
       from the new DOM order in onEnd(). */

    function sortable(container, { item, list, axis = 'y', accepts = () => true, onEnd }) {
        container.addEventListener('pointerdown', (e) => {
            const handle = e.target.closest('[data-sort-handle]');
            if (!handle || e.button > 0) return;
            const el = handle.closest(item);
            if (!el || !container.contains(el)) return;
            e.preventDefault();

            const startParent = el.parentElement;
            const startNext = el.nextElementSibling;
            let lastY = e.clientY;
            let raf = 0;
            el.classList.add('is-dragging');
            root.classList.add('lfp-is-sorting');

            const scroll = () => {
                const edge = 70;
                const dy = lastY < edge ? -Math.ceil((edge - lastY) / 5) : lastY > innerHeight - edge ? Math.ceil((lastY - innerHeight + edge) / 5) : 0;
                if (dy) window.scrollBy(0, dy);
                raf = requestAnimationFrame(scroll);
            };
            raf = requestAnimationFrame(scroll);

            const move = (ev) => {
                lastY = ev.clientY;
                const under = document.elementFromPoint(ev.clientX, ev.clientY);
                const ul = under?.closest(list);
                if (!ul || !container.contains(ul) || el.contains(ul) || !accepts(ul, el)) return;

                // Direct child of the list under the pointer.
                let t = under;
                while (t && t !== ul && t.parentElement !== ul) t = t.parentElement;
                if (t === ul) t = null;
                if (t === el) return;
                const tail = ul.querySelector(':scope > [data-sort-tail]');

                if (t && t.matches(item)) {
                    const box = (t.querySelector(':scope > .lfp-row-main') || t).getBoundingClientRect();
                    const before = axis === 'grid'
                        ? ev.clientX < box.left + box.width / 2
                        : ev.clientY < box.top + box.height / 2;
                    if (before && el.nextElementSibling !== t) ul.insertBefore(el, t);
                    if (!before && t.nextElementSibling !== el) ul.insertBefore(el, t.nextElementSibling);
                    return;
                }
                // Empty area of a list: only append when below its last item (or the list is empty).
                const kids = [...ul.children].filter((c) => c.matches(item) && c !== el);
                const last = kids[kids.length - 1];
                if (!last || (axis !== 'grid' && ev.clientY > last.getBoundingClientRect().bottom) || t === tail) {
                    if (el.parentElement !== ul || el.nextElementSibling !== tail) ul.insertBefore(el, tail);
                }
            };
            const end = () => {
                document.removeEventListener('pointermove', move);
                document.removeEventListener('pointerup', end);
                document.removeEventListener('pointercancel', end);
                cancelAnimationFrame(raf);
                el.classList.remove('is-dragging');
                root.classList.remove('lfp-is-sorting');
                if (el.parentElement !== startParent || el.nextElementSibling !== startNext) {
                    onEnd(el);
                    markDirty();
                }
            };
            document.addEventListener('pointermove', move);
            document.addEventListener('pointerup', end);
            document.addEventListener('pointercancel', end);
        });
    }

    /* ------------------------------------------------------------ Item tree */

    const emptyState = document.querySelector('[data-lfp-tree-empty]');

    /** {item, list, index, parent} for an item id, anywhere in the tree. */
    const locate = (id) => {
        for (let i = 0; i < items.length; i++) {
            const it = items[i];
            if (it.id === id) return { item: it, list: items, index: i, parent: null };
            if (it.type === 'category') {
                const kids = it.children || (it.children = []);
                const j = kids.findIndex((c) => c.id === id);
                if (j >= 0) return { item: kids[j], list: kids, index: j, parent: it };
            }
        }
        return null;
    };

    const describe = (it) => {
        if (it.type === 'category') {
            const n = (it.children || []).length;
            const cols = it.columns || {};
            const layout = Math.max(cols.mobile || 1, cols.tablet || 1, cols.desktop || 1) > 1
                ? ` · ${cols.mobile || 1}/${cols.tablet || 1}/${cols.desktop || 1} columns`
                : '';
            return { title: it.title || 'Untitled group', meta: `Group · ${plural(n, 'link')}${layout}` };
        }
        if (it.source === 'url') {
            return { title: it.title || hostOf(it.url) || 'Custom URL', meta: it.url };
        }
        const l = linkMap[it.keyword];
        return {
            title: it.title || l?.title || it.keyword,
            meta: l ? `/${it.keyword} → ${l.url}` : `/${it.keyword} · shortlink not found`,
            missing: !l,
        };
    };

    // Collapsed groups are remembered per browser, so a long list stays tidy between visits.
    const COLLAPSE_KEY = 'lfp-collapsed-groups';
    const collapsed = new Set((() => { try { return JSON.parse(localStorage.getItem(COLLAPSE_KEY)) || []; } catch { return []; } })());
    const storeCollapsed = () => { try { localStorage.setItem(COLLAPSE_KEY, JSON.stringify([...collapsed])); } catch { /* storage off */ } };
    const collapseAllBtn = document.querySelector('[data-lfp-collapse-all]');

    const syncCollapseAll = () => {
        if (!collapseAllBtn) return;
        const groups = items.filter((it) => it.type === 'category');
        collapseAllBtn.hidden = groups.length === 0;
        const allClosed = groups.length > 0 && groups.every((g) => collapsed.has(g.id));
        collapseAllBtn.dataset.expand = allClosed ? '1' : '';
        collapseAllBtn.querySelector('span').textContent = allClosed ? 'Expand all' : 'Collapse all';
    };

    const setCollapsed = (li, on) => {
        on ? collapsed.add(li.dataset.id) : collapsed.delete(li.dataset.id);
        li.classList.toggle('is-collapsed', on);
        const t = li.querySelector(':scope > .lfp-row-main [data-act="collapse"]');
        const label = on ? 'Expand group' : 'Collapse group';
        t?.setAttribute('aria-expanded', on ? 'false' : 'true');
        t?.setAttribute('aria-label', label);
        t?.setAttribute('title', label);
    };

    collapseAllBtn?.addEventListener('click', () => {
        const on = !collapseAllBtn.dataset.expand;
        tree.querySelectorAll(':scope > li.lfp-row--group').forEach((li) => setCollapsed(li, on));
        storeCollapsed();
        syncCollapseAll();
    });

    const rowHtml = (it, index, count) => {
        const group = it.type === 'category';
        const shut = group && collapsed.has(it.id);
        const d = describe(it);
        const btn = (act, name, label, extra = '') =>
            `<button type="button" class="lfp-icon-btn" data-act="${act}" aria-label="${label}" title="${label}"${extra}>${icon(name)}</button>`;
        const children = group ? (it.children || []).map((c, i, a) => rowHtml(c, i, a.length)).join('') : '';
        return `
<li class="lfp-row lfp-row--${group ? 'group' : 'link'}${shut ? ' is-collapsed' : ''}${it.hidden ? ' is-hidden' : ''}${d.missing ? ' is-missing' : ''}" data-id="${esc(it.id)}">
    <div class="lfp-row-main">
        <button type="button" class="lfp-handle" data-sort-handle aria-label="Drag to reorder" title="Drag to reorder">${icon('grip')}</button>${group ? `
        <button type="button" class="lfp-icon-btn lfp-collapse" data-act="collapse" aria-expanded="${shut ? 'false' : 'true'}" aria-label="${shut ? 'Expand' : 'Collapse'} group" title="${shut ? 'Expand' : 'Collapse'} group">${icon('caret')}</button>` : ''}
        <span class="lfp-row-thumb${it.image ? '' : ' is-empty'}"${it.image ? ` style="background-image:${esc(cssUrl(it.image))}"` : ''} aria-hidden="true">${it.image ? '' : icon(group ? 'folder' : 'link')}</span>
        <button type="button" class="lfp-row-body" data-act="edit" aria-label="Edit ${esc(d.title)}">
            <span class="lfp-row-title">${esc(d.title)}</span>
            <span class="lfp-row-meta">${esc(d.meta)}</span>
        </button>
        ${it.hidden ? '<span class="lfp-badge">Hidden</span>' : ''}
        <span class="lfp-row-actions">
            ${btn('up', 'up', 'Move up', index === 0 ? ' disabled' : '')}
            ${btn('down', 'down', 'Move down', index === count - 1 ? ' disabled' : '')}
            ${btn('hide', it.hidden ? 'eyeOff' : 'eye', it.hidden ? 'Show on page' : 'Hide from page', ` aria-pressed="${it.hidden ? 'true' : 'false'}"`)}
            ${btn('duplicate', 'copy', 'Duplicate')}
            ${btn('delete', 'trash', 'Delete', ' data-danger')}
        </span>
    </div>${group ? `
    <ul class="lfp-children" data-sort-list="group" aria-label="Links in ${esc(d.title)}">${children}</ul>
    <div class="lfp-group-add">
        <button type="button" class="lfp-btn lfp-btn-sm lfp-btn-quiet" data-act="add-keyword">${icon('plus')} Shortlink</button>
        <button type="button" class="lfp-btn lfp-btn-sm lfp-btn-quiet" data-act="add-url">${icon('plus')} Custom URL</button>
    </div>` : ''}
</li>`;
    };

    const renderTree = (focusId = null, focusAct = null) => {
        tree.innerHTML = items.map((it, i) => rowHtml(it, i, items.length)).join('');
        emptyState.hidden = items.length > 0;
        if (focusId) {
            const row = tree.querySelector(`li[data-id="${CSS.escape(focusId)}"]`);
            // A new or moved link inside a collapsed group should be visible.
            const shutParent = row?.parentElement.closest('li.is-collapsed');
            if (shutParent) { setCollapsed(shutParent, false); storeCollapsed(); }
            const target = row?.querySelector(`:scope > .lfp-row-main [data-act="${focusAct || 'edit'}"]:not([disabled])`)
                || row?.querySelector(':scope > .lfp-row-main [data-act="edit"]');
            target?.focus();
            if (!focusAct) {
                row?.classList.add('is-flash');
                row?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
        }
        syncCollapseAll();
    };

    const cloneWithNewIds = (it) => {
        const copy = structuredClone(it);
        copy.id = uid(it.type === 'category' ? 'cat' : 'link');
        if (copy.type === 'category') copy.children = (copy.children || []).map(cloneWithNewIds);
        return copy;
    };

    const newLink = (source, keyword = '') => ({
        id: uid('link'), type: 'link', source, keyword, url: '', title: '', description: '',
        image: source === 'keyword' ? faviconFor(linkMap[keyword]?.url || '') : '', hidden: false,
    });
    const newGroup = () => ({
        id: uid('cat'), type: 'category', title: '', description: '', image: '', hidden: false,
        image_layout: 'inline', image_fit: 'contain', image_size: '',
        columns: { mobile: 1, tablet: 1, desktop: 1 }, wide: false, children: [],
    });

    const addShortlink = (parentId = '') => openPicker((kw) => {
        const link = newLink('keyword', kw);
        (parentId ? locate(parentId).item.children : items).push(link);
        markDirty();
        renderTree(link.id);
    });

    document.querySelectorAll('[data-lfp-add]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const kind = btn.dataset.lfpAdd;
            if (kind === 'keyword') addShortlink();
            else openEditor(kind === 'url' ? newLink('url') : newGroup(), { isNew: true });
        });
    });

    tree.addEventListener('click', async (e) => {
        const btn = e.target.closest('[data-act]');
        if (!btn || btn.disabled) return;
        const row = btn.closest('li[data-id]');
        const loc = row && locate(row.dataset.id);
        if (!loc) return;
        const { item, list, index } = loc;

        switch (btn.dataset.act) {
            case 'edit':
                openEditor(item);
                return;
            case 'collapse':
                setCollapsed(row, !row.classList.contains('is-collapsed'));
                storeCollapsed();
                syncCollapseAll();
                return;
            case 'up':
            case 'down': {
                const to = index + (btn.dataset.act === 'up' ? -1 : 1);
                if (to < 0 || to >= list.length) return;
                [list[index], list[to]] = [list[to], list[index]];
                markDirty();
                renderTree(item.id, btn.dataset.act);
                return;
            }
            case 'hide':
                item.hidden = !item.hidden;
                markDirty();
                renderTree(item.id, 'hide');
                return;
            case 'duplicate': {
                const copy = cloneWithNewIds(item);
                list.splice(index + 1, 0, copy);
                markDirty();
                renderTree(copy.id);
                return;
            }
            case 'delete': {
                const d = describe(item);
                const n = (item.children || []).length;
                const ok = await lfpConfirm({
                    title: item.type === 'category' ? 'Delete group?' : 'Delete link?',
                    message: `"${d.title}"${n ? ` and the ${plural(n, 'link')} in it` : ''} will be removed from this page when you save.`,
                    confirmLabel: 'Delete',
                    danger: true,
                });
                if (!ok) return;
                list.splice(index, 1);
                markDirty();
                renderTree();
                return;
            }
            case 'add-keyword':
                addShortlink(item.id);
                return;
            case 'add-url':
                openEditor(newLink('url'), { isNew: true, parentId: item.id });
                return;
        }
    });

    sortable(tree, {
        item: 'li.lfp-row',
        list: '[data-sort-list]',
        // Groups stay at the top level.
        accepts: (ul, el) => !(el.classList.contains('lfp-row--group') && ul.dataset.sortList === 'group'),
        onEnd: () => {
            const byId = new Map();
            for (const it of items) {
                byId.set(it.id, it);
                for (const c of it.children || []) byId.set(c.id, c);
            }
            const read = (ul) => [...ul.children].filter((li) => li.dataset.id).map((li) => {
                const it = byId.get(li.dataset.id);
                if (it.type === 'category') it.children = read(li.querySelector(':scope > .lfp-children'));
                return it;
            });
            items = read(tree);
            renderTree();
        },
    });

    /* ------------------------------------------------------------ Item editor */

    const editor     = document.getElementById('lfp-item-dialog');
    const editorForm = editor.querySelector('[data-lfp-item-form]');
    const field      = (k) => editor.querySelector(`[data-lfp-i="${k}"]`);
    let draft = null;
    let editId = null;

    const setPreview = (el, src) => {
        el.style.backgroundImage = src ? cssUrl(src) : '';
        el.classList.toggle('is-empty', !src);
    };

    const syncEditorImage = () => {
        const input = field('image');
        if (isDataUrl(draft.image)) {
            input.value = '';
            input.placeholder = '(uploaded image, paste a URL to replace)';
        } else {
            input.value = draft.image || '';
            input.placeholder = 'https://…';
        }
        setPreview(field('image-preview'), draft.image);
    };

    const syncEditorSource = () => {
        editor.querySelectorAll('[data-lfp-source]').forEach((b) => {
            b.setAttribute('aria-checked', String(b.dataset.lfpSource === draft.source));
        });
        editor.querySelectorAll('[data-source-block]').forEach((el) => {
            el.hidden = el.dataset.sourceBlock !== draft.source;
        });
        const l = linkMap[draft.keyword];
        field('keyword-display').textContent = draft.keyword || '—';
        field('keyword-url').textContent = draft.keyword ? (l ? l.url : 'Shortlink not found') : '';
        field('title').placeholder = draft.type === 'link'
            ? (draft.source === 'keyword' ? (l?.title || draft.keyword || '') : hostOf(draft.url))
            : 'e.g. Social media';
    };

    const syncSizeHelp = () => {
        field('size-help').textContent = field('image_layout').value === 'inline'
            ? 'Icon width and height, e.g. 50px.'
            : 'Banner height, e.g. 120px. Empty = automatic.';
    };

    function openEditor(item, { isNew = false, parentId = '' } = {}) {
        draft = structuredClone(item);
        editId = isNew ? null : item.id;
        const group = draft.type === 'category';
        const loc = isNew ? null : locate(item.id);

        document.getElementById('lfp-item-dialog-title').textContent =
            (isNew ? 'New ' : 'Edit ') + (group ? 'group' : 'link');
        editor.querySelectorAll('[data-for]').forEach((el) => { el.hidden = el.dataset.for !== draft.type; });

        field('title').value = draft.title || '';
        field('description').value = draft.description || '';
        field('url').value = draft.url || '';
        field('url').setCustomValidity('');
        field('hidden').checked = !!draft.hidden;
        field('delete').hidden = isNew;

        if (group) {
            const cols = draft.columns || {};
            field('image_layout').value = draft.image_layout || 'banner';
            field('image_fit').value = draft.image_fit || 'cover';
            field('image_size').value = draft.image_size || '';
            field('cols-mobile').value = String(cols.mobile || 1);
            field('cols-tablet').value = String(cols.tablet || 1);
            field('cols-desktop').value = String(cols.desktop || 1);
            field('wide').checked = !!draft.wide;
            syncSizeHelp();
        } else {
            const groups = items.filter((g) => g.type === 'category');
            field('group').innerHTML = '<option value="">No group (top level)</option>'
                + groups.map((g) => `<option value="${esc(g.id)}">${esc(g.title || 'Untitled group')}</option>`).join('');
            field('group').value = loc?.parent?.id ?? parentId;
            field('group').closest('.lfp-field').hidden = groups.length === 0;
            syncEditorSource();
        }

        field('page').innerHTML = pages.map((p) =>
            `<option value="${esc(p.id)}">/${esc(p.path)} — ${esc(p.label)}</option>`).join('');
        field('page').value = boot.pageId;
        field('page').closest('.lfp-field').hidden = pages.length < 2;
        field('page-help').hidden = true;

        syncEditorImage();
        openDialog(editor);
        setTimeout(() => (!group && draft.source === 'url' ? field('url') : field('title')).focus(), 30);
    }

    editor.querySelectorAll('[data-lfp-source]').forEach((b) => {
        b.addEventListener('click', () => {
            draft.source = b.dataset.lfpSource;
            syncEditorSource();
            if (draft.source === 'keyword' && !draft.keyword) field('pick').click();
        });
    });
    field('pick').addEventListener('click', () => openPicker((kw) => {
        draft.keyword = kw;
        if (!draft.image) draft.image = faviconFor(linkMap[kw]?.url || '');
        syncEditorSource();
        syncEditorImage();
    }));
    field('url').addEventListener('input', (e) => { draft.url = e.target.value; e.target.setCustomValidity(''); });
    field('image').addEventListener('input', (e) => {
        draft.image = e.target.value.trim();
        setPreview(field('image-preview'), draft.image);
    });
    field('image-upload').addEventListener('click', () => field('image-file').click());
    field('image-file').addEventListener('change', async (e) => {
        const f = e.target.files?.[0];
        e.target.value = '';
        if (!f) return;
        if (f.size > 5 * 1024 * 1024) { field('image').setCustomValidity('Images can be up to 5 MB.'); field('image').reportValidity(); return; }
        field('image').setCustomValidity('');
        draft.image = await readFile(f);
        syncEditorImage();
    });
    field('favicon').addEventListener('click', () => {
        const url = draft.source === 'url' ? draft.url : linkMap[draft.keyword]?.url;
        draft.image = faviconFor(url || '');
        syncEditorImage();
    });
    field('image-clear').addEventListener('click', () => { draft.image = ''; syncEditorImage(); });
    field('image_layout').addEventListener('change', syncSizeHelp);
    field('page').addEventListener('change', (e) => { field('page-help').hidden = e.target.value === boot.pageId; });

    field('delete').addEventListener('click', async () => {
        const loc = editId && locate(editId);
        if (!loc) return;
        const ok = await lfpConfirm({
            title: draft.type === 'category' ? 'Delete group?' : 'Delete link?',
            message: 'It will be removed from this page when you save.',
            confirmLabel: 'Delete',
            danger: true,
        });
        if (!ok) return;
        loc.list.splice(loc.index, 1);
        editor.close();
        markDirty();
        renderTree();
    });

    const applyEditor = () => {
        const d = draft;
        d.title = field('title').value.trim();
        d.description = field('description').value.trim();
        d.hidden = field('hidden').checked;

        if (d.type === 'link') {
            if (d.source === 'url') {
                d.url = field('url').value.trim();
                d.keyword = '';
                if (!d.url) {
                    field('url').setCustomValidity('Enter the destination URL.');
                    field('url').reportValidity();
                    return;
                }
            } else {
                d.url = '';
                if (!d.keyword) { field('pick').click(); return; }
            }
        } else {
            d.image_layout = field('image_layout').value;
            d.image_fit = field('image_fit').value;
            d.image_size = field('image_size').value.trim();
            d.columns = {
                mobile: +field('cols-mobile').value,
                tablet: +field('cols-tablet').value,
                desktop: +field('cols-desktop').value,
            };
            d.wide = field('wide').checked;
        }

        const loc = editId ? locate(editId) : null;
        const targetPage = field('page').value;
        if (targetPage && targetPage !== boot.pageId) {
            if (loc) loc.list.splice(loc.index, 1);
            moves.push({ page: targetPage, item: d });
            editor.close();
            markDirty();
            renderTree();
            return;
        }

        const groupId = d.type === 'link' ? field('group').value : '';
        if (loc && (loc.parent?.id ?? '') === groupId) {
            loc.list[loc.index] = d;
        } else {
            if (loc) loc.list.splice(loc.index, 1);
            (groupId ? locate(groupId).item.children : items).push(d);
        }
        editor.close();
        markDirty();
        renderTree(d.id);
    };
    field('save').addEventListener('click', applyEditor);
    // Enter in a text field applies instead of silently closing the dialog.
    editorForm.addEventListener('submit', (e) => { e.preventDefault(); applyEditor(); });

    /* ------------------------------------------------------------ Social buttons */

    const socialsList = document.getElementById('lfp-socials');
    const socialSvg = (p) => platforms[p]
        ? `<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">${platforms[p].svg}</svg>`
        : '';
    const platformOptions = Object.entries(platforms)
        .map(([key, def]) => `<option value="${esc(key)}">${esc(def.name)}</option>`).join('');

    const socialRow = (s) => {
        const li = document.createElement('li');
        li.className = 'lfp-social';
        li.dataset.id = s.id;
        li.innerHTML = `
            <button type="button" class="lfp-handle" data-sort-handle aria-label="Drag to reorder" title="Drag to reorder">${icon('grip')}</button>
            <span class="lfp-social-icon" data-k="icon"></span>
            <select data-k="platform" aria-label="Platform">${platformOptions}</select>
            <select data-k="source" aria-label="Link type"><option value="url">URL</option><option value="keyword">Shortlink</option></select>
            <input type="url" data-k="url" placeholder="https://…" aria-label="URL">
            <span class="lfp-keyword-pick" data-k="kwwrap"><code data-k="kw"></code><button type="button" class="lfp-btn lfp-btn-sm" data-k="pick">Choose…</button></span>
            <button type="button" class="lfp-icon-btn" data-k="remove" data-danger aria-label="Remove social button" title="Remove">${icon('trash')}</button>`;
        const k = (name) => li.querySelector(`[data-k="${name}"]`);
        const sync = () => {
            k('icon').style.color = platforms[s.platform]?.color || '';
            k('icon').innerHTML = socialSvg(s.platform);
            k('url').hidden = s.source === 'keyword';
            k('kwwrap').hidden = s.source !== 'keyword';
            k('kw').textContent = s.keyword || '—';
        };
        k('platform').value = s.platform;
        k('source').value = s.source === 'keyword' ? 'keyword' : 'url';
        k('url').value = s.url || '';
        sync();
        k('platform').addEventListener('change', (e) => { s.platform = e.target.value; sync(); });
        k('source').addEventListener('change', (e) => { s.source = e.target.value; sync(); });
        k('url').addEventListener('input', (e) => { s.url = e.target.value; });
        k('pick').addEventListener('click', () => openPicker((kw) => { s.keyword = kw; sync(); markDirty(); }));
        k('remove').addEventListener('click', () => {
            socials = socials.filter((x) => x.id !== s.id);
            li.remove();
            markDirty();
        });
        return li;
    };
    const renderSocials = () => socialsList.replaceChildren(...socials.map(socialRow));

    document.getElementById('lfp-add-social').addEventListener('click', () => {
        const s = { id: uid('soc'), platform: Object.keys(platforms)[0] || 'website', source: 'url', url: '', keyword: '', label: '' };
        socials.push(s);
        const row = socialRow(s);
        socialsList.appendChild(row);
        row.querySelector('[data-k="platform"]').focus();
        markDirty();
    });
    sortable(socialsList, {
        item: 'li.lfp-social',
        list: '[data-sort-list="socials"]',
        onEnd: () => {
            const byId = new Map(socials.map((s) => [s.id, s]));
            socials = [...socialsList.children].map((li) => byId.get(li.dataset.id)).filter(Boolean);
        },
    });

    /* ------------------------------------------------------------ Image grid */

    const imgGrid   = document.getElementById('lfp-imgrid-grid');
    const imgDialog = document.getElementById('lfp-imgrid-dialog');
    const imgError  = document.getElementById('lfp-imgrid-error');
    const imgF = {
        imageUrl:  document.getElementById('lfp-imgrid-image-url'),
        imageFile: document.getElementById('lfp-imgrid-image-file'),
        source:    document.getElementById('lfp-imgrid-source'),
        url:       document.getElementById('lfp-imgrid-url'),
        keyword:   document.getElementById('lfp-imgrid-keyword-display'),
        title:     document.getElementById('lfp-imgrid-title-input'),
        showMode:  document.getElementById('lfp-imgrid-show-mode'),
        preview:   document.getElementById('lfp-imgrid-preview'),
    };
    let imgState = {};
    let imgEditId = null;

    const imgTile = (it) => {
        const el = document.createElement('div');
        const needs = !it.url && !it.keyword;
        el.className = 'lfp-imgrid-tile' + (needs ? ' lfp-imgrid-needs-details' : '');
        el.dataset.id = it.id;
        el.innerHTML = `
            <button type="button" class="lfp-imgrid-open" data-k="edit" style="background-image:${esc(cssUrl(it.image))}" aria-label="Edit tile${it.title ? ' ' + esc(it.title) : ''}"></button>
            ${it.title && it.show_mode !== 'never' ? `<span class="lfp-imgrid-caption">${esc(it.title)}</span>` : ''}
            ${needs ? '<span class="lfp-imgrid-flag">Needs a link</span>' : ''}
            <button type="button" class="lfp-handle lfp-imgrid-handle" data-sort-handle aria-label="Drag to reorder" title="Drag to reorder">${icon('grip')}</button>
            <button type="button" class="lfp-icon-btn lfp-imgrid-remove" data-k="remove" data-danger aria-label="Remove tile" title="Remove">${icon('trash')}</button>`;
        return el;
    };
    const renderImg = () => {
        const add = document.createElement('button');
        add.type = 'button';
        add.className = 'lfp-imgrid-add';
        add.dataset.sortTail = '';
        add.dataset.k = 'add';
        add.innerHTML = `${icon('plus')}<span>Add tile</span>`;
        imgGrid.replaceChildren(...imgItems.map(imgTile), add);
    };

    imgGrid.addEventListener('click', async (e) => {
        const btn = e.target.closest('[data-k]');
        if (!btn) return;
        const id = btn.closest('.lfp-imgrid-tile')?.dataset.id ?? null;
        if (btn.dataset.k === 'add') openImgDialog(null);
        if (btn.dataset.k === 'edit') openImgDialog(id);
        if (btn.dataset.k === 'remove') {
            const ok = await lfpConfirm({ title: 'Remove tile?', message: 'This tile is removed from the image grid when you save.', confirmLabel: 'Remove', danger: true });
            if (!ok) return;
            imgItems = imgItems.filter((i) => i.id !== id);
            markDirty();
            renderImg();
        }
    });
    sortable(imgGrid, {
        item: '.lfp-imgrid-tile',
        list: '[data-sort-list="grid"]',
        axis: 'grid',
        onEnd: () => {
            const byId = new Map(imgItems.map((i) => [i.id, i]));
            imgItems = [...imgGrid.querySelectorAll('.lfp-imgrid-tile')].map((t) => byId.get(t.dataset.id)).filter(Boolean);
        },
    });

    const bulkBtn   = document.getElementById('lfp-imgrid-bulk');
    const bulkInput = document.getElementById('lfp-imgrid-bulk-input');
    bulkBtn.addEventListener('click', () => bulkInput.click());
    bulkInput.addEventListener('change', async () => {
        const files = [...(bulkInput.files || [])].filter((f) => f.type.startsWith('image/') && f.size <= 5 * 1024 * 1024);
        bulkInput.value = '';
        if (!files.length) return;
        bulkBtn.disabled = true;
        try {
            for (const f of files) {
                imgItems.push({ id: uid('ig'), source: 'url', url: '', keyword: '', image: await readFile(f), title: '', show_mode: 'always' });
            }
        } finally {
            bulkBtn.disabled = false;
            markDirty();
            renderImg();
        }
    });

    const syncImgDialog = () => {
        document.querySelectorAll('[data-lfp-imgrid-block]').forEach((el) => {
            el.hidden = el.dataset.lfpImgridBlock !== imgF.source.value;
        });
        setPreview(imgF.preview, imgState.image);
        imgF.keyword.textContent = imgState.keyword || '—';
    };
    function openImgDialog(id) {
        imgEditId = id;
        imgState = id
            ? structuredClone(imgItems.find((i) => i.id === id) || {})
            : { id: uid('ig'), source: 'url', url: '', keyword: '', image: '', title: '', show_mode: 'always' };
        imgF.imageUrl.value = isDataUrl(imgState.image) ? '' : (imgState.image || '');
        imgF.imageUrl.placeholder = isDataUrl(imgState.image) ? '(uploaded image, paste a URL to replace)' : 'https://example.com/photo.jpg';
        imgF.source.value = imgState.source === 'keyword' ? 'keyword' : 'url';
        imgF.url.value = imgState.url || '';
        imgF.title.value = imgState.title || '';
        imgF.showMode.value = imgState.show_mode || 'always';
        imgError.hidden = true;
        document.getElementById('lfp-imgrid-dialog-title').textContent = id ? 'Edit image tile' : 'Add image tile';
        syncImgDialog();
        openDialog(imgDialog);
    }
    imgF.source.addEventListener('change', syncImgDialog);
    imgF.imageUrl.addEventListener('input', () => { imgState.image = imgF.imageUrl.value.trim(); syncImgDialog(); });
    document.getElementById('lfp-imgrid-image-upload').addEventListener('click', () => imgF.imageFile.click());
    imgF.imageFile.addEventListener('change', async () => {
        const f = imgF.imageFile.files?.[0];
        imgF.imageFile.value = '';
        if (!f) return;
        imgState.image = await readFile(f);
        imgF.imageUrl.value = '';
        imgF.imageUrl.placeholder = '(uploaded image, paste a URL to replace)';
        syncImgDialog();
    });
    document.getElementById('lfp-imgrid-pick').addEventListener('click', () => openPicker((kw) => {
        imgState.keyword = kw;
        syncImgDialog();
    }));
    const applyImg = () => {
        const s = imgState;
        s.source = imgF.source.value === 'keyword' ? 'keyword' : 'url';
        s.url = imgF.url.value.trim();
        s.title = imgF.title.value.trim();
        s.show_mode = imgF.showMode.value;
        const error = !s.image ? 'Add an image for the tile.'
            : s.source === 'keyword' && !s.keyword ? 'Choose a shortlink.'
            : s.source === 'url' && !s.url ? 'Enter the URL the tile links to.' : '';
        if (error) { imgError.textContent = error; imgError.hidden = false; return; }
        if (imgEditId) imgItems = imgItems.map((i) => (i.id === imgEditId ? s : i));
        else imgItems.push(s);
        imgDialog.close();
        markDirty();
        renderImg();
    };
    document.getElementById('lfp-imgrid-save').addEventListener('click', applyImg);
    document.getElementById('lfp-imgrid-form').addEventListener('submit', (e) => { e.preventDefault(); applyImg(); });

    /* ------------------------------------------------------------ Image fields (logo, favicon, photo, background) */

    document.querySelectorAll('[data-lfp-image]').forEach((wrap) => {
        const url     = wrap.querySelector('[data-lfp-image-url]');
        const file    = wrap.querySelector('[data-lfp-image-file]');
        const preview = wrap.querySelector('[data-lfp-image-preview]');
        const name    = wrap.querySelector('[data-lfp-image-filename]');
        setPreview(preview, url.value.trim());

        wrap.querySelector('[data-lfp-image-upload]').addEventListener('click', () => file.click());
        file.addEventListener('change', async () => {
            const f = file.files?.[0];
            name.textContent = f ? f.name : '';
            if (f) setPreview(preview, await readFile(f));
        });
        url.addEventListener('input', () => {
            if (file.value) { file.value = ''; name.textContent = ''; }
            setPreview(preview, url.value.trim());
        });
        wrap.querySelector('[data-lfp-image-clear]').addEventListener('click', () => {
            url.value = '';
            file.value = '';
            name.textContent = '';
            setPreview(preview, '');
            markDirty();
        });
    });

    document.querySelectorAll('.lfp-color input[type="color"]').forEach((input) => {
        const code = input.parentElement.querySelector('[data-lfp-color-value]');
        if (code) input.addEventListener('input', () => { code.textContent = input.value; });
    });

    document.querySelectorAll('[data-lfp-toggles]').forEach((box) => {
        const target = document.querySelector(`[data-lfp-toggled="${box.dataset.lfpToggles}"]`);
        const sync = () => { if (target) target.hidden = !box.checked; };
        box.addEventListener('change', sync);
        sync();
    });

    /* ------------------------------------------------------------ Contact card switch */

    document.querySelectorAll('[data-contact-tab]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const scope = btn.closest('.lfp-contact');
            scope.querySelectorAll('[data-contact-tab]').forEach((b) => b.setAttribute('aria-selected', String(b === btn)));
            scope.querySelectorAll('[data-contact-pane]').forEach((p) => { p.hidden = p.dataset.contactPane !== btn.dataset.contactTab; });
        });
    });

    /* ------------------------------------------------------------ 404 settings */

    const nfMode = document.getElementById('lfp-nf-mode');
    const nfType = document.getElementById('lfp-nf-target-type');
    const syncNf = () => {
        document.querySelectorAll('[data-lfp-nf-section]').forEach((el) => {
            el.hidden = el.dataset.lfpNfSection === 'target'
                ? !['redirect', 'page'].includes(nfMode.value)
                : nfMode.value !== 'page';
        });
        document.querySelectorAll('[data-lfp-nf-target]').forEach((el) => { el.hidden = el.dataset.lfpNfTarget !== nfType.value; });
    };
    nfMode.addEventListener('change', syncNf);
    nfType.addEventListener('change', syncNf);
    syncNf();
    document.getElementById('lfp-nf-pick').addEventListener('click', () => openPicker((kw) => {
        document.getElementById('lfp-nf-keyword-input').value = kw;
        document.getElementById('lfp-nf-keyword-display').textContent = kw;
        markDirty();
    }));

    /* ------------------------------------------------------------ Fonts */

    const fontPreview = document.getElementById('lfp-font-preview');
    const loadedFonts = new Set();
    const fontFormats = { woff2: 'woff2', woff: 'woff', ttf: 'truetype', otf: 'opentype' };
    const bodyGoogle  = document.querySelector('[data-lfp-font="font_"] [data-lfp-font-google]');

    // One font group = one [data-lfp-font] block: body text ("font_") or titles ("heading_font_").
    const fontGroups = [...document.querySelectorAll('[data-lfp-font]')].map((group) => {
        const p      = group.dataset.lfpFont;
        const source = group.querySelector('[data-lfp-font-source]');
        const search = group.querySelector('[data-lfp-font-search]');
        const google = group.querySelector('[data-lfp-font-google]');
        const stack  = group.querySelector('[data-lfp-font-stack]');
        const file   = group.querySelector('[data-lfp-font-file]');
        const face   = p === 'font_' ? 'LFPCustomPreview' : 'LFPCustomPreviewHeading';
        let faceStyle = null;

        if (google !== bodyGoogle && !google.options.length) {
            google.innerHTML = bodyGoogle.innerHTML;
            google.value = google.dataset.value || '';
        }

        // Font family for the preview; '' = use the body font.
        const family = () => {
            const src = source.value;
            group.querySelectorAll('[data-lfp-fontblock]').forEach((el) => { el.hidden = el.dataset.lfpFontblock !== src; });
            if (src === 'same') return '';
            if (src === 'google' && google.value) {
                const name = google.value;
                if (!loadedFonts.has(name)) {
                    loadedFonts.add(name);
                    const link = document.createElement('link');
                    link.rel = 'stylesheet';
                    link.href = `https://fonts.googleapis.com/css2?family=${encodeURIComponent(name).replace(/%20/g, '+')}:wght@400;600;700&display=swap`;
                    document.head.appendChild(link);
                }
                return `"${name.replace(/"/g, '')}", sans-serif`;
            }
            if (src === 'custom') {
                let url = form.querySelector(`input[name="${p}custom_url"]`).value;
                let format = form.querySelector(`input[name="${p}custom_format"]`).value || 'woff2';
                const f = file.files?.[0];
                if (f) {
                    url = URL.createObjectURL(f);
                    format = fontFormats[f.name.split('.').pop().toLowerCase()] || 'woff2';
                }
                if (url) {
                    faceStyle ??= document.head.appendChild(document.createElement('style'));
                    faceStyle.textContent = `@font-face{font-family:"${face}";src:url(${JSON.stringify(url)}) format("${format}");font-display:swap}`;
                    return `"${face}", sans-serif`;
                }
            }
            return stack.value || (p === 'font_' ? '' : document.querySelector('[data-lfp-font="font_"] [data-lfp-font-stack]').value);
        };

        search.addEventListener('input', () => {
            const q = search.value.toLowerCase().trim();
            for (const opt of google.options) {
                opt.hidden = q !== '' && !opt.value.toLowerCase().includes(q) && !(opt.dataset.category || '').includes(q);
            }
        });
        return { p, family, inputs: [source, google, stack, file] };
    });

    const refreshFont = () => {
        for (const g of fontGroups) {
            const fam = g.family();
            if (g.p === 'font_') fontPreview.style.setProperty('--lfp-preview-font', fam || 'inherit');
            else if (fam) fontPreview.style.setProperty('--lfp-preview-heading', fam);
            else fontPreview.style.removeProperty('--lfp-preview-heading');
        }
    };
    fontGroups.forEach((g) => g.inputs.forEach((el) => {
        el.addEventListener('change', refreshFont);
        el.addEventListener('input', refreshFont);
    }));

    // Each preview line follows its size field; a bare number means px, like on the page.
    const previewSizes = () => fontPreview.querySelectorAll('[data-lfp-fp]').forEach((el) => {
        const input = form.querySelector(`[name="${el.dataset.lfpFp}"]`);
        const v = (input?.value.trim() || input?.placeholder || '').replace(/^(\d+(\.\d+)?)$/, '$1px');
        el.style.fontSize = '';
        el.style.fontSize = v;
    });
    fontPreview.querySelectorAll('[data-lfp-fp]').forEach((el) => {
        form.querySelector(`[name="${el.dataset.lfpFp}"]`)?.addEventListener('input', previewSizes);
    });
    previewSizes();
    refreshFont();

    /* ------------------------------------------------------------ Tabs */

    const tabs = [...document.querySelectorAll('.lfp-tab')];
    const activeTabInput = document.querySelector('[data-lfp-active-tab]');
    const activate = (btn, focus = false) => {
        tabs.forEach((t) => {
            const on = t === btn;
            t.setAttribute('aria-selected', String(on));
            t.tabIndex = on ? 0 : -1;
        });
        document.querySelectorAll('.lfp-pane').forEach((p) => { p.hidden = p.dataset.pane !== btn.dataset.tab; });
        activeTabInput.value = btn.dataset.tab;
        const url = new URL(location.href);
        url.searchParams.set('tab', btn.dataset.tab);
        url.searchParams.delete('saved');
        history.replaceState(null, '', url);
        if (focus) btn.focus();
    };
    tabs.forEach((btn, i) => {
        btn.addEventListener('click', () => activate(btn));
        btn.addEventListener('keydown', (e) => {
            const to = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[e.key];
            if (to === undefined) return;
            e.preventDefault();
            activate(tabs[(to + tabs.length) % tabs.length], true);
        });
    });

    /* ------------------------------------------------------------ Pages */

    const pageSelect = document.querySelector('[data-lfp-page-select]');
    pageSelect.addEventListener('change', async () => {
        if (dirty) {
            const ok = await lfpConfirm({ title: 'Discard unsaved changes?', message: 'You have changes on this page that are not saved yet.', confirmLabel: 'Discard and switch', danger: true });
            if (!ok) { pageSelect.value = boot.pageId; return; }
        }
        submitting = true;
        const url = new URL(boot.adminUrl, location.href);
        if (pageSelect.value !== 'main') url.searchParams.set('lfp_page', pageSelect.value);
        location.href = url.toString();
    });

    const newPageDialog = document.getElementById('lfp-newpage-dialog');
    document.querySelector('[data-lfp-new-page]').addEventListener('click', () => {
        newPageDialog.querySelector('[data-lfp-newpage-dirty]').hidden = !dirty;
        openDialog(newPageDialog);
    });
    const newLabel = document.getElementById('lfp-new-label');
    const newPath  = document.getElementById('lfp-new-path');
    newLabel.addEventListener('input', () => {
        if (newPath.dataset.touched) return;
        newPath.value = newLabel.value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')
            .replace(/[^a-z0-9_-]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 100);
    });
    newPath.addEventListener('input', () => { newPath.dataset.touched = '1'; });
    newPageDialog.querySelector('form').addEventListener('submit', () => { submitting = true; });

    document.querySelector('[data-lfp-delete-page]')?.addEventListener('click', async () => {
        const ok = await lfpConfirm({
            title: 'Delete this page?',
            message: 'The page, its links and its settings are deleted right away. This cannot be undone.',
            confirmLabel: 'Delete page',
            danger: true,
        });
        if (!ok) return;
        submitting = true;
        document.getElementById('lfp-delete-form').submit();
    });

    /* ------------------------------------------------------------ Reset */

    const resetCopy = {
        links:      ['Remove all links?', 'Every link and group on this page is removed. Other settings stay.', 'Remove all links'],
        image_grid: ['Remove all tiles?', 'Every tile in the image grid is removed. Other settings stay.', 'Remove all tiles'],
        profile:    ['Reset the profile?', 'Title, tagline, logo, About me, contact cards and footer go back to their defaults. Links, design and the Page tab settings stay.', 'Reset profile'],
        design:     ['Reset the design?', 'Layout, colors, sizes, fonts, background and custom CSS go back to their defaults. Links and profile stay.', 'Reset design'],
    };
    const resetForm = document.getElementById('lfp-reset-form');
    document.querySelectorAll('[data-lfp-reset]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const scope = btn.dataset.lfpReset;
            const [title, message, confirmLabel] = resetCopy[scope];
            const ok = await lfpConfirm({ title, message: message + ' Unsaved changes elsewhere are discarded.', confirmLabel, danger: true });
            if (!ok) return;
            submitting = true;
            resetForm.querySelector('[name="reset_scope"]').value = scope;
            resetForm.querySelector('[name="active_tab"]').value = activeTabInput.value;
            resetForm.submit();
        });
    });

    /* ------------------------------------------------------------ Submit */

    form.addEventListener('submit', () => {
        submitting = true;
        document.getElementById('lfp-items-json').value = JSON.stringify(items);
        document.getElementById('lfp-moves-json').value = JSON.stringify(moves);
        document.getElementById('lfp-socials-json').value = JSON.stringify(socials);
        document.getElementById('lfp-imgrid-json').value = JSON.stringify(imgItems);
        saveStatus.textContent = 'Saving…';
    });

    /* ------------------------------------------------------------ Init */

    renderTree();
    renderSocials();
    renderImg();
})();
