// Loaded only by the standalone CLI browser fixture. No live REST requests.
(async function () {
    'use strict';

    const widths = [320, 375, 768, 1024, 1280, 1440];
    if (window === window.top) {
        const source = '<!doctype html>' + document.documentElement.outerHTML;
        const report = document.createElement('pre');
        document.body.replaceChildren(report);
        for (const width of widths) {
            const frame = document.createElement('iframe');
            frame.width = width;
            frame.height = 2400;
            frame.srcdoc = source;
            const finished = new Promise(resolve => {
                window.addEventListener('message', event => resolve(event.data), { once: true });
            });
            document.body.append(frame);
            const result = await finished;
            report.textContent += width + ' px: ' + result + '\n';
            frame.remove();
        }
        return;
    }

    function check(value, message) {
        if (!value) { throw new Error(message); }
    }
    const tick = () => new Promise(resolve => setTimeout(resolve, 0));
    const requests = [];
    // Ignore cancellation to exercise revision guards independently of browser support.
    if (innerWidth <= 768) { window.AbortController = undefined; }
    window.fetch = (url, options) => new Promise((resolve, reject) => requests.push({ resolve, reject, body: JSON.parse(options.body) }));

    try {
        const roots = Array.from(document.querySelectorAll('[data-wsg-generator]'));
        for (const root of roots) {
            const get = selector => root.querySelector(selector);
            const form = get('form');
            const fields = form.elements;
            const paper = get('[data-wsg-paper]');
            const sample = get('[data-wsg-sample]');
            const guide = get('[data-wsg-guide]');
            const content = get('[data-wsg-content]');
            const submit = () => form.dispatchEvent(new Event('submit', { cancelable: true }));
            const edit = (name, value) => {
                fields[name].value = value;
                fields[name].dispatchEvent(new Event('input', { bubbles: true }));
            };
            const status = get('[data-wsg-status]');
            const error = get('[data-wsg-error]');
            const reset = () => get('[data-wsg-reset]').click();
            const send = (req, ok, body) => req.resolve({ ok, json: async () => body });
            const box = paper.getBoundingClientRect();
            check(Math.abs(box.height - box.width * 11 / 8.5) < 1, 'Letter dimensions');
            paper.dataset.wsgPaperSize = 'a4';
            const a4 = paper.getBoundingClientRect();
            check(Math.abs(a4.height - a4.width * 297 / 210) < 1, 'A4 dimensions');
            paper.dataset.wsgPaperSize = 'letter';
            check(document.documentElement.scrollWidth <= innerWidth, 'Viewport overflow');
            check(!guide.hidden && !content.childElementCount && !status.textContent, 'Initial state');
            check(guide.querySelector('button').getBoundingClientRect().height > 0, 'Empty action visible');
            const before = requests.length;
            guide.querySelector('button').click();
            check(document.activeElement === fields.title, 'Focus after empty action');
            const words = fields.words.value.split('\n');
            check(words.length === 6 && fields.title.value && get('[data-wsg-count]').textContent.startsWith('6 / '), 'Loaded inputs');
            check(guide.hidden && !content.hidden && get('[data-wsg-summary]').textContent === 'Sample worksheet', 'Sample label');
            if (fields.rows) {
                check(get('.wsg-paper__grid').children.length === fields.rows.value * fields.columns.value, 'Grid geometry');
                const bank = Array.from(get('.wsg-paper__bank').children, el => el.textContent.slice(2));
                check(JSON.stringify(bank) === JSON.stringify(words), 'Word bank');
                for (const name of ['rows', 'columns', 'diagonals']) {
                    if (name === 'diagonals') { fields.diagonals.click(); } else { edit(name, 10); }
                    check(!content.childElementCount, 'Grid edit ' + name);
                    sample.click();
                }
            } else {
                const rows = Array.from(content.querySelectorAll('.wsg-paper__scramble-row'));
                check(rows.length === words.length && rows.every((row, i) => row.firstElementChild.textContent === (i + 1) + '.' && row.lastElementChild.textContent === ''), 'Blank numbered rows');
            }
            for (const theme of ['botanical', 'plain', 'orbit']) {
                edit('theme_id', theme);
                check(paper.classList.contains('wsg-generator__paper--theme-' + theme), 'Live theme');
                for (const art of ['orbit', 'botanical']) {
                    check((get('[data-wsg-theme="' + art + '"]').getBoundingClientRect().width > 0) === (art === theme), 'Visible illustration');
                }
            }
            edit('title', 'New title');
            edit('case_mode', 'lower');
            check(get('[data-wsg-title]').textContent === 'New title' && getComputedStyle(get('[data-wsg-case-text]')).textTransform === 'lowercase', 'Presentation retains sample');
            sample.click();
            check(fields.case_mode.value === 'lower' && requests.length === before, 'Sample preserves presentation');
            submit();
            submit();
            check(requests.length === before + 1, 'Duplicate prevented');
            const first = requests.at(-1);
            edit('words', 'Custom');
            check(!content.childElementCount && !get('[data-wsg-pending]').hidden, 'Custom pending');
            submit();
            const second = requests.at(-1);
            first.reject(new Error('late network error'));
            await tick();
            check(form.hasAttribute('aria-busy') && !error.textContent, 'Old cleanup ignored');
            send(second, true, { valid: true });
            await tick();
            check(status.textContent === root.dataset.wsgValid && !content.childElementCount, 'Custom success');
            submit();
            const obsolete = requests.at(-1);
            sample.click();
            submit();
            send(requests.at(-1), true, { valid: true });
            await tick();
            send(obsolete, false, { data: { errors: [{ message: 'obsolete' }] } });
            await tick();
            check(!error.textContent && status.textContent === root.dataset.wsgValid && !content.hidden, 'Late HTTP failure ignored');
            submit();
            const clearing = requests.at(-1);
            edit('words', '');
            send(clearing, true, { valid: true });
            await tick();
            check(!status.textContent && !get('[data-wsg-initial]').hidden && get('[data-wsg-count]').textContent.startsWith('0 / '), 'Clear during validation');
            edit('words', 'Apple\n\nMango\nAPPLE');
            submit();
            const exact = requests.at(-1);
            check(JSON.stringify(exact.body.source_lines) === JSON.stringify(['Apple', '', 'Mango', 'APPLE']), 'Exact blank-line payload');
            send(exact, false, { data: { errors: [{ field: 'source_lines', line: 4, duplicate_of: 1, message: 'Line 4: This entry duplicates line 1.' }] } });
            await tick();
            check(get('[data-wsg-field-errors] li').textContent === 'Line 4: This entry duplicates line 1.', 'Exact duplicate feedback');
            submit();
            requests.at(-1).reject(new Error('offline'));
            await tick();
            check(error.textContent === root.dataset.wsgUnavailable && !form.hasAttribute('aria-busy') && !get('[type="submit"]').disabled, 'Current network failure releases validation');
            edit('words', 'Orange');
            submit();
            send(requests.at(-1), true, { valid: true });
            await tick();
            check(!error.textContent && status.textContent === root.dataset.wsgValid, 'Retry after network failure');
            const badWords = 'Apple\n\nMixed123\n APPLE ';
            edit('words', badWords);
            submit();
            const failed = requests.at(-1);
            check(failed.body.source_lines.join('\n') === badWords, 'Raw lines and blank positions submitted');
            const issues = [
                { field: 'source_lines', message: 'Line 3: Use English letters and spaces only.' },
                { field: 'source_lines', message: 'Line 4: This entry duplicates line 1.' }
            ];
            send(failed, false, { data: { errors: issues } });
            await tick();
            const group = get('[data-wsg-field-errors]');
            check(Array.from(group.querySelectorAll('li')).every((li, i) => li.textContent === issues[i].message) && group.querySelectorAll('li').length === 2, 'Line-numbered error list');
            check(fields.words.value === badWords && document.activeElement === fields.words && fields.words.getAttribute('aria-invalid') === 'true', 'Actionable failure and focus');
            check(fields.words.getAttribute('aria-describedby').includes(group.id) && !content.childElementCount, 'Error association and pending preview');
            check(!roots.find(other => other !== root).querySelector('[aria-invalid]'), 'Isolated errors');
            reset();
            check(!get('[data-wsg-field-errors]') && !fields.words.hasAttribute('aria-invalid') && fields.words.getAttribute('aria-describedby').endsWith('-help'), 'Reset clears only error descriptions');
            submit();
            const late = requests.at(-1);
            reset();
            late.reject(new Error('late after reset'));
            await tick();
            check(document.activeElement === fields.title && !content.childElementCount && !error.textContent && !status.textContent && !fields.words.value && !fields.title.value && fields.theme_id.value === 'orbit' && fields.case_mode.value === 'upper', 'Reset');
            check(Array.from(root.querySelectorAll('[data-wsg-action]')).every(button => button.disabled), 'Unavailable actions');
            check(!roots.find(other => other !== root).querySelector('[name="words"]').value, 'Instance isolation');
        }
        // Simulate the installed Elementor widget-ready callback after initial page load.
        let ready;
        window.elementorFrontend = { hooks: { addAction(name, callback) {
            if (name === 'frontend/element_ready/widget') { ready = callback; }
        } } };
        window.dispatchEvent(new Event('elementor/frontend/init'));
        const widget = document.createElement('div');
        const clone = document.querySelector('#late-widget').content.firstElementChild.cloneNode(true);
        document.body.append(widget);
        widget.append(clone);
        const ids = Array.from(document.querySelectorAll('[id]'), el => el.id);
        check(new Set(ids).size === ids.length, 'Distinct widget IDs');
        ready([widget]);
        ready([widget]);
        clone.querySelector('[data-wsg-sample]').click();
        check(clone.querySelector('[name="words"]').value.split('\n').length === 6, 'Late widget initialized');
        const before = requests.length;
        clone.querySelector('form').dispatchEvent(new Event('submit', { cancelable: true }));
        check(requests.length === before + 1, 'Widget initialized only once');
        parent.postMessage('PASS', '*');
    } catch (error) {
        parent.postMessage('FAIL ' + error.message, '*');
    }
}());
