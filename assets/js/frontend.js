(function () {
    'use strict';

    const selector = '.wsg-generator[data-wsg-generator]';
    const initialized = new WeakSet();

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
        let preview = 'empty';
        let validation = 'idle';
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

        function showPreview(next) {
            preview = next;
            const showingSample = next === 'sample';
            guide.hidden = showingSample;
            content.hidden = !showingSample;
            content.replaceChildren();
            if (showingSample) { content.append(template.content.cloneNode(true)); }
            guide.querySelector('[data-wsg-initial]').hidden = next !== 'empty';
            guide.querySelector('[data-wsg-pending]').hidden = next !== 'pending';
            summary.textContent = showingSample ? root.dataset.wsgSampleLabel : '';
        }

        function invalidate(next) {
            revision++;
            if (controller) { controller.abort(); }
            controller = null;
            validation = next;
            submit.disabled = false;
            form.removeAttribute('aria-busy');
            form.querySelectorAll('[data-wsg-error-id]').forEach(field => {
                field.removeAttribute('aria-invalid');
                const described = field.getAttribute('aria-describedby').split(' ')
                    .filter(id => id !== field.dataset.wsgErrorId).join(' ');
                if (described) { field.setAttribute('aria-describedby', described); }
                else { field.removeAttribute('aria-describedby'); }
                delete field.dataset.wsgErrorId;
            });
            form.querySelectorAll('[data-wsg-field-errors]').forEach(group => group.remove());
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
            invalidate('dirty');
            editedValues = new WeakMap();
            words.value = sample.words.join('\n');
            title.value = sample.title;
            if (sample.config) {
                fields.rows.value = sample.config.rows;
                fields.columns.value = sample.config.columns;
                fields.diagonals.checked = sample.config.diagonals;
            }
            showPreview('sample');
            syncPaper();
            if (guide.contains(this)) { title.focus(); }
        }

        root.querySelectorAll('[data-wsg-sample]').forEach(button => button.addEventListener('click', loadSample));

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (validation === 'validating') { return; }
            invalidate('validating');
            const current = revision;
            controller = window.AbortController ? new AbortController() : null;
            submit.disabled = true;
            form.setAttribute('aria-busy', 'true');
            status.textContent = root.dataset.wsgValidating;
            try {
                const response = await window.fetch(root.dataset.wsgEndpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    signal: controller ? controller.signal : undefined,
                    body: JSON.stringify({
                        generator_id: root.dataset.wsgGenerator,
                        title: title.value,
                        source_lines: words.value.split('\n'),
                        case_mode: fields.case_mode.value,
                        theme_id: fields.theme_id.value,
                        generator_config: configuration()
                    })
                });
                const body = await response.json();
                if (current !== revision) { return; }
                if (response.ok && body.valid === true) {
                    validation = 'valid';
                    status.textContent = root.dataset.wsgValid;
                } else {
                    const errors = body.data && body.data.errors;
                    validation = 'invalid';
                    status.textContent = '';
                    showErrors(Array.isArray(errors) ? errors : [], body.message || root.dataset.wsgUnavailable);
                }
            } catch {
                if (current === revision) {
                    validation = 'network-error';
                    status.textContent = '';
                    error.textContent = root.dataset.wsgUnavailable;
                }
            } finally {
                if (current === revision) {
                    controller = null;
                    submit.disabled = false;
                    form.removeAttribute('aria-busy');
                }
            }
        });

        submit.disabled = false;
        syncPaper();
        if (displayLines().length) { showPreview('pending'); }
    }

    document.querySelectorAll(selector).forEach(init);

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
