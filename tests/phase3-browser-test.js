// Shared responsive controls, Search feedback and delayed requests.
async function testShared(roots, requests, check, tick) {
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
        const primary = root.querySelector('[type=submit]');
        const label = primary.querySelector('[data-wsg-submit-label]');
        const idle = label.textContent;
        const height = primary.getBoundingClientRect().height;
        for (const text of [root.dataset.wsgCreating, root.dataset.wsgShuffling, 'Das vollständige Arbeitsblatt wird vorbereitet']) {
            label.textContent = text;
            check(primary.scrollWidth <= primary.clientWidth + 1 &&
                textBoxes(primary).every(rect => inside(rect, primary.getBoundingClientRect())), 'Loading text bounds');
            if (text === root.dataset.wsgCreating) { check(Math.abs(primary.getBoundingClientRect().height-height) <= 1, 'Stable loading height'); }
        }
        label.textContent = idle;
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

    const cases = window.wsgSearchCases;
    for (const root of roots) {
        testResponsiveControls(root);
        const input = root.querySelector('[name=title]');
        const heading = root.querySelector('[data-wsg-title]');
        const change = value => {
            input.value = value;
            input.dispatchEvent(new Event('input', {bubbles:true}));
        };
        const literal = "A &amp; B -'\".,:;!?&()/#+";
        change(literal);
        check(heading.textContent === literal && !heading.children.length, 'Literal punctuation and entities');
        for (const bad of ['🌙'.repeat(46) + ' A', 'A اردو', 'é', '“x”', 'a\nb', '\t', '\u00a0', '\u200b', '\u202e', '<b>', '@']) {
            change(bad);
            check(input.value === bad && input.getAttribute('aria-invalid') === 'true' &&
                input.nextElementSibling.textContent.includes(root.dataset.wsgTitleUnsupported) &&
                heading.textContent === literal, 'Unsupported draft remains editable');
        }
        const limit = 'W'.repeat(46) + ' A';
        change('  ' + limit.replace(' ', '    ') + ' ');
        check(heading.textContent === limit && !input.hasAttribute('aria-invalid'), '48 normalized ASCII characters');
        change(limit + 'B');
        check(heading.textContent === limit && input.value.endsWith('B') && input.getAttribute('aria-invalid') === 'true' &&
            input.getAttribute('aria-describedby').includes(input.dataset.wsgErrorId), 'Invalid draft stays off paper');
        change('');
        check(!heading.textContent && !input.hasAttribute('aria-invalid') && !requests.length, 'Title correction without POST');
    }
    const root = roots[1];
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
    async function load(button) {
        const start = requests.length;
        button.click();
        check(requests.length === start + 1 && requests.at(-1).url.endsWith('/generate'), 'One sample generation');
        send(requests.at(-1), true, cases.sample);
        await tick();
    }
    await load(guide.querySelector('button'));
    check(document.activeElement === fields.title, 'Focus after empty action');
    const words = fields.words.value.split('\n');
    check(words.length === 6 && fields.title.value && get('[data-wsg-count]').textContent.startsWith('6 / '), 'Loaded inputs');
    check(guide.hidden && !content.hidden && get('[data-wsg-summary]').textContent === 'Sample worksheet', 'Sample label');
    check(root.querySelectorAll('.wsg-paper__grid td').length === fields.rows.value * fields.columns.value, 'Grid geometry');
    const bank = Array.from(root.querySelectorAll('.wsg-paper__bank li'), el => el.textContent);
    check(JSON.stringify(bank) === JSON.stringify(words), 'Word bank');
    for (const name of ['rows', 'columns', 'diagonals']) {
        if (name === 'diagonals') { fields.diagonals.click(); } else { edit(name, 10); }
        check(!content.childElementCount, 'Grid edit ' + name);
        await load(sample);
    }
    const presentationStart = requests.length;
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
    check(requests.length === presentationStart, 'Presentation does not generate');
    await load(sample);
    check(fields.case_mode.value === 'upper', 'Sample restores uppercase');
    const before = requests.length;
    submit();
    submit();
    check(requests.length === before + 1, 'Duplicate prevented');
    const first = requests.at(-1);
    check(first.url.endsWith('/generate'), 'Search posts to generation endpoint');
    edit('words', 'Custom');
    check(!content.childElementCount && !get('[data-wsg-pending]').hidden, 'Custom pending');
    submit();
    const second = requests.at(-1);
    first.reject(new Error('late network error'));
    await tick();
    check(form.hasAttribute('aria-busy') && !error.textContent, 'Old cleanup ignored');
    send(second, true, cases.custom);
    await tick();
    check(status.textContent === cases.custom.message && !!get('.wsg-paper__grid'), 'Custom success');
    submit();
    const obsolete = requests.at(-1);
    sample.click();
    submit();
    send(requests.at(-1), true, cases.sample);
    await tick();
    send(obsolete, false, { data: { errors: [{ message: 'obsolete' }] } });
    await tick();
    check(!error.textContent && status.textContent === cases.sample.message && !content.hidden, 'Late HTTP failure ignored');
    submit();
    const clearing = requests.at(-1);
    edit('words', '');
    send(clearing, true, cases.sample);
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
    send(requests.at(-1), true, cases.retry);
    await tick();
    check(!error.textContent && status.textContent === cases.retry.message, 'Retry after network failure');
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
    const lateStart = requests.length;
    clone.querySelector('[data-wsg-sample]').click();
    check(clone.querySelector('[name="words"]').value.split('\n').length === 6, 'Late widget initialized');
    clone.querySelector('form').dispatchEvent(new Event('submit', { cancelable: true }));
    check(requests.length === lateStart + 1, 'Widget initialized only once');
    send(requests.at(-1), true, window.wsgCases.sample.create);
    await tick();
    check(clone.querySelectorAll('ol li').length === 6, 'Late Scramble result');
    await testBranding(ready, requests, check, send, tick);
}

// These templates are real PHP shortcode renders using the branding filter.
async function testBranding(ready, requests, check, send, tick) {
    const settle = () => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    const colors = {short:'rgb(35, 75, 139)', medium:'rgb(37, 37, 37)', maximum:'rgb(18, 99, 83)', unicode:'rgb(84, 100, 109)'};
    const labels = {short:'Lab', medium:'M'.repeat(20), maximum:'W'.repeat(32), unicode:'Worksheet Studio'};
    const rect = el => el.getBoundingClientRect();
    for (const slug of ['word-search', 'word-scramble']) {
        const search = slug === 'word-search';
        for (const [key, text] of Object.entries(labels)) {
            const host = document.createElement('div');
            const root = document.querySelector('#brand-' + key + '-' + slug).content.firstElementChild.cloneNode(true);
            const get = selector => root.querySelector(selector);
            host.append(root);
            document.body.append(host);
            ready([host]);
            ready([host]);
            const fields = get('form').elements;
            const edit = (name, value) => {
                fields[name].value = value;
                fields[name].dispatchEvent(new Event('input',{bubbles:true}));
            };
            const assertSheets = generated => {
                const sheets = [...root.querySelectorAll('.wsg-generator__paper')];
                check(sheets.length > 0 && (generated || sheets.length === 1), 'Expected visible branded sheets');
                sheets.forEach((sheet, i) => {
                    const footer = sheet.querySelector('.wsg-paper__footer');
                    check(footer?.offsetHeight && sheet.offsetWidth && sheet.querySelectorAll('.wsg-paper__brand').length === 1,
                        'One rendered footer brand per sheet');
                    const brand = footer.firstElementChild;
                    const parts = [...footer.children];
                    const where = [slug,key,i,generated,innerWidth,document.documentElement.style.fontSize].join(' ');
                    check(brand.offsetWidth && brand.offsetHeight && getComputedStyle(brand).visibility === 'visible' &&
                        brand.textContent === text && getComputedStyle(brand).color === colors[key] &&
                        getComputedStyle(footer.lastElementChild).color === 'rgb(84, 100, 109)', 'Brand ' + where);
                    check(parts.length === (generated ? 3 : 2) && (!generated ||
                        (parts[1].textContent === 'Page ' + (i+1) + ' of ' + sheets.length &&
                        Math.abs(rect(parts[1]).left + rect(parts[1]).right - rect(sheet).left - rect(sheet).right) < 2)), 'Numbering ' + where);
                    check(rect(footer).bottom <= rect(sheet).bottom + 1 && footer.scrollWidth <= footer.clientWidth + 1 &&
                        parts.every((part,j) => part.scrollWidth <= part.clientWidth+1 && (!j || rect(parts[j-1]).right <= rect(part).left+1)),
                        'Brand containment ' + where + ' ' + (rect(footer).bottom-rect(sheet).bottom));
                    for (const item of sheet.querySelectorAll('li, .wsg-paper__viewport, .wsg-paper__bank-title')) {
                        if (item.offsetHeight) { check(rect(item).bottom <= rect(footer).top+1, 'Footer clearance ' + where); }
                    }
                    if (generated && search) {
                        const bank = sheet.querySelector('.wsg-paper__bank');
                        check(bank && (!bank.children.length || bank.offsetHeight), 'Bank present and populated rows visible');
                        const populated = bank.children.length > 0;
                        check([...sheet.querySelectorAll('.wsg-paper__bank-title')].filter(el => el.offsetHeight).length === Number(populated),
                            'Heading per populated sheet ' + where);
                    }
                });
                check(document.documentElement.scrollWidth <= innerWidth+1, 'Brand document width');
            };
            const act = async (button, data) => {
                const count = requests.length;
                button.click();
                edit('theme_id','botanical');
                check(requests.length === count+1 && !('branding' in requests.at(-1).body), 'One pending generation without branding');
                send(requests.at(-1), true, data);
                await tick();
                await settle();
                check(get('[data-wsg-paper]').classList.contains('wsg-generator__paper--theme-botanical'), 'Pending theme retained');
                assertSheets(true);
            };
            assertSheets(false);
            if (key === 'maximum') {
                for (const button of root.querySelectorAll('[data-wsg-sample]')) {
                    await act(button, search ? window.wsgSearchCases.sample : window.wsgCases.sample.create);
                    await act(get('[data-wsg-action="shuffle"]'), search ? window.wsgSearchCases.shuffle : window.wsgCases.sample.shuffle);
                    get('[data-wsg-reset]').click();
                    assertSheets(false);
                }
            }
            const result = search ? window.wsgSearchCases.long : window.wsgCases.phrases.create;
            const words = search ? result.layout.word_bank : window.wsgCases.phrases.words;
            if (search) {
                fields.rows.value = fields.columns.value = '20';
                fields.diagonals.checked = true;
            }
            edit('words',words.join('\n'));
            await act(get('[type=submit]'), result);
            const content = () => [...root.querySelectorAll('td,.wsg-paper__bank li,ol li strong')].map(el => el.textContent);
            const original = content();
            check(original.length === (search ? 417 : 20), 'Full branded worksheet');
            const count = requests.length;
            fields.theme_id.focus();
            for (const id of ['orbit','plain','botanical','orbit']) {
                edit('theme_id',id);
                await settle();
                assertSheets(true);
                check(document.activeElement === fields.theme_id && fields.words.value === words.join('\n') &&
                    JSON.stringify(content()) === JSON.stringify(original), 'Theme preserves focus, input and exact result');
                for (const page of root.querySelectorAll('.wsg-generator__paper')) {
                    const art = [...page.querySelectorAll('[data-wsg-theme]')].filter(el => el.offsetWidth);
                    check(page.classList.contains('wsg-generator__paper--theme-'+id) && art.length === (id === 'plain' ? 0 : 1) &&
                        art.every(el => el.dataset.wsgTheme === id && el.querySelector('svg[aria-hidden=true][focusable=false]')), 'Decorative theme ' + id);
                }
            }
            if (key === 'maximum') {
                host.style.maxWidth = '320px';
                get('.wsg-paper__footer span:last-child').textContent = 'Student worksheet with a longer translated label';
                edit('case_mode','lower');
                for (const paperSize of ['letter','a4']) {
                    get('[data-wsg-paper]').dataset.wsgPaperSize = paperSize;
                    edit('title','Revised title ' + paperSize);
                    for (const size of ['125%','200%']) {
                        document.documentElement.style.fontSize = size;
                        window.dispatchEvent(new Event('resize'));
                        await settle();
                        assertSheets(true);
                        const continuation = get('[data-wsg-extra-page]');
                        check(continuation && continuation.dataset.wsgPaperSize === paperSize, 'Narrow branded continuation');
                        await settle();
                        check(continuation === get('[data-wsg-extra-page]') && JSON.stringify(content()) === JSON.stringify(original),
                            'Stable branded pagination and unchanged student content');
                    }
                }
                get('[data-wsg-paper]').dataset.wsgPaperSize = 'letter';
                get('[data-wsg-reset]').click();
                await settle();
                assertSheets(false);
                document.documentElement.style.fontSize = '';
            }
            check(requests.length === count, 'No generation on presentation changes');
            host.remove();
        }
    }
}
