(function () {
    'use strict';

    const selector = '.wsg-generator[data-wsg-generator]';
    const initialized = new WeakSet();

    const twoGuideMinimumLetters = 16;
    const layoutUpdates = new WeakMap();

    function refreshLayouts(event) {
        document.querySelectorAll(selector).forEach(root => layoutUpdates.get(root)?.(event.type === 'loadingdone'));
    }

    function questionRow(row) {
        const item = document.createElement('li');
        item.className = 'wsg-paper__scramble-row';
        item.value = row.number;
        const index = document.createElement('span');
        index.textContent = row.number + '.';
        index.setAttribute('aria-hidden', 'true');
        const token = document.createElement('strong');
        token.dataset.wsgCaseText = '';
        token.textContent = row.scrambled;
        const guides = document.createElement('span');
        guides.className = 'wsg-paper__guides';
        guides.setAttribute('aria-hidden', 'true');
        guides.append(document.createElement('i'));
        if (row.scrambled.length >= twoGuideMinimumLetters) {
            item.classList.add('wsg-paper__row--long');
            guides.append(document.createElement('i'));
        }
        item.append(index, token, guides);
        return item;
    }

    function init(root) {
        const form = root.querySelector('[data-wsg-form]');
        if (!form || initialized.has(form)) { return; }
        initialized.add(form);

        const fields = form.elements;
        const words = fields.namedItem('words');
        const title = fields.namedItem('title');
        const count = root.querySelector('[data-wsg-count]');
        const error = root.querySelector('[data-wsg-error]');
        const status = root.querySelector('[data-wsg-status]');
        const summary = root.querySelector('[data-wsg-summary]');
        const paper = root.querySelector('[data-wsg-paper]');
        const guide = root.querySelector('[data-wsg-guide]');
        const content = root.querySelector('[data-wsg-content]');
        const template = root.querySelector('[data-wsg-fixture]');
        const sample = JSON.parse(template.dataset.wsgInput);
        const submit = form.querySelector('[type="submit"]');
        const scramble = root.dataset.wsgGenerator === 'word-scramble';
        const shuffle = root.querySelector('[data-wsg-action="shuffle"]');
        const shuffleLabel = shuffle.textContent;
        const idleLabel = submit.firstChild.textContent;
        let rows = [];
        let preview = 'empty';
        let validation = 'idle';
        let activeAction = null;
        let revision = 0;
        let controller = null;

        function displayLines() {
            return words.value.split(/\r?\n/).map(line => line.replace(/^ +| +$/g, '').replace(/ +/g, ' ')).filter(Boolean);
        }

        function configuration() {
            return fields.rows ? {
                rows: Number(fields.rows.value),
                columns: Number(fields.columns.value),
                diagonals: fields.diagonals.checked
            } : {};
        }

        function syncPaper() {
            const theme = fields.theme_id.value;
            const mode = fields.case_mode.value;
            ['orbit', 'botanical', 'plain'].forEach(id => {
                paper.classList.toggle('wsg-generator__paper--theme-' + id, id === theme);
            });
            ['upper', 'lower'].forEach(id => {
                paper.classList.toggle('wsg-generator__paper--case-' + id, id === mode);
            });
            paper.querySelector('[data-wsg-title]').textContent = title.value.trim();
            count.textContent = displayLines().length + ' / ' + count.dataset.wsgMax;
        }

        function clearPages() {
            paper.parentNode.querySelectorAll('[data-wsg-extra-page]').forEach(page => page.remove());
            paper.classList.remove('wsg-generator__paper--generated', 'wsg-generator__paper--oversize');
            paper.classList.remove('wsg-generator__paper--short-list');
            paper.querySelector('.wsg-paper__page-number')?.remove();
        }

        // All sheets share the same header, footer and column widths. Measure one
        // set of rows together, then distribute the existing nodes in input order.
        function paginate() {
            if (!rows.length || !paper.clientWidth) { return; }
            clearPages();
            content.hidden = false;
            guide.hidden = true;
            paper.classList.add('wsg-generator__paper--generated');
            paper.classList.toggle('wsg-generator__paper--short-list', rows.length <= 10);
            content.replaceChildren(template.content.cloneNode(true));
            const footer = paper.querySelector('.wsg-paper__footer');
            const label = document.createElement('small');
            label.className = 'wsg-paper__page-number';
            const pageLabel = (current, total) => root.dataset.wsgPage.replace('%1$d', current).replace('%2$d', total);
            label.textContent = pageLabel(rows.length, rows.length);
            footer.insertBefore(label, footer.lastElementChild);
            const continuation = paper.cloneNode(true);
            continuation.dataset.wsgExtraPage = '';
            continuation.querySelector('[data-wsg-guide]').remove();
            continuation.querySelector('template').remove();

            let page = paper;
            let list = content.querySelector('ol');
            const items = rows.map(questionRow);
            list.append(...items);
            const capacity = paper.getBoundingClientRect().bottom - parseFloat(getComputedStyle(paper).paddingBottom)
                - footer.getBoundingClientRect().height - parseFloat(getComputedStyle(content).paddingBottom)
                - list.getBoundingClientRect().top;
            const wrapped = items.filter(item => {
                const token = item.children[1];
                return token.offsetHeight > parseFloat(getComputedStyle(token).lineHeight) + 1;
            });
            wrapped.forEach(item => item.classList.add('wsg-paper__row--wrapped'));
            const heights = items.map(item => item.getBoundingClientRect().height);
            const pages = [paper];
            let used = 0;
            items.forEach((item, i) => {
                if (used && used + heights[i] > capacity + 0.25) {
                    page = continuation.cloneNode(true);
                    pages.push(page);
                    paper.parentNode.append(page);
                    list = page.querySelector('ol');
                    list.start = item.value;
                    used = 0;
                }
                if (page !== paper) { list.append(item); }
                // Under extreme font overrides even one question can exceed the
                // nominal sheet. Grow that sheet once and keep the question intact.
                if (heights[i] > capacity) { page.classList.add('wsg-generator__paper--oversize'); }
                used += heights[i];
            });
            pages.forEach((sheet, i) => {
                sheet.querySelector('.wsg-paper__page-number').textContent = pageLabel(i + 1, pages.length);
            });
        }

        let layoutFrame = 0;
        function schedulePagination() {
            if (layoutFrame || !rows.length) { return; }
            layoutFrame = requestAnimationFrame(() => {
                layoutFrame = 0;
                paginate();
            });
        }

        function showPreview(next) {
            preview = next;
            if (scramble) {
                rows = [];
                shuffle.disabled = true;
                clearPages();
            }
            const showingSample = next === 'sample';
            guide.hidden = showingSample;
            content.hidden = !showingSample;
            content.replaceChildren();
            if (showingSample) { content.append(template.content.cloneNode(true)); }
            guide.querySelector('[data-wsg-initial]').hidden = next !== 'empty';
            guide.querySelector('[data-wsg-pending]').hidden = next !== 'pending';
            summary.textContent = showingSample ? root.dataset.wsgSampleLabel : '';
        }

        function clearFieldError(field) {
            const id = field.dataset.wsgErrorId;
            if (!id) { return; }
            form.querySelector('#' + CSS.escape(id))?.remove();
            field.removeAttribute('aria-invalid');
            const described = field.getAttribute('aria-describedby').split(' ').filter(value => value !== id).join(' ');
            if (described) { field.setAttribute('aria-describedby', described); }
            else { field.removeAttribute('aria-describedby'); }
            delete field.dataset.wsgErrorId;
        }

        function invalidate(next) {
            activeAction = null;
            revision++;
            if (controller) { controller.abort(); }
            controller = null;
            validation = next;
            submit.disabled = false;
            if (scramble) {
                submit.firstChild.textContent = idleLabel;
                shuffle.textContent = shuffleLabel;
                shuffle.disabled = !rows.length;
            }
            form.removeAttribute('aria-busy');
            form.querySelectorAll('[data-wsg-error-id]').forEach(clearFieldError);
            error.textContent = '';
            status.textContent = '';
        }

        function showErrors(errors, fallback) {
            const groups = new Map();
            for (const item of errors) {
                const name = String(item.field || '').replace(/^generator_config\./, '')
                    .replace(/^source_lines(?:\[\d+\])?$/, 'words');
                const field = fields.namedItem(name);
                if (!field) {
                    error.textContent = item.message || fallback;
                    continue;
                }
                if (!groups.has(field)) {
                    const group = document.createElement('div');
                    group.className = 'wsg-generator__error';
                    group.dataset.wsgFieldErrors = '';
                    group.id = root.id + '-error-' + name;
                    const label = document.createElement('strong');
                    label.textContent = root.dataset.wsgErrorsLabel;
                    const list = document.createElement('ul');
                    group.append(label, list);
                    field.after(group);
                    field.dataset.wsgErrorId = group.id;
                    field.setAttribute('aria-invalid', 'true');
                    field.setAttribute('aria-describedby', [field.getAttribute('aria-describedby'), group.id].filter(Boolean).join(' '));
                    groups.set(field, list);
                }
                const entry = document.createElement('li');
                entry.textContent = item.message;
                groups.get(field).append(entry);
            }
            if (!errors.length) { error.textContent = fallback; }
            const first = form.querySelector('[aria-invalid="true"]');
            if (first && document.activeElement === first) {
                status.textContent = root.dataset.wsgErrorsLabel;
            } else if (first) {
                first.focus();
            }
        }

        // Text controls also emit change on blur, potentially when focusing an error.
        let editedValues = new WeakMap();
        function edit(event) {
            const field = event.target;
            const value = field.type === 'checkbox' ? field.checked : field.value;
            if (event.type === 'change' && editedValues.get(field) === value) {
                editedValues.delete(field);
                return;
            }
            if (event.type === 'input') { editedValues.set(field, value); }
            if (scramble && field !== words) {
                syncPaper();
                schedulePagination();
                // A pending draw remains compatible; newer presentation always wins.
                if (validation === 'invalid') { clearFieldError(field); }
                else if (validation !== 'validating') { invalidate('dirty'); }
                return;
            }
            invalidate('dirty');
            const config = configuration();
            const lines = displayLines();
            const matchesSample = preview === 'sample' &&
                lines.length === sample.words.length &&
                lines.every((word, i) => word === sample.words[i]) &&
                Object.keys(config).every(key => config[key] === sample.config[key]);
            if (!matchesSample) {
                showPreview(lines.length ? 'pending' : 'empty');
            }
            syncPaper();
        }

        form.addEventListener('input', edit);
        // Some controls or integrations dispatch change without an input event.
        form.addEventListener('change', edit);
        root.querySelector('[data-wsg-reset]').addEventListener('click', function () {
            invalidate('idle');
            editedValues = new WeakMap();
            form.reset();
            showPreview('empty');
            syncPaper();
            title.focus();
        });

        function loadSample() {
            if (scramble && activeAction === 'sample') { return; }
            invalidate('dirty');
            editedValues = new WeakMap();
            words.value = sample.words.join('\n');
            title.value = sample.title;
            if (sample.config) {
                fields.rows.value = sample.config.rows;
                fields.columns.value = sample.config.columns;
                fields.diagonals.checked = sample.config.diagonals;
            }
            if (scramble) {
                showPreview('pending');
                syncPaper();
                if (guide.contains(this)) { title.focus(); }
                requestWorksheet('sample');
                return;
            }
            showPreview('sample');
            syncPaper();
            if (guide.contains(this)) { title.focus(); }
        }

        root.querySelectorAll('[data-wsg-sample]').forEach(button => button.addEventListener('click', loadSample));

        form.addEventListener('submit', event => {
            event.preventDefault();
            requestWorksheet('create');
        });
        if (scramble) {
            shuffle.addEventListener('click', () => requestWorksheet('shuffle'));
            const panel = root.querySelector('.wsg-generator__settings');
            function checkPanelFit() {
                const inset = parseFloat(getComputedStyle(panel).top);
                panel.toggleAttribute('data-wsg-sticky-fit',
                    panel.getBoundingClientRect().height + inset + 16 <= document.documentElement.clientHeight);
            }
            let lastWidth = paper.getBoundingClientRect().width;
            const narrowColumns = window.matchMedia('(max-width: 480px)');
            let wasNarrow = narrowColumns.matches;
            function checkPaperSize(fontChanged = false) {
                const width = paper.getBoundingClientRect().width;
                if (fontChanged || width !== lastWidth || wasNarrow !== narrowColumns.matches) {
                    lastWidth = width;
                    wasNarrow = narrowColumns.matches;
                    schedulePagination();
                }
            }
            new ResizeObserver(() => checkPaperSize()).observe(paper);
            new ResizeObserver(checkPanelFit).observe(panel);
            layoutUpdates.set(root, fontChanged => {
                checkPanelFit();
                checkPaperSize(fontChanged);
            });
            checkPanelFit();
        }

        async function requestWorksheet(action) {
            if (validation === 'validating') { return; }
            invalidate('validating');
            activeAction = action;
            const current = revision;
            const submittedTitle = title.value;
            controller = window.AbortController ? new AbortController() : null;
            submit.disabled = true;
            form.setAttribute('aria-busy', 'true');
            const loading = action === 'shuffle' ? root.dataset.wsgShuffling : root.dataset.wsgCreating;
            status.textContent = scramble ? loading : root.dataset.wsgValidating;
            if (scramble) {
                shuffle.disabled = true;
                if (action === 'shuffle') { shuffle.textContent = loading; }
                submit.firstChild.textContent = loading;
            }
            try {
                const response = await window.fetch(root.dataset.wsgEndpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    signal: controller ? controller.signal : undefined,
                    body: JSON.stringify({
                        generator_id: root.dataset.wsgGenerator,
                        title: submittedTitle,
                        source_lines: words.value.split('\n'),
                        case_mode: fields.case_mode.value,
                        theme_id: fields.theme_id.value,
                        generator_config: configuration(),
                        ...(action === 'shuffle' ? { previous_student_tokens: rows.map(row => row.scrambled) } : {})
                    })
                });
                const body = await response.json();
                if (current !== revision) { return; }
                if (response.ok && scramble) {
                    const next = body.layout?.rows;
                    if (body.generator_id !== 'word-scramble' || body.schema_version !== 1 ||
                        body.layout.type !== 'word-scramble' || !Array.isArray(next) || !next.length ||
                        next.length !== displayLines().length || next.length !== body.item_count ||
                        !next.every((row, i) => row.number === i + 1 && typeof row.scrambled === 'string' && /^[A-Z]{2,30}$/.test(row.scrambled))) {
                        throw new Error();
                    }
                    rows = next;
                    preview = 'ready';
                    summary.textContent = action === 'sample' ? root.dataset.wsgSampleLabel : '';
                    validation = 'valid';
                    paginate();
                    status.textContent = body.message;
                } else if (response.ok && body.valid === true) {
                    validation = 'valid';
                    status.textContent = root.dataset.wsgValid;
                } else {
                    const errors = body.data && body.data.errors;
                    validation = 'invalid';
                    status.textContent = '';
                    const submittedErrors = Array.isArray(errors) ? errors : [];
                    const currentErrors = scramble && title.value !== submittedTitle
                        ? submittedErrors.filter(issue => issue.field !== 'title') : submittedErrors;
                    if (submittedErrors.length && !currentErrors.length) {
                        status.textContent = guide.querySelector('[data-wsg-pending]').textContent;
                    } else {
                        showErrors(currentErrors, body.message || root.dataset.wsgUnavailable);
                    }
                }
            } catch {
                if (current === revision) {
                    validation = 'network-error';
                    status.textContent = '';
                    error.textContent = root.dataset.wsgUnavailable;
                }
            } finally {
                if (current === revision) {
                    activeAction = null;
                    controller = null;
                    if (scramble) {
                        submit.firstChild.textContent = idleLabel;
                        shuffle.textContent = shuffleLabel;
                        shuffle.disabled = !rows.length;
                    }
                    submit.disabled = false;
                    form.removeAttribute('aria-busy');
                }
            }
        }

        submit.disabled = false;
        syncPaper();
        if (displayLines().length) { showPreview('pending'); }
    }

    document.querySelectorAll(selector).forEach(init);
    window.addEventListener('resize', refreshLayouts);
    document.fonts?.addEventListener('loadingdone', refreshLayouts);

    function attachElementor() {
        const hooks = window.elementorFrontend && window.elementorFrontend.hooks;
        if (!hooks) { return; }
        hooks.addAction('frontend/element_ready/widget', scope => {
            scope[0].querySelectorAll(selector).forEach(init);
        });
        window.removeEventListener('elementor/frontend/init', attachElementor);
    }

    window.addEventListener('elementor/frontend/init', attachElementor);
    attachElementor();
}());
