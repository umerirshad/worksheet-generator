// Real verified Search projections with delayed, instance-specific transport.
async function testSearch(search, requests, check, tick) {
    const get = selector => search.querySelector(selector);
    const cases = window.wsgSearchCases;
    const form = get('form');
    const fields = form.elements;
    const paper = get('[data-wsg-paper]');
    const shuffle = get('[data-wsg-action="shuffle"]');
    const error = get('[data-wsg-error]');
    const status = get('[data-wsg-status]');
    const reset = () => get('[data-wsg-reset]').click();
    const grid = () => get('.wsg-paper__grid');
    const settled = () => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    const box = node => node.getBoundingClientRect();
    const near = (a,b,tolerance = 1) => Math.abs(a-b) <= tolerance;
    function audit(root, result, name) {
        const verify = (value, label) => check(value, name + ' ' + label);
        const table = root.querySelector('table');
        const frame = root.querySelector('.wsg-paper__viewport');
        const pages = [...root.querySelectorAll('.wsg-generator__paper')];
        const {height, width, word_bank:words} = result.layout;
        const rect = box(table);
        const cells = [...table.querySelectorAll('td')];
        const pitch = box(cells[0]).width;
        verify(root.querySelectorAll('table').length === 1 && table.getAttribute('aria-label') &&
            cells.length === width * height && !table.querySelector('[tabindex]'), 'One static labeled table');
        verify(near(rect.width, pitch*width+2) && near(rect.height, pitch*height+2) &&
            getComputedStyle(table).borderWidth === '1px', 'Grid and border dimensions');
        const range = document.createRange();
        cells.forEach((cell, i) => {
            const bounds = box(cell);
            const style = getComputedStyle(cell);
            const row = Math.floor(i/width);
            const col = i%width;
            verify(near(bounds.width,pitch,.25) && near(bounds.height,pitch,.25) &&
                near(bounds.left,rect.left+1+col*pitch,.5) && near(bounds.top,rect.top+1+row*pitch,.5), 'Cell edges ' + i);
            verify(style.borderWidth === '0px' && (style.boxShadow !== 'none') === (i > 0) &&
                parseFloat(style.fontSize) >= 12, 'Single internal rule and readable letter ' + i);
            range.selectNodeContents(cell);
            const text = range.getBoundingClientRect();
            verify(text.width > 0 && text.height <= pitch+1 && text.width < pitch &&
                near(text.left+text.width/2,bounds.left+pitch/2) && near(text.top+text.height/2,bounds.top+pitch/2,1.5),
                'Letter centering ' + i + ' ' + [text.height,pitch,text.top-bounds.top]);
        });
        if (frame.scrollWidth > frame.clientWidth) {
            verify(frame.tabIndex === 0 && frame.getAttribute('role') === 'region' && frame.getAttribute('aria-label') &&
                !root.querySelector('.wsg-paper__scroll-help').hidden, 'Named scroll region');
            frame.focus({preventScroll:true});
            frame.scrollLeft = frame.scrollWidth;
            verify(document.activeElement === frame && box(cells.at(-1)).right <= box(frame).right + 1, 'Final column reachable');
            frame.scrollLeft = 0;
            verify(box(cells[0]).left >= box(frame).left, 'First column reachable');
        } else {
            verify(!frame.hasAttribute('tabindex') && near(rect.left+rect.width/2,box(frame).left+box(frame).width/2), 'Centered without extra stop');
        }
        const entries = [...root.querySelectorAll('.wsg-paper__bank li')];
        verify(JSON.stringify(entries.map(item => item.textContent)) === JSON.stringify(words), 'Complete ordered bank');
        pages.forEach((page,index) => {
            const sheet = box(page);
            const footer = page.querySelector('.wsg-paper__footer');
            const label = footer.querySelector('small');
            const foot = box(footer);
            verify(label.textContent === 'Page ' + (index+1) + ' of ' + pages.length &&
                near(box(label).left+box(label).width/2,sheet.left+sheet.width/2), 'Centered page count');
            verify(foot.bottom <= sheet.bottom+1 && footer.scrollWidth <= footer.clientWidth+1 &&
                [...footer.children].every(el => el.scrollWidth <= el.clientWidth+1), 'Footer contained ' + [index, foot.bottom-sheet.bottom,
                    footer.scrollWidth-footer.clientWidth, ...[...footer.children].map(el => el.scrollWidth-el.clientWidth),
                    page.querySelectorAll('li').length, page.className]);
            if (!page.classList.contains('wsg-generator__paper--oversize')) {
                verify(near(sheet.height,sheet.width*(page.dataset.wsgPaperSize === 'a4' ? 297/210 : 11/8.5)), 'Paper ratio');
            }
            const art = box(page.querySelector('.wsg-paper__illustrations'));
            const titleBox = box(page.querySelector('[data-wsg-title]'));
            verify(!art.width || (titleBox.right <= art.left+1 && art.bottom <= box(page.querySelector('[data-wsg-content]')).top+1), 'Header art clearance');
            const bank = page.querySelector('.wsg-paper__bank');
            const items = [...bank.children];
            const headings = [...page.querySelectorAll('h5.wsg-paper__bank-title')]
                .filter(el => box(el).height > 0 && getComputedStyle(el).visibility === 'visible');
            verify(headings.length === (items.length ? 1 : 0), 'Visible Word bank heading count on page ' + (index + 1));
            if (items.length) {
                const heading = headings[0];
                verify(heading.textContent === root.dataset.wsgBankLabel && box(heading).bottom <= box(bank).top &&
                    (index || box(heading).top >= rect.bottom), 'Localized Word bank heading above entries');
            }
            if (index) {
                verify(items.length && page.querySelector('h5').textContent === root.dataset.wsgBankLabel &&
                    page.querySelector('[data-wsg-title]').textContent === root.querySelector('[data-wsg-title]').textContent &&
                    page.querySelector('.wsg-paper__meta') && !page.querySelector('table'), 'Continuation shell');
            } else {
                verify(rect.bottom < foot.top && (!items.length || box(bank).top > rect.bottom), 'Grid clearance');
            }
            verify(bank.getAttribute('aria-label') && bank.scrollWidth <= bank.clientWidth+1, 'Bank contained');
            items.forEach((item,i) => {
                const b = box(item);
                const marker = item.firstElementChild;
                verify(b.left >= sheet.left && b.right <= sheet.right+1 && b.bottom < foot.top &&
                    item.scrollWidth <= item.clientWidth+1 && marker.getAttribute('aria-hidden') === 'true' &&
                    near(box(marker).top+box(marker).height/2,b.top+parseFloat(getComputedStyle(item).lineHeight)/2,1.5), 'Entry bounds ' + i);
                if (i) {
                    const prev = box(items[i-1]);
                    verify(b.top >= prev.bottom || (near(b.top,prev.top) && b.left >= prev.right), 'Row-major reading order');
                }
            });
        });
        verify(document.documentElement.scrollWidth <= innerWidth, 'Document width');
    }
    function edit(name, value) {
        fields[name].value = value;
        fields[name].dispatchEvent(new Event('input', {bubbles:true}));
    }
    function submit() {
        check(!form.dispatchEvent(new Event('submit', {cancelable:true})), 'No native navigation');
    }
    function start(action = submit) {
        const before = requests.length;
        action();
        submit();
        const request = requests.at(-1);
        check(requests.length === before + 1 && request.method === 'POST' && request.url === search.dataset.wsgEndpoint &&
            request.url.endsWith('/generate'), 'One generation POST including duplicate attempt');
        check(form.getAttribute('aria-busy') === 'true' && get('[type=submit]').disabled && shuffle.disabled, 'Busy');
        check(JSON.stringify(request.body) === JSON.stringify({
            generator_id:'word-search', title:fields.title.value, source_lines:fields.words.value.split('\n'),
            case_mode:fields.case_mode.value, theme_id:fields.theme_id.value,
            generator_config:{rows:+fields.rows.value, columns:+fields.columns.value, diagonals:fields.diagonals.checked}
        }), 'Exact payload without previous tokens or grid hints');
        return request;
    }
    async function complete(request, data, code = 200) {
        request.resolve({ok:code === 200, status:code, json:async () => data});
        await tick();
    }
    async function render(request, result) {
        await complete(request, result);
        await settled();
        check(!form.hasAttribute('aria-busy') && !get('[type=submit]').disabled && !shuffle.disabled && !error.textContent, 'Ready');
        check(grid()?.textContent === result.layout.grid.join('') && grid().hasAttribute('aria-rowcount'), 'Reflow of PHP grid');
        const bank = [...search.querySelectorAll('.wsg-paper__bank li')].map(el => el.textContent);
        check(JSON.stringify(bank) === JSON.stringify(result.layout.word_bank), 'Rendered ordered bank');
        check(!get('td[class], td[style], [data-wsg-answer], mark'), 'No answer highlighting');
        check(get('[data-wsg-action="print"]').disabled, 'Print remains outside the download integration');
        check(!get('[data-wsg-action="worksheet-pdf"]').disabled &&
            !get('[data-wsg-action="answer-key-pdf"]').disabled, 'Both PDF actions enable only for a valid worksheet');
    }
    check(fields.title.value === '' && fields.words.value === '', 'Empty initial controls');
    check(!get('[data-wsg-fixture]') && !grid() && !get('[data-wsg-initial]').hidden && !get('[data-wsg-guide]').hidden &&
        get('[data-wsg-count]').textContent === '0 / 17' && fields.diagonals.checked && get('[data-wsg-submit-label]').textContent === 'Create Worksheet', 'Initial Search state');
    const buttons = [...search.querySelectorAll('[data-wsg-sample]')];
    check(buttons.length === 2, 'Two Search sample actions');
    for (const button of buttons) {
        reset();
        edit('theme_id','plain');
        edit('case_mode','lower');
        edit('columns', 8);
        edit('rows', 10);
        const request = start(() => button.click());
        check(fields.title.value === 'Space explorers' && fields.words.value === 'Planet\nRocket\nOrbit\nComet\nGalaxy\nMeteor' &&
            get('[data-wsg-count]').textContent === '6 / 17' && !fields.diagonals.checked && fields.rows.value === '12' &&
            fields.columns.value === '12' && fields.case_mode.value === 'upper' && fields.theme_id.value === 'orbit', 'Sample settings');
        await render(request, cases.sample);
        check(grid().querySelectorAll('td').length === 144, 'Rendered sample grid');
    }
    const saved = grid();
    await complete(start(() => shuffle.click()), {...cases.sample, layout:{...cases.sample.layout, grid:['INVALID']}});
    check(saved === grid() && !shuffle.disabled && error.textContent === search.dataset.wsgUnavailable,
        'Malformed Search Shuffle preserves compatible worksheet');
    for (const [code, message] of [['wsg_search_no_fit',search.dataset.wsgNoFit], ['wsg_search_budget_exhausted',search.dataset.wsgSearchExhausted]]) {
        const old = grid();
        const failed = start(() => shuffle.click());
        await complete(failed, {code, message:'private diagnostics', data:{status:422}}, 422);
        check(message && error.textContent === message && old === grid() && !shuffle.disabled, 'Failed Shuffle preserves worksheet ' + code);
        const retry = start(() => shuffle.click());
        check(JSON.stringify(retry.body) === JSON.stringify(failed.body), 'Shuffle settings preserved');
        await render(retry, cases.shuffle);
    }
    reset();
    check(fields.diagonals.checked && fields.rows.value === '12' && fields.columns.value === '12' && !grid(), 'Reset defaults');
    edit('words','Ice Cream\n\nMeteor');
    const pending = start();
    const calls = requests.length;
    edit('title','Latest');
    edit('theme_id','botanical');
    edit('case_mode','lower');
    check(form.hasAttribute('aria-busy') && !pending.signal?.aborted, 'Compatible pending request');
    await render(pending, cases.phrase);
    check(get('[data-wsg-title]').textContent === 'Latest' && paper.classList.contains('wsg-generator__paper--theme-botanical') &&
        getComputedStyle(get('td')).textTransform === 'lowercase' && getComputedStyle(get('.wsg-paper__bank li')).textTransform === 'lowercase', 'Latest presentation wins');
    const bankBefore = get('.wsg-paper__bank').textContent;
    edit('title', 'ABC اردو');
    check(fields.title.hasAttribute('aria-invalid') && get('[data-wsg-title]').textContent === 'Latest' &&
        grid().textContent === cases.phrase.layout.grid.join('') && get('.wsg-paper__bank').textContent === bankBefore &&
        requests.length === calls, 'Invalid draft preserves Search');
    edit('title', 'Latest');
    for (const change of [() => edit('theme_id','plain'), () => edit('title','Renamed'), () => edit('case_mode','upper'),
        () => { search.style.width = '80%'; }, () => document.fonts.dispatchEvent(new Event('loadingdone'))]) {
        grid().removeAttribute('aria-rowcount');
        change();
        await settled();
        await settled();
        check(grid().getAttribute('aria-rowcount') === '12' && grid().textContent === cases.phrase.layout.grid.join('') &&
            requests.length === calls, 'Reflow without generation ' + change);
    }
    search.style.width = '';
    check(getComputedStyle(get('td')).textTransform === 'uppercase', 'Uppercase');
    for (const change of [() => edit('words','Star'), () => edit('rows',10), () => edit('columns',10), () => fields.diagonals.click(), reset]) {
        const late = start();
        change();
        await complete(late, cases.phrase);
        check(!grid() && shuffle.disabled && !form.hasAttribute('aria-busy') && !error.textContent &&
            (!late.signal || late.signal.aborted), 'Invalidated late draw ' + change);
        reset();
        edit('words','Ice Cream\n\nMeteor');
        await render(start(), cases.phrase);
    }
    edit('words','Moon\n\nMoon');
    edit('title','X'.repeat(150));
    const mixed = start();
    edit('title','Fixed');
    await complete(mixed, {data:{errors:[
        {field:'title', message:'Obsolete title'}, {field:'source_lines', message:'Line 3: Duplicate of line 1.'},
        {field:'generator_config.rows', message:'Check rows.'}
    ]}}, 400);
    edit('theme_id','plain');
    edit('case_mode','lower');
    check(!fields.title.hasAttribute('aria-invalid') && fields.words.getAttribute('aria-invalid') === 'true' &&
        fields.rows.getAttribute('aria-invalid') === 'true' && document.activeElement === fields.words &&
        fields.words.getAttribute('aria-describedby').includes(get('[data-wsg-field-errors]').id) &&
        get('[data-wsg-field-errors] li').textContent === 'Line 3: Duplicate of line 1.', 'Mixed errors remain applicable');
    edit('words','Ice Cream\n\nMeteor');
    for (const code of [403,500]) {
        await complete(start(), {message:'private diagnostics', data:{errors:[{field:'title', message:'private'}]}}, code);
        check(error.textContent === search.dataset.wsgUnavailable && !form.hasAttribute('aria-busy') && !get('[aria-invalid]'), 'Safe failure ' + code);
    }
    for (const patch of [{word_bank:['Wrong','Meteor']}, {width:9}, {grid:['INVALID']}, {placements:[]}]) {
        await complete(start(), {...cases.phrase, layout:{...cases.phrase.layout, ...patch}});
        check(!grid() && error.textContent === search.dataset.wsgUnavailable, 'Malformed response rejected');
    }
    start().reject(new Error('offline'));
    await tick();
    check(error.textContent === search.dataset.wsgUnavailable && !status.textContent, 'Network failure');
    await render(start(), cases.phrase);

    let ready;
    window.elementorFrontend = {hooks:{addAction(name, callback) {
        if (name === 'frontend/element_ready/widget') { ready = callback; }
    }}};
    window.dispatchEvent(new Event('elementor/frontend/init'));
    const widget = document.createElement('div');
    const second = document.querySelector('#late-search').content.firstElementChild.cloneNode(true);
    widget.hidden = true;
    widget.style.maxWidth = '375px';
    widget.append(second);
    document.body.append(widget);
    ready([widget]);
    ready([widget]);
    const first = start();
    const before = requests.length;
    second.querySelector('[data-wsg-sample]').click();
    check(requests.length === before + 1 && second.id !== search.id, 'Independent second Search initialized once');
    reset();
    await complete(requests.at(-1), cases.sample);
    await complete(first, cases.phrase);
    check(!grid() && second.querySelector('table').textContent === cases.sample.layout.grid.join(''), 'Independent Search revisions');
    widget.hidden = false;
    await settled();
    await settled();
    audit(second,cases.sample,'Revealed Search');
    widget.append(document.querySelector('#late-widget').content.cloneNode(true));
    ready([widget]);
    ready([widget]);
    const scramble = widget.querySelector('[data-wsg-generator="word-scramble"]');
    check(scramble.dataset.wsgEndpoint.endsWith('/generate'), 'Scramble endpoint preserved');
    scramble.querySelector('[data-wsg-sample]').click();
    const scrambleRequest = requests.at(-1);
    edit('words','Ice Cream\n\nMeteor');
    await render(start(), cases.phrase);
    await complete(scrambleRequest, window.wsgCases.sample.create);
    check(scramble.querySelectorAll('ol li').length === 6 && second.querySelector('table').textContent === cases.sample.layout.grid.join('') &&
        grid().textContent === cases.phrase.layout.grid.join(''), 'Two Search and one Scramble results isolated');
    await settled();
    const prior = grid();
    const secondTheme = second.querySelector('[name=theme_id]');
    secondTheme.value = 'botanical';
    secondTheme.dispatchEvent(new Event('change', {bubbles:true}));
    check(second.querySelector('.wsg-generator__paper--theme-botanical') &&
        !paper.classList.contains('wsg-generator__paper--theme-botanical') &&
        scramble.querySelector('.wsg-generator__paper--theme-orbit'), 'Independent mixed themes');
    second.querySelector('[data-wsg-action="shuffle"]').click();
    await complete(requests.at(-1), cases.shuffle);
    widget.style.maxWidth = '640px';
    await settled();
    await settled();
    audit(second,cases.shuffle,'Resized second Search');
    second.querySelector('[data-wsg-reset]').click();
    check(!second.querySelector('table') && grid() === prior && scramble.querySelectorAll('ol li').length === 6, 'Independent Reset');
    second.querySelector('[data-wsg-sample]').click();
    const detached = requests.at(-1);
    const draft = second.querySelector('[name=title]');
    draft.value = 'Rejected<';
    draft.dispatchEvent(new Event('input', {bubbles:true}));
    widget.remove();
    await tick();
    check((!detached.signal || detached.signal.aborted) && !second.querySelector('form').hasAttribute('aria-busy'),
        'Removing a pending widget cancels its request');
    await complete(detached, cases.sample);
    check(!second.querySelector('table') && grid() === prior, 'Detached response ignored');
    document.body.append(widget);
    ready([widget]);
    check(draft.hasAttribute('aria-invalid') && !fields.title.hasAttribute('aria-invalid'), 'Reattached draft keeps isolated feedback');
    const resumed = requests.length;
    second.querySelector('[data-wsg-sample]').click();
    await complete(requests.at(-1), cases.sample);
    check(requests.length === resumed + 1 && second.querySelector('table') && !draft.hasAttribute('aria-invalid'), 'Reattached widget runs once');
    widget.remove();

    for (const [height, width] of [[5,5],[8,8],[10,10],[12,12],[15,15],[17,17],[20,20],[5,20],[20,5],[10,15],[15,10]]) {
        edit('rows',height);
        edit('columns',width);
        edit('words','Moon\nStar');
        const size = height + 'x' + width;
        await render(start(), cases[size]);
        const table = grid();
        const rows = [...table.querySelectorAll('tr')];
        check(rows.length === height && rows.every(row => row.cells.length === width), 'Grid dimensions ' + size);
        const firstCell = table.querySelector('td').getBoundingClientRect();
        check(Math.abs(firstCell.width - firstCell.height) < 1, 'Square cells ' + size + ' ' + firstCell.width + 'x' + firstCell.height);
        check(table.scrollWidth <= table.parentElement.clientWidth + 1, 'Local grid fit ' + size);
        check(rows.at(-1).getBoundingClientRect().bottom <= paper.getBoundingClientRect().bottom + 1, 'No row clipping ' + size);
        audit(search, cases[size], size);
    }

    for (const key of ['one','three','ten','full','long']) {
        const fixture = cases[key];
        edit('title', key === 'long' ? 'Our journey through the solar system and beyond' : 'Nature study');
        edit('theme_id', key === 'ten' ? 'botanical' : key === 'full' ? 'plain' : 'orbit');
        edit('case_mode', key === 'three' ? 'lower' : 'upper');
        edit('rows',fixture.layout.height);
        edit('columns',fixture.layout.width);
        edit('words',fixture.layout.word_bank.join('\n'));
        await render(start(), fixture);
        check(get('[data-wsg-title]').textContent === fields.title.value, 'Submitted heading matches paper');
        const count = requests.length;
        const original = grid();
        for (const size of ['letter','a4']) {
            paper.dataset.wsgPaperSize = size;
            await settled();
            audit(search, fixture, key + ' ' + size);
            if (key === 'ten' && innerWidth >= 1024) { check(!get('[data-wsg-extra-page]'), 'Ten fit desktop'); }
        }
        paper.dataset.wsgPaperSize = 'letter';
        await settled();
        check(grid() === original && count === requests.length, 'Same grid through paper changes');
    }

    const callsBefore = requests.length;
    // Exercise exceptional translated heading geometry without submitting an invalid title.
    const stress = 'Our journey through the solar system and beyond the Milky Way';
    const previous = get('[data-wsg-title]').textContent;
    edit('title',stress);
    check(get('[data-wsg-title]').textContent === previous && fields.title.hasAttribute('aria-invalid'), 'Long draft on ready Search');
    edit('title',previous);
    get('[data-wsg-title]').textContent = stress;
    const footerText = get('.wsg-paper__footer span:last-child');
    const oldText = footerText.textContent;
    footerText.textContent = 'Student worksheet with a longer translated label';
    for (const scale of ['125%','200%']) {
        document.documentElement.style.fontSize = scale;
        document.fonts.dispatchEvent(new Event('loadingdone'));
        await settled();
        check(get('[data-wsg-extra-page]'), 'Stress continuation');
        audit(search,cases.long,'Enlarged ' + scale);
    }
    footerText.textContent = oldText;
    document.documentElement.style.fontSize = '';
    fields.title.focus();
    edit('title','New presentation');
    edit('case_mode','lower');
    edit('theme_id','botanical');
    await settled();
    check(document.activeElement === fields.title && requests.length === callsBefore && grid().textContent === cases.long.layout.grid.join(''), 'Focus and result retained');
    audit(search,cases.long,'Latest presentation');
    const panel = get('aside');
    const frame = window.frameElement;
    const desktop = innerWidth >= 1024;
    const sticky = () => getComputedStyle(panel).position === 'sticky';
    search.style.setProperty('--wp-admin--admin-bar--height','32px');
    search.style.setProperty('--wsg-sticky-offset','18px');
    frame.height = 1000;
    await settled();
    check(sticky() === desktop, 'Search sticky activation');
    if (desktop) {
        const spacer = document.createElement('div');
        spacer.style.height = '1500px';
        document.body.append(spacer);
        window.scrollTo(0,220);
        await settled();
        check(near(box(panel).top,62), 'Admin bar and theme offsets');
        window.scrollTo(0,document.body.scrollHeight);
        await settled();
        check(box(panel).bottom <= box(search).bottom+1 && box(panel).top < 62, 'Sticky boundary release');
        window.scrollTo(0,0);
        spacer.remove();
        for (const width of [375,640]) {
            search.style.width = width + 'px';
            await settled();
            await settled();
            check(!sticky() && box(panel).bottom <= box(get('.wsg-generator__preview')).top, 'Embedded stacking');
            audit(search,cases.long,'Widget ' + width);
        }
        search.style.width = '';
        frame.height = 600;
        await settled();
        check(!sticky(), 'Short viewport release');
        frame.height = 1000;
        await settled();
        await complete(start(), {data:{errors:Array.from({length:17},(_,i) => ({field:'source_lines',message:'Line '+i+' requires a different word.'}))}},400);
        await settled();
        check(!sticky(), 'Validation expansion releases sticky');
    }
    frame.height = 2400;
    reset();
    check(!get('[data-wsg-extra-page]') && !get('.wsg-paper__page-number'), 'Empty footer restored');
}
