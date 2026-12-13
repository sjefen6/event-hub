// Run with Playwright and its browsers installed, against the local dev server.
const assert = require('node:assert/strict');
const {createHash, randomUUID} = require('node:crypto');
const {chromium, webkit} = require('playwright');

const base = process.argv[2] || 'http://127.0.0.1:8091';
const id = randomUUID();
const tag = base + '/tag/' + id;
const target = 'https://example.org/kaffe?test=1#fragment';

async function exercise(engine) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({viewport: {width: 360, height: 760}});
        page.setDefaultTimeout(4500);
        const errors = [];
        page.on('pageerror', err => errors.push(err.message));
        page.on('dialog', dialog => dialog.accept());
        // Simulate a phone without access to the system clipboard.
        await page.addInitScript(() => {
            Object.defineProperty(navigator, 'clipboard', {value: undefined});
            document.execCommand = () => false;
        });
        let requests = 0;
        await page.route('https://example.org/**', route => {
            requests++;
            return route.fulfill({contentType: 'text/html', body: 'OK'});
        });
        await page.goto(base);
        await page.click('.heading a');
        await page.waitForSelector('#pair');
        assert(await page.isVisible('#tag-guide'));
        const guide = await page.getAttribute('#tag-guide', 'href');
        assert.match(new URL(page.url()).pathname, /^\/tag\/[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/);
        await page.goto(tag + '?url=https://example.org/');
        await page.waitForSelector('#pair');
        for (const bad of ['javascript:void(0)', 'ftp://example.org', 'mailto:test@example.org', '/sti',
            tag, tag + '/?again', base + '/tag/' + id.toUpperCase()]) {
            await page.fill('#target', bad);
            await page.click('#connect button');
            await page.waitForSelector('#error:not(:empty)');
        }
        await page.fill('#target', 'example.org/kaffe?test=1#fragment');
        await page.fill('#name', 'Kaffe ☕');
        await page.click('#connect button');
        await page.waitForSelector('#saved');
        assert.equal(requests, 0);
        await page.click('#address');
        const copied = new URL(await page.inputValue('#copyText'));
        assert.equal(copied.origin + copied.pathname, tag);
        assert.deepEqual([...copied.searchParams], [['name', 'Kaffe ☕']]);
        await page.click('#close');
        // A link without a receipt is opened after a countdown.
        await page.click('#try');
        await page.waitForSelector('#forward');
        assert.equal(await page.textContent('#forward-title'), 'Kaffe ☕');
        assert.equal(await page.textContent('#forward p'), 'Sending you on to example.org in 3 seconds.');
        assert.equal(await page.getAttribute('#destination', 'href'), target);
        assert.equal(requests, 0);
        await page.waitForFunction(() => document.getElementById('countdown').textContent === '1 second');
        await page.waitForURL(target, {timeout: 8000});
        assert.equal(requests, 1);
        // The link opens the address at once, and the tag page leaves the history.
        await page.goto(base);
        await page.goto(tag);
        await page.click('#destination');
        await page.waitForURL(target);
        assert.equal(requests, 2);
        await page.goBack();
        await page.waitForURL(base + '/');
        // Edit tag stops the countdown.
        await page.goto(tag);
        await page.click('#edit');
        await page.waitForSelector('#pair');
        assert.equal(page.url(), tag + '/edit');
        assert.equal(await page.inputValue('#target'), target);
        await page.waitForTimeout(3500);
        assert.equal(page.url(), tag + '/edit');
        assert.equal(requests, 2);
        await page.goBack();
        await page.waitForURL(base + '/');

        const other = await browser.newPage();
        await other.goto(tag);
        assert(await other.isVisible('#pair'));
        await other.close();

        await page.goto(base);
        assert.equal(await page.textContent('#list strong'), 'Kaffe ☕');
        assert(!(await page.innerText('body')).includes('/kaffe?'));
        // The QR code holds the tag link with its name.
        await page.click('#list .code');
        await page.waitForSelector('#download[href^="blob:"]');
        assert.equal(page.url(), tag + '/qr?name=Kaffe+%E2%98%95');
        assert.equal(await page.getAttribute('#qr', 'aria-label'), 'Kaffe ☕. QR code with the tag link');
        assert.equal(await page.getAttribute('#download', 'download'), 'Kaffe ☕.png');
        assert(await page.evaluate(async link => {
            const {qrCode} = await import('/qr.js');
            const rows = qrCode(link);
            const canvas = document.getElementById('qr');
            const image = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data;
            const scale = canvas.width / (rows.length + 8);
            // The name takes one line above the code. The icon and Event Hub are under it.
            const top = Math.round(canvas.width * .115);
            const colours = (from, to) => {
                const found = new Set();
                for (let i = from * canvas.width * 4; i < to * canvas.width * 4; i += 4) found.add(image.slice(i, i + 3).join());
                return found;
            };
            // Read the middle of each module. Four light modules surround the code.
            const dark = (x, y) => image[((top + Math.floor((y + 4.5) * scale)) * canvas.width + Math.floor((x + 4.5) * scale)) * 4] === 0;
            return Number.isInteger(scale) && canvas.width >= 1000 && !dark(-1, -1) && !dark(rows.length, rows.length)
                && rows.every((row, y) => row.every((on, x) => dark(x, y) === on))
                && canvas.height === top + canvas.width + Math.round(canvas.width * .13) && colours(0, top).has('20,44,57')
                && ['147,51,234', '20,44,57', '81,101,118'].every(colour => colours(top + canvas.width, canvas.height).has(colour));
        }, copied.href));
        // Both codes were read back with jsQR and are equal to those of Nayuki's QR Code generator.
        const codes = await page.evaluate(async texts => {
            const {qrCode} = await import('/qr.js');
            return texts.map(text => qrCode(text).map(row => row.map(Number).join('')).join('\n'));
        }, ['Event Hub', 'https://events.example.com/tag/28283490-6103-4b33-b4e7-fb188d82b61e?name=' + 'R%C3%B8d+'.repeat(20)]);
        assert.deepEqual(codes.map(code => createHash('sha256').update(code).digest('hex')), [
            'f753e4f04bce6699cbccb8ed0d2e3253be928bda05fb9bf64cd0a8e3b2ade9ba',
            '192b1a2082a0fbc4669b0d15cf3606e6ed22bd22c0e4a0f9f064edbdad8b6eba',
        ]);
        // The editor links to the code for the name in the field, saved or not.
        await page.goto(tag + '/edit');
        await page.fill('#name', 'Te');
        await page.click('#code-link');
        await page.waitForURL(tag + '/qr?name=Te');
        await page.waitForSelector('#qr[aria-label^="Te. "]');
        await page.goto(base);
        assert.equal(await page.textContent('#list strong'), 'Kaffe ☕');
        await page.click('#export');
        const backup = await page.inputValue('#copyText');
        assert.equal(JSON.parse(backup)[id].url, target);
        await page.click('#close');
        await page.click('.delete');
        assert(await page.isVisible('#empty'));
        await page.goto(tag);
        assert(await page.isVisible('#pair'));

        await page.goto(base);
        await page.click('#import');
        const invalid = {...JSON.parse(backup), [randomUUID()]: {name: 'Bad', url: 'data:text/plain,bad'}};
        await page.fill('#backup', JSON.stringify(invalid));
        await page.click('#restore button');
        assert(await page.isVisible('#error'));
        assert(await page.isVisible('#empty'));
        const old = {'1': {name: 'Gammel', url: target}};
        await page.fill('#backup', JSON.stringify({...JSON.parse(backup), ...old}));
        await page.click('#restore button');
        assert.equal(await page.textContent('#error'), 'Invalid');
        assert(await page.isVisible('#empty'));
        await page.fill('#backup', backup);
        await page.click('#restore button');
        await page.waitForSelector('#list li');
        for (const width of [320, 375, 728]) {
            await page.setViewportSize({width, height: 760});
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        }
        await page.goto(base + '/tag/' + id.toUpperCase());
        await page.click('#destination');
        await page.waitForURL(target);
        assert.equal(requests, 3);

        await page.goto(base);
        await page.evaluate(data => localStorage.setItem('event-hub.tags.v1', data),
            JSON.stringify({...JSON.parse(backup), ...old}));
        const response = await page.goto(base + '/tag/1?name=Rød');
        assert.equal(response.status(), 400);
        assert.equal(await page.textContent('h1'), 'Invalid');
        await page.click('a[href="/"]');
        await page.waitForSelector('#manager');
        assert.equal(await page.locator('#list li').count(), 2);
        assert.equal(await page.textContent('#list li:has-text("Gammel") small'), 'Invalid');
        assert(await page.isHidden('#list li:has-text("Gammel") .code'));
        await page.click('#export');
        assert.equal(await page.inputValue('#copyText'), backup);
        await page.click('#close');
        await page.click('#list li:has-text("Gammel") .delete');
        assert.equal(await page.locator('#list li').count(), 1);

        // Four tags can be named first and linked independently later.
        const colors = ['Rød', 'Gul', 'Blå', 'Grønn'];
        const ids = colors.map(() => randomUUID());
        for (const [i, color] of colors.entries()) {
            await page.goto(base + '/tag/' + ids[i] + '?name=' + encodeURIComponent(color));
            assert.equal(await page.inputValue('#name'), color);
            assert.equal(await page.inputValue('#target'), '');
            await page.click('#connect button');
            await page.waitForURL(base + '/');
        }
        assert.equal(await page.locator('#list .unlinked').count(), 4);
        assert.deepEqual(await page.locator('#list strong').allTextContents(), ['Kaffe ☕', ...colors]);
        await page.click('#export');
        const all = await page.inputValue('#copyText');
        assert.deepEqual(JSON.parse(all)[ids[0]], {name: 'Rød', url: ''});
        await page.click('#close');
        await page.click('#list li:has-text("Rød") .delete');
        await page.click('#import');
        await page.fill('#backup', all);
        await page.click('#restore button');
        await page.waitForSelector('#list li:has-text("Rød")');
        const red = base + '/tag/' + ids[0];
        await page.goto(red + '?name=Overstyr&url=https://example.org/');
        assert.equal(await page.inputValue('#name'), 'Rød');
        assert.equal(await page.inputValue('#target'), '');
        await page.goto(base);
        await page.click('#list li:has-text("Rød") .edit');
        await page.fill('#name', 'Rød kopp');
        await page.fill('#target', target);
        await page.click('#connect button');
        await page.waitForSelector('#saved');
        assert.equal(requests, 3);
        await page.goto(red + '?name=Rød');
        await page.click('#destination');
        await page.waitForURL(target);
        assert.equal(requests, 4);
        await page.goto(base);
        assert.equal(await page.locator('#list .unlinked').count(), 3);
        await page.click('#list li:has-text("Rød kopp") .edit');
        await page.waitForSelector('#pair');
        assert(await page.isVisible('#tag-guide'));
        assert.equal(await page.getAttribute('#tag-guide', 'href'), guide);
        assert.equal(await page.inputValue('#target'), target);
        await page.fill('#target', '');
        await page.click('#connect button');
        await page.waitForURL(base + '/');
        await page.goto(red + '?name=Rød');
        assert.equal(await page.inputValue('#name'), 'Rød kopp');
        assert.equal(await page.inputValue('#target'), '');
        assert.equal(requests, 4);
        for (const [input, expected] of [
            [' vg.no ', 'https://vg.no/'],
            ['//example.org/test', 'https://example.org/test'],
            ['example.org:8443/test', 'https://example.org:8443/test'],
            ['192.168.1.147:8091/', 'https://192.168.1.147:8091/'],
            ['http://localhost:8091/test', 'http://localhost:8091/test'],
        ]) {
            await page.fill('#target', input);
            await page.click('#connect button');
            await page.waitForSelector('#saved');
            await page.goto(red + '/edit');
            await page.waitForSelector('#pair');
            assert.equal(await page.inputValue('#target'), expected);
        }
        assert.deepEqual(errors, []);
        console.log(engine.name(), 'OK');
    } finally {
        await browser.close();
    }
}

async function colors(engine) {
    const browser = await engine.launch();
    try {
        for (const colorScheme of ['light', 'dark']) {
            const page = await browser.newPage({colorScheme});
            await page.goto(tag);
            await page.waitForSelector('#pair');
            // Sum the colour channels: dark text on a light page, and the reverse in dark mode.
            const [canvas, text, field] = await page.evaluate(() => ['html', 'h1', '#name'].map(selector => {
                const style = getComputedStyle(document.querySelector(selector));
                const color = selector === 'h1' ? style.color : style.backgroundColor;
                return color.match(/\d+/g).slice(0, 3).reduce((sum, channel) => sum + +channel, 0);
            }));
            const dark = colorScheme === 'dark';
            assert.equal(canvas < text, dark, colorScheme + ' page');
            assert.equal(field < text, dark, colorScheme + ' field');
        }
        console.log(engine.name(), 'colour schemes OK');
    } finally {
        await browser.close();
    }
}

(async () => {
    for (const engine of [chromium, webkit]) {
        await exercise(engine);
        await colors(engine);
    }
})();
