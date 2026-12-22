// Loaded only by the standalone CLI browser fixture. No live REST requests.
(async function () {
    'use strict';

    const widths = [320, 360, 375, 390, 414, 480, 768, 1024, 1280, 1440];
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
                function onResult(event) {
                    if (event.source !== frame.contentWindow || typeof event.data !== 'string' ||
                        (event.data !== 'PASS' && !event.data.startsWith('FAIL '))) { return; }
                    window.removeEventListener('message', onResult);
                    resolve(event.data);
                }
                window.addEventListener('message', onResult);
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
    function inside(box, outer) {
        return box.left >= outer.left - 1 && box.right <= outer.right + 1 &&
            box.top >= outer.top - 1 && box.bottom <= outer.bottom + 1;
    }

    function overlaps(a, b) {
        return a.left < b.right - 1 && b.left < a.right - 1 &&
            a.top < b.bottom - 1 && b.top < a.bottom - 1;
    }

    function textBoxes(element) {
        const range = document.createRange();
        range.selectNodeContents(element);
        return [...range.getClientRects()].filter(box => box.width && box.height);
    }

    function checkToolbar(root, translated = false) {
        const panel = root.querySelector('.wsg-generator__preview');
        const buttons = [...panel.querySelectorAll('[data-wsg-action]')];
        const boxes = buttons.map(button => button.getBoundingClientRect());
        const labels = buttons.map(textBoxes);
        const [shuffle, print, worksheet, key] = boxes;
        const panelBox = panel.getBoundingClientRect();
        buttons.forEach((button, i) => {
            const info = root.dataset.wsgGenerator + ' ' + button.textContent;
            check(button.disabled && boxes[i].height >= 44 && inside(boxes[i], panelBox), 'Toolbar target: ' + info);
            check(button.scrollWidth <= button.clientWidth + 1 && labels[i].length &&
                labels[i].every(text => inside(text, boxes[i])), 'Button label fit: ' + info);
            boxes.slice(0, i).forEach((other, j) => {
                check(!overlaps(other, boxes[i]) && !labels[j].some(a => labels[i].some(b => overlaps(a, b))), 'Toolbar collision: ' + info);
            });
        });
        const narrow = panel.clientWidth <= 30 * parseFloat(getComputedStyle(document.documentElement).fontSize);
        if (narrow) {
            const downloads = panel.querySelector('.wsg-generator__downloads');
            const style = getComputedStyle(downloads);
            const available = downloads.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            check(Math.abs(worksheet.width - available) <= 1 && Math.abs(key.width - available) <= 1 &&
                Math.abs(key.top - worksheet.bottom - parseFloat(style.rowGap)) <= 1, 'Full-width stacked download rows');
            check(panel.querySelector('h3').getBoundingClientRect().bottom <= shuffle.top &&
                worksheet.top >= Math.max(shuffle.bottom, print.bottom), 'Heading and action rows');
            if (!translated && panel.clientWidth >= 290) { check(Math.abs(shuffle.top - print.top) < 1, 'Adjacent English actions'); }
        } else {
            check(Math.abs(worksheet.top - key.top) <= 1, 'Wide downloads share a row');
        }
        check(document.documentElement.scrollWidth <= innerWidth, 'Document width during toolbar audit');
    }

    function checkComponents(root) {
        const settings = root.querySelector('aside').getBoundingClientRect();
        const controls = root.querySelectorAll('aside button, aside select, [type="number"], [data-wsg-count], [data-wsg-field-errors], .wsg-generator__preview-top h3, .wsg-paper__footer');
        const canvas = document.createElement('canvas').getContext('2d');
        for (const control of controls) {
            const box = control.getBoundingClientRect();
            const limit = control.closest('aside') ? settings : root.querySelector('.wsg-generator__preview').getBoundingClientRect();
            const label = control.name || control.textContent.trim();
            check(inside(box, limit) && control.scrollWidth <= control.clientWidth + 1, 'Component fit: ' + label);
            if (control.matches('select, input')) {
                const style = getComputedStyle(control);
                canvas.font = style.font;
                const text = control.selectedOptions?.[0].text || control.value;
                const width = control.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
                check(canvas.measureText(text).width + 15 <= width + 1, 'Native control text and arrow fit: ' + label);
            } else {
                check(textBoxes(control).every(text => inside(text, box)), 'Component text fit: ' + label);
            }
        }
    }

    function testResponsiveControls(root) {
        const theme = document.createElement('style');
        theme.textContent = '[type=button], [type=submit], button { white-space: nowrap; }';
        document.head.append(theme);
        const buttons = [...root.querySelectorAll('[data-wsg-action]')];
        const originals = buttons.map(button => button.textContent);
        const error = root.querySelector('[data-wsg-error]');
        error.textContent = 'Line 20: This entry duplicates an earlier word. Please enter a different word or phrase.';
        check(textBoxes(error).every(box => inside(box, error.getBoundingClientRect())), 'Wrapped validation feedback');
        error.textContent = '';
        checkToolbar(root);
        checkComponents(root);
        if (innerWidth >= 1024) {
            root.style.width = '375px';
            checkToolbar(root);
            checkComponents(root);
        }
        const translations = ['Buchstaben erneut mischen', 'Das vollständige Arbeitsblatt drucken',
            'Das vollständige Arbeitsblatt als PDF herunterladen', 'Den vollständigen Lösungsschlüssel als PDF herunterladen'];
        buttons.forEach((button, i) => { button.textContent = translations[i]; });
        document.documentElement.style.fontSize = '125%';
        checkToolbar(root, true);
        document.documentElement.style.fontSize = '';
        buttons.forEach((button, i) => { button.textContent = originals[i]; });
        root.style.width = '';
        theme.remove();
    }

    const tick = () => new Promise(resolve => setTimeout(resolve, 0));
    const requests = [];
    // Ignore cancellation to exercise revision guards independently of browser support.
    if (innerWidth <= 768) { window.AbortController = undefined; }
    window.fetch = (url, options) => new Promise((resolve, reject) => requests.push({ url, resolve, reject, body: JSON.parse(options.body) }));

    try {
        const roots = Array.from(document.querySelectorAll('[data-wsg-generator]'));
        check(roots.map(root => root.dataset.wsgGenerator).join() === 'word-scramble,word-search', 'Both generator fixtures present');
        for (const root of roots) {
            testResponsiveControls(root);
            if (root.dataset.wsgGenerator === 'word-scramble') {
                await testScramble(root, requests, check, tick);
                continue;
            }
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
            check(first.url.endsWith('/validate'), 'Search posts to validation endpoint');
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
        const before = requests.length;
        clone.querySelector('[data-wsg-sample]').click();
        check(clone.querySelector('[name="words"]').value.split('\n').length === 6, 'Late widget initialized');
        clone.querySelector('form').dispatchEvent(new Event('submit', { cancelable: true }));
        check(requests.length === before + 1, 'Widget initialized only once');
        parent.postMessage('PASS', '*');
    } catch (error) {
        parent.postMessage('FAIL ' + error.message, '*');
    }
}());
