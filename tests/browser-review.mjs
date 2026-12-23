// Capture real shortcode pages with the same public projections used by the suites.
import {writeFileSync} from 'node:fs';
import {join} from 'node:path';
import {pathToFileURL} from 'node:url';

const scenes = [
    ['01-empty',1280,'empty'], ['02-orbit',1280,'sample'], ['03-botanical',1280,'ten','botanical'],
    ['04-plain',1440,'full','plain'], ['05-compact',1280,'one'], ['06-wide',1280,'5x20'],
    ['07-tall',1280,'20x5'], ['08-long',1280,'long'], ['09-continuation',480,'long','botanical'],
    ['10-mobile',320,'full','plain'], ['11-mobile',375,'sample'], ['12-mobile',414,'ten','botanical'],
    ['13-widget',1280,'sample','orbit',375], ['14-placement',1280,'failure'],
    ['15-scramble',1280,'vocabulary'], ['16-multipage',1280,'phrases','botanical'],
    ['17-tablet',768,'full'], ['18-lowercase',375,'three','plain'], ['19-tablet-tall',768,'20x5'],
    ['20-custom',1280,'ten','botanical',null,'short'],
    ['21-search-max',375,'long','plain',null,'maximum'],
    ['22-scramble-max',1280,'phrases','orbit',320,'maximum'],
    ['23-unicode',480,'phrases','botanical',null,'unicode'],
    ['24-medium',320,'long','orbit',null,'medium']
];

async function prepare([name, width, key, theme = 'orbit', widget, brand]) {
    const scramble = ['vocabulary','phrases'].includes(key);
    const roots = document.querySelectorAll('[data-wsg-generator]');
    roots[scramble ? 1 : 0].remove();
    let root = roots[scramble ? 0 : 1];
    if (brand) {
        const template = document.getElementById('brand-' + brand + '-' + root.dataset.wsgGenerator);
        const clone = template.content.firstElementChild.cloneNode(true);
        root.replaceWith(clone);
        root = clone;
        window.elementorFrontend = {hooks:{addAction: (key, init) => init([document.body])}};
        window.dispatchEvent(new Event('elementor/frontend/init'));
    }
    if (widget) { root.style.width = widget + 'px'; }
    const form = root.querySelector('form');
    const fields = form.elements;
    const failure = key === 'failure';
    const result = scramble ? window.wsgCases[key].create : window.wsgSearchCases[failure ? 'one' : key];
    if (key !== 'empty') {
        const words = scramble ? window.wsgCases[key].words : result.layout.word_bank;
        if (!scramble) {
            fields.rows.value = result.layout.height;
            fields.columns.value = result.layout.width;
            fields.diagonals.checked = key !== 'sample' && !failure;
        }
        fields.title.value = key === 'long' ? 'Our journey through the solar system and beyond' :
            key === 'sample' ? 'Space explorers' : scramble ? 'Vocabulary practice' :
            ['ten','full'].includes(key) ? 'A walk in the woods' : 'Word explorers';
        fields.theme_id.value = theme;
        if (key === 'three') { fields.case_mode.value = 'lower'; }
        fields.words.value = failure ? 'AAAAA\nBBBBB\nCCCCC\nDDDDD\nEEEEE\nFFFFF' : words.join('\n');
        fields.words.dispatchEvent(new Event('input',{bubbles:true}));
        window.fetch = async () => ({ok:!failure,status:failure ? 422 : 200,
            json:async () => failure ? {code:'wsg_search_no_fit'} : result});
        form.requestSubmit();
    }
    await document.fonts.ready;
    for (let i = 0; i < 5; i++) { await new Promise(requestAnimationFrame); }
    const paper = root.querySelector('[data-wsg-paper]');
    const cell = paper.querySelector('td');
    if (result && !failure && !paper.querySelector(scramble ? 'ol li' : 'td')) { throw Error(name + ' missing result'); }
    const box = node => node && [node.getBoundingClientRect().width,node.getBoundingClientRect().height];
    const bank = root.querySelector('.wsg-paper__bank');
    const footers = [...root.querySelectorAll('.wsg-paper__footer')].map(footer => {
        const sheet = footer.closest('.wsg-generator__paper');
        const last = [...sheet.querySelectorAll('li,.wsg-paper__viewport')].filter(el => el.offsetHeight).at(-1);
        return {brand:footer.firstElementChild.textContent, height:box(footer)[1],
            bottom:sheet.getBoundingClientRect().bottom - footer.getBoundingClientRect().bottom,
            clearance:last && footer.getBoundingClientRect().top - last.getBoundingClientRect().bottom};
    });
    return {name, width, footers, height:Math.ceil(root.getBoundingClientRect().bottom + 24), paper:box(paper),
        cell:box(cell), font:cell && getComputedStyle(cell).fontSize, grid:box(paper.querySelector('table')),
        bankFont:bank && getComputedStyle(bank).fontSize, pages:[...root.querySelectorAll('.wsg-generator__paper')].map(page =>
            page.querySelectorAll('.wsg-paper__bank li').length), overflow:document.documentElement.scrollWidth-width};
}

export async function review(send, dir) {
    const reports = [];
    for (const scene of scenes) {
        const [name,width] = scene;
        await send('Emulation.setDeviceMetricsOverride',{width,height:6000,deviceScaleFactor:1,mobile:false});
        const url = pathToFileURL(join(dir,'suite.html')).href + '?' + name;
        await send('Page.navigate',{url});
        for (let i = 0; i < 100; i++) {
            const {result} = await send('Runtime.evaluate',{expression:'location.href === ' + JSON.stringify(url) + ' && document.readyState === "complete"'});
            if (result.value) { break; }
            await new Promise(resolve => setTimeout(resolve,50));
        }
        const response = await send('Runtime.evaluate',{expression:'(' + prepare + ')(' + JSON.stringify(scene) + ')',awaitPromise:true,returnByValue:true});
        if (response.exceptionDetails) { throw Error(response.exceptionDetails.exception.description); }
        const report = response.result.value;
        reports.push(report);
        const {data} = await send('Page.captureScreenshot',{captureBeyondViewport:true,clip:{x:0,y:0,width,height:report.height,scale:1}});
        writeFileSync(join(dir,name+'.png'),Buffer.from(data,'base64'));
        if (name === '10-mobile') { await keyboardReview(send,dir); }
    }
    writeFileSync(join(dir,'measurements.json'),JSON.stringify(reports,null,2));
}

// Real Chrome key events after capture. Never use a live endpoint.
async function keyboardReview(send, dir) {
    async function evaluate(expression) {
        const {result, exceptionDetails} = await send('Runtime.evaluate',{expression,returnByValue:true});
        if (exceptionDetails) { throw Error(exceptionDetails.exception.description); }
        return result.value;
    }
    async function key(key, windowsVirtualKeyCode) {
        for (const type of ['keyDown','keyUp']) {
            await send('Input.dispatchKeyEvent',{type,key,windowsVirtualKeyCode,
                text:type === 'keyDown' && key === 'Enter' ? '\r' : ''});
        }
    }
    const count = await evaluate(`window.controls = [...document.querySelectorAll('button:enabled, input, textarea, select, [tabindex="0"]')]
        .filter(el => el.getClientRects().length); controls.length`);
    const visited = [];
    for (let i = 0; i < count; i++) {
        await key('Tab',9);
        const info = await evaluate(`[controls.indexOf(document.activeElement), document.activeElement.name ||
            document.activeElement.textContent.slice(0,24), getComputedStyle(document.activeElement).outlineStyle]`);
        visited.push(info);
        if (info[0] !== i || info[2] === 'none') { throw Error('Tab order or focus ring ' + JSON.stringify(visited)); }
    }
    await key('ArrowRight',39);
    await new Promise(resolve => setTimeout(resolve,350));
    const scroll = await evaluate('document.activeElement.scrollLeft');
    if (!(scroll > 0)) { throw Error('Keyboard grid scroll failed'); }
    await evaluate('document.querySelector("[data-wsg-reset]").focus()');
    await key('Enter',13);
    if (!await evaluate('document.activeElement.name === "title" && !document.querySelector("table")')) {
        throw Error('Keyboard Reset failed ' + await evaluate('[document.activeElement.outerHTML.slice(0,80),document.querySelectorAll("table").length]'));
    }
    await evaluate(`window.calls = 0;
        window.fetch = async () => ({ok:true,status:200,json:async () => {
            window.calls++;
            return window.wsgSearchCases.sample;
        }})`);
    const focus = selector => evaluate('document.querySelector(' + JSON.stringify(selector) + ').focus()');
    for (const selector of ['[data-wsg-guide] button','[type=submit]','[data-wsg-action=shuffle]','[data-wsg-sample]']) {
        await focus(selector);
        await key('Enter',13);
        if (!await evaluate('document.querySelectorAll("td").length === 144')) { throw Error('Keyboard ' + selector); }
    }
    await focus('[data-wsg-reset]');
    await key('Enter',13);
    await send('Input.insertText',{text:'Practice'});
    await focus('[name=words]');
    await send('Input.insertText',{text:'Moon'});
    for (const field of ['case_mode','theme_id','columns','rows']) {
        await focus('[name=' + field + ']');
        await key('ArrowDown',40);
    }
    await focus('[name=diagonals]');
    await key(' ',32);
    const values = await evaluate(`[window.calls,...['title','words','case_mode','theme_id','columns','rows'].map(name =>
        document.querySelector('[name='+name+']').value), document.querySelector('[name=diagonals]').checked]`);
    if (values.join() !== '4,Practice,Moon,lower,botanical,11,11,false') { throw Error('Keyboard inputs ' + values); }
    writeFileSync(join(dir,'keyboard.json'),JSON.stringify({visited,scroll,values}));
}
