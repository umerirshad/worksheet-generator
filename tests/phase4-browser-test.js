// Isolated Chrome fixture. Server-produced student results, controlled transport.
async function testScramble(root, requests, check, tick) {
    const get = selector => root.querySelector(selector);
    const form = get('form');
    const fields = form.elements;
    const shuffle = get('[data-wsg-action="shuffle"]');
    const reset = () => get('[data-wsg-reset]').click();
    const submit = () => form.dispatchEvent(new Event('submit', { cancelable: true }));
    const edit = (name, value) => {
        fields[name].value = value;
        fields[name].dispatchEvent(new Event('input', { bubbles: true }));
    };
    const tokens = () => Array.from(root.querySelectorAll('ol li strong'), el => el.textContent);
    const settled = () => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    const latest = () => requests.at(-1);
    const respond = (request, data) => request.resolve({ ok: true, json: async () => data });
    const cases = window.wsgCases;
    check(shuffle.disabled && !get('[data-wsg-initial]').hidden, 'Scramble starts empty');
    const sampleButtons = root.querySelectorAll('[data-wsg-sample]');
    check(sampleButtons.length === 2, 'Both sample actions present');
    for (const button of sampleButtons) {
        reset();
        const before = requests.length;
        button.click();
        submit();
        check(requests.length === before + 1 && latest().url.endsWith('/generate'), 'Single sample generation');
        check(latest().body.source_lines.join() === cases.sample.words.join(), 'Sample input');
        respond(latest(), cases.sample.create);
        await tick();
        check(tokens().length === 6 && !shuffle.disabled, 'Real sample worksheet');
    }
    edit('words', 'Apple\n\nMango\nAPPLE');
    submit();
    check(latest().body.source_lines.join('\n') === fields.words.value, 'Preserve source lines during generation');
    latest().resolve({ ok: false, json: async () => ({ data: { errors: [{ field: 'source_lines', message: 'Line 4: This entry duplicates line 1.' }] } }) });
    await tick();
    check(document.activeElement === fields.words && fields.words.value.endsWith('APPLE') && fields.words.getAttribute('aria-invalid') === 'true', 'Generation field error and focus');
    edit('theme_id', 'plain');
    check(fields.words.getAttribute('aria-invalid') === 'true' && get('[data-wsg-field-errors]'), 'Theme edit preserves applicable word errors');
    edit('words', 'AB');
    edit('title', 'x'.repeat(49));
    submit();
    const pendingTitle = latest();
    edit('title', 'pending ' + 'x'.repeat(49));
    check(fields.title.hasAttribute('aria-invalid') && get('[data-wsg-title]').textContent.length <= 48, 'Pending invalid title stays off paper');
    const callsBeforeTitleEdit = requests.length;
    edit('title', 'Corrected title');
    pendingTitle.resolve({ ok: false, json: async () => ({ data: { errors: [{ field: 'title', message: 'Title too long.' }] } }) });
    await tick();
    check(!fields.title.hasAttribute('aria-invalid') && !get('[data-wsg-field-errors]') &&
        get('[data-wsg-status]').textContent && requests.length === callsBeforeTitleEdit, 'Corrected pending title receives retry guidance without stale error');
    edit('words', 'A');
    edit('title', 'y'.repeat(49));
    submit();
    edit('title', 'Short title');
    latest().resolve({ ok: false, json: async () => ({ data: { errors: [
        { field: 'title', message: 'Title too long.' },
        { field: 'source_lines', message: 'Line 1: Enter at least two letters.' }
    ] } }) });
    await tick();
    check(!fields.title.hasAttribute('aria-invalid') && fields.words.getAttribute('aria-invalid') === 'true' &&
        document.activeElement === fields.words, 'Mixed response preserves current word feedback and focus');
    edit('words', cases.custom.words.join('\n'));
    check(shuffle.disabled && !tokens().length, 'Edited worksheet invalidated');
    submit();
    const first = latest();
    const before = requests.length;
    submit();
    edit('title', 'Custom title');
    edit('theme_id', 'botanical');
    edit('case_mode', 'lower');
    check(first.url.endsWith('/generate') && requests.length === before && form.hasAttribute('aria-busy'), 'Compatible changes during create');
    respond(first, cases.custom.create);
    await tick();
    const previous = tokens();
    check(previous.join() === cases.custom.create.layout.rows.map(r => r.scrambled).join(), 'Student tokens rendered');
    check(get('[data-wsg-title]').textContent === 'Custom title' && getComputedStyle(get('li strong')).textTransform === 'lowercase', 'Latest presentation');
    shuffle.click();
    check(latest().body.previous_student_tokens.join() === previous.join(), 'Shuffle hints');
    const shuffleCalls = requests.length;
    edit('title', '<b>');
    check(fields.title.hasAttribute('aria-invalid') && get('[data-wsg-title]').textContent === 'Custom title' &&
        tokens().join() === previous.join() && requests.length === shuffleCalls, 'Invalid title during Shuffle');
    edit('title', 'Custom title');
    latest().reject(new Error('offline'));
    await tick();
    check(!shuffle.disabled && previous.join() === tokens().join() && get('[data-wsg-error]').textContent, 'Offline shuffle preserves result');
    for (const malformed of [
        {...cases.custom.shuffle, message: {}},
        {...cases.custom.shuffle, answers: []},
        {...cases.custom.shuffle, layout: {type:'word-scramble', rows:cases.custom.shuffle.layout.rows.map(
            (row, i) => i === 1 ? {...row, scrambled:'XYZ'} : row)}}
    ]) {
        shuffle.click();
        respond(latest(), malformed);
        await tick();
        check(!shuffle.disabled && previous.join() === tokens().join() &&
            get('[data-wsg-error]').textContent === root.dataset.wsgUnavailable, 'Malformed Scramble preserves all rows');
    }
    shuffle.click();
    respond(latest(), cases.custom.shuffle);
    await tick();
    check(tokens().join() === cases.custom.shuffle.layout.rows.map(r => r.scrambled).join(), 'Retry shuffle');
    submit();
    const old = latest();
    edit('words', '');
    check(!tokens().length && !get('[data-wsg-initial]').hidden, 'Clear resets paper');
    edit('words', cases.ordinary.words.join('\n'));
    submit();
    respond(latest(), cases.ordinary.create);
    await tick();
    check(tokens().length === 20, 'Ordinary twenty questions');
    if (innerWidth >= 1024) { check(!get('[data-wsg-extra-page]'), 'Ordinary desktop sheet fits one page ' + [get('ol').children.length, get('li').offsetHeight, get('[data-wsg-paper]').offsetHeight, get('[data-wsg-content]').offsetTop, get('.wsg-paper__footer').offsetHeight]); }
    edit('title', 'Long worksheet heading '.repeat(2));
    edit('words', cases.long.words.join('\n'));
    submit();
    old.reject(new Error('obsolete'));
    await tick();
    check(form.hasAttribute('aria-busy') && !get('[data-wsg-error]').textContent, 'Stale failure ignored');
    respond(latest(), cases.long.create);
    await tick();
    const pages = Array.from(root.querySelectorAll('[data-wsg-paper]'));
    check(pages.length > 1 && tokens().length === 20, 'Multi-page worksheet');
    check(Array.from(root.querySelectorAll('ol li')).every((li, i) => li.value === i + 1 && li.lastElementChild.textContent === ''), 'Continuous numbering and empty answer lines');
    pages.forEach((page, i) => {
        const box = page.getBoundingClientRect();
        check(Math.abs(box.height - box.width * 11 / 8.5) < 1 && page.querySelector('.wsg-paper__footer').getBoundingClientRect().bottom <= box.bottom + 1, 'Generated page fit ' + [i, box.width, box.height, page.querySelector('.wsg-paper__footer').getBoundingClientRect().bottom - box.bottom]);
        check(page.querySelector('small.wsg-paper__page-number').textContent === 'Page ' + (i + 1) + ' of ' + pages.length, 'Page numbering');
    });
    check(document.documentElement.scrollWidth <= innerWidth, 'Generated viewport overflow');
    const worksheetPdf = get('[data-wsg-action="worksheet-pdf"]');
    const answerKeyPdf = get('[data-wsg-action="answer-key-pdf"]');
    check(get('[data-wsg-action="print"]').disabled && !worksheetPdf.disabled && !answerKeyPdf.disabled &&
        Array.from(root.querySelectorAll('[data-wsg-action]')).every(b =>
            b === shuffle || b === worksheetPdf || b === answerKeyPdf || b.disabled),
        'PDF downloads enable after generation while browser print stays disabled');
    get('[data-wsg-paper]').dataset.wsgPaperSize = 'a4';
    edit('theme_id', 'plain');
    await settled();
    root.querySelectorAll('[data-wsg-paper]').forEach(page => {
        const rect = page.getBoundingClientRect();
        check(Math.abs(rect.height - rect.width * 297 / 210) < 1 && page.classList.contains('wsg-generator__paper--theme-plain'), 'A4 themed continuation');
    });
    const rect = element => element.getBoundingClientRect();
    function checkPaper(expected) {
        const sheets = [...root.querySelectorAll('[data-wsg-paper]')];
        check(tokens().join() === expected.map(row => row.scrambled).join(), 'All original student tokens retained in order');
        sheets.forEach((sheet, index) => {
            const footer = sheet.querySelector('.wsg-paper__footer');
            const label = footer.querySelector('small');
            const box = rect(sheet);
            const items = [...sheet.querySelectorAll('ol li')];
            check(items.length > 0 && label.textContent === 'Page ' + (index + 1) + ' of ' + sheets.length, 'Nonempty numbered sheets');
            check(Math.abs(rect(label).left + rect(label).right - box.left - box.right) < 2, 'Centered footer label');
            check(rect(footer).bottom <= box.bottom + 1 && rect(items.at(-1)).bottom < rect(footer).top, 'Rows and footer fit');
            items.forEach(item => {
                const [number, token, guides] = item.children;
                const lines = [...guides.children];
                const wanted = expected[item.value - 1];
                check(number.textContent === wanted.number + '.' && token.textContent === wanted.scrambled, 'Number and token pairing');
                check(Math.abs(rect(number).top - rect(token).top) < 1, 'First-line number alignment');
                check(token.scrollWidth <= token.clientWidth + 1 && rect(token).right <= rect(guides).left + 1, 'Complete token inside column');
                check(guides.getAttribute('aria-hidden') === 'true' && lines.length === (wanted.scrambled.length <= 15 ? 1 : 2), 'Decorative answer count');
                lines.forEach(line => check(Math.abs(rect(line).width - rect(guides).width) < 1 &&
                    rect(line).bottom <= rect(item).bottom + 1 && rect(line).top >= rect(item).top - 1, 'Writing lines inside row'));
            });
        });
        check(document.documentElement.scrollWidth <= innerWidth, 'No horizontal page overflow');
    }

    const panel = get('aside');
    const frame = window.frameElement;
    const width = innerWidth;
    get('[data-wsg-paper]').dataset.wsgPaperSize = 'letter';
    for (const key of ['mixed', 'vocabulary', 'maximum', 'phrases']) {
        const fixture = cases[key];
        edit('case_mode', 'upper');
        edit('theme_id', key === 'vocabulary' ? 'botanical' : 'orbit');
        edit('title', key === 'vocabulary' ? 'English Vocabulary Practice' : 'Advanced English Vocabulary');
        edit('words', fixture.words.join('\n'));
        submit();
        respond(latest(), fixture.create);
        await tick();
        checkPaper(fixture.create.layout.rows);
        if (key === 'vocabulary' && width >= 1024) { check(!get('[data-wsg-extra-page]'), 'Developer ordinary Letter fixture fits'); }
        if (key === 'phrases' || key === 'maximum') { check(get('[data-wsg-extra-page]'), 'Long fixtures paginate'); }
    }
    const calls = requests.length;
    const stable = cases.phrases.create.layout.rows;
    const focused = fields.title;
    focused.focus();
    for (const theme of ['plain', 'botanical', 'orbit']) {
        edit('theme_id', theme);
        edit('case_mode', theme === 'botanical' ? 'lower' : 'upper');
        edit('title', 'Advanced English Vocabulary Practice');
        // Explicit layout stress beyond the normal input contract.
        get('[data-wsg-title]').textContent = 'Advanced English Vocabulary Practice '.repeat(3);
        await settled();
        checkPaper(stable);
    }
    const footerText = get('.wsg-paper__footer span:last-child');
    const originalFooter = footerText.textContent;
    footerText.textContent = 'Student worksheet with a longer translated label';
    document.documentElement.style.fontSize = '125%';
    edit('title', 'Vocabulary at increased text size');
    await settled();
    checkPaper(stable);
    footerText.textContent = originalFooter;
    document.documentElement.style.fontSize = '';

    // A site style can leave less than one question of nominal page space.
    const oversized = document.createElement('style');
    oversized.textContent = '.wsg-generator--word-scramble .wsg-paper__banner { min-height: 135cqw; }';
    root.append(oversized);
    edit('title', 'Oversized heading');
    await settled();
    check(get('.wsg-generator__paper--oversize') && root.querySelectorAll('[data-wsg-paper]').length === stable.length, 'Oversized header keeps one complete row per sheet');
    checkPaper(stable);
    oversized.remove();
    edit('title', 'Advanced English Vocabulary');
    await settled();
    frame.width = width > 850 ? 375 : 1024;
    await settled();
    await settled();
    checkPaper(stable);
    check(document.activeElement === focused && requests.length === calls, 'Reflow preserves focus and sends no requests');
    frame.width = width;
    frame.height = 768;
    await settled();
    await settled();
    const desktop = width >= 1024;
    check((getComputedStyle(panel).position === 'sticky') === desktop, 'Fit-based desktop sticky and stacked fallback');
    if (desktop) {
        window.scrollTo(0, 200);
        check(Math.abs(rect(panel).top - parseFloat(getComputedStyle(panel).top)) < 2, 'Panel sticks while preview scrolls');
        window.scrollTo(0, 0);
        frame.height = 600;
        await settled();
        check(getComputedStyle(panel).position !== 'sticky', 'Short viewport scrolls normally');
        frame.height = 768;
        await settled();
        root.style.maxWidth = '640px';
        await settled();
        check(getComputedStyle(panel).position !== 'sticky' && rect(panel).bottom <= rect(get('.wsg-generator__preview')).top, 'Narrow shortcode container stacks');
        root.style.maxWidth = '';
        await settled();
        submit();
        latest().resolve({ ok: false, json: async () => ({ data: { errors: Array.from({ length: 20 }, (_, i) =>
            ({ field: 'source_lines', message: 'Line ' + (i + 1) + ': Please enter a different word or phrase.' })) } }) });
        await tick();
        await settled();
        check(getComputedStyle(panel).position !== 'sticky' && document.activeElement === fields.words && fields.words.getAttribute('aria-describedby').includes(get('[data-wsg-field-errors]').id), 'Expanded validation panel and accessible focus');
    }
    frame.height = 2400;
    submit();
    const obsolete = latest();
    reset();
    respond(obsolete, cases.long.create);
    await tick();
    check(!tokens().length && shuffle.disabled && document.activeElement === fields.title && !fields.words.value, 'Reset prevents late success');
}
