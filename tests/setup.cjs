// Run via BROWSER_TESTS=1 ./tests/run.sh against the disposable test database.
const {chromium, webkit, devices} = require('playwright');
const assert = require('node:assert/strict');
const {randomUUID} = require('node:crypto');

const base = process.argv[2];
async function exercise(engine, profile, platform) {
    const api = base + '/api/' + randomUUID();
    const response = await fetch(api + '/endpoints', {
        method: 'POST', headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({name: 'Kaffe <&>', emoji: '☕', background_color: '#fec78b'}),
    });
    assert.equal(response.status, 201);
    const endpoint = await response.json();
    const setup = base + new URL(endpoint.install_url).pathname;
    const app = setup.slice(0, -4);
    const count = async () => (await (await fetch(api + '/events')).json()).events.length;
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({...devices[profile]});
        page.setDefaultTimeout(5000);
        const errors = [];
        page.on('pageerror', err => errors.push(err.message));
        await page.addInitScript(() => {
            Object.defineProperty(navigator, 'clipboard', {value: undefined});
            document.execCommand = () => false;
        });
        await page.goto(setup);
        await page.waitForURL(app);
        assert.equal(await page.inputValue('#device'), platform);
        assert(await page.isVisible('#' + platform));
        assert.equal(await page.textContent('h1'), 'Kaffe <&>');
        await page.click('#nfc-button');
        assert.equal(page.url(), setup + '#nfc');
        assert(!await page.isVisible('#link-tag'));
        assert(!await page.isVisible('#device'));
        assert.deepEqual(await page.locator('#pairing h2:visible').allTextContents(), ['New tag']);
        assert(!await page.isVisible('#link-button'));
        assert(await page.isVisible('#copy-link'));
        await page.click('#copy-link');
        const copied = await page.inputValue('#copyText');
        assert.equal(copied, app);
        assert.equal(await page.evaluate(() => localStorage.getItem('event-hub.tags.v1')), null);
        await page.click('#close');
        await page.click('#home');
        assert(await page.isVisible('#device'));
        await page.selectOption('#device', platform === 'ios' ? 'android' : 'ios');
        assert(await page.isVisible(platform === 'ios' ? '#android' : '#ios'));
        assert.equal(page.url(), app);
        // Simulate scanning a public tag URL and pasting the registration URL.
        const tag = base + '/tag/' + randomUUID() + '?name=R%C3%B8d';
        await page.goto(tag);
        await page.fill('#target', copied);
        await page.click('#connect button');
        await page.waitForSelector('#saved');
        const id = randomUUID();
        const existing = base + '/tag/' + id;
        await page.goto(existing + '?name=Gul');
        await page.click('#connect button');
        await page.waitForURL(base + '/');
        await page.goto(setup + '#nfc');
        assert.deepEqual(await page.locator('#pairing h2:visible').allTextContents(), ['Saved tag', 'New tag']);
        assert(await page.isVisible('#link-tag'));
        assert(await page.isVisible('#copy-link'));
        assert(!await page.isVisible('#link-button'));
        assert.deepEqual(await page.locator('#tag option').allTextContents(),
            ['Choose a tag', '🔗 Rød · ☕ Kaffe <&>', '✅ Gul']);
        await page.selectOption('#tag', {label: '🔗 Rød · ☕ Kaffe <&>'});
        assert(!await page.isVisible('#link-button'));
        assert.equal(await page.textContent('#current-tag'), 'Already linked to “Kaffe <&>”.');
        await page.selectOption('#tag', '');
        assert(!await page.isVisible('#link-button'));
        assert.equal(await page.textContent('#current-tag'), '');
        await page.selectOption('#tag', id);
        assert.equal(await page.textContent('#link-button'), 'Link to the tag');
        await page.click('#link-button');
        await page.waitForSelector('#linked');
        assert.match(await page.textContent('#linked-title'), /Gul/);
        await page.click('#another');
        await page.waitForSelector('#link-tag');
        assert.equal(await page.inputValue('#tag'), '');
        assert.equal(await page.textContent('#tag option:last-child'), '🔗 Gul · ☕ Kaffe <&>');
        assert(!await page.isVisible('#link-button'));
        assert.equal(await count(), 0);

        await page.goto(tag);
        await page.waitForSelector('time');
        assert.equal(await count(), 1);
        await page.reload();
        assert.equal(await count(), 1);
        await page.click('a.tag');
        await page.waitForSelector('#pair');
        assert.equal(page.url(), tag.split('?')[0] + '/edit');
        assert.equal(await page.inputValue('#name'), 'Rød');
        assert.equal(await page.inputValue('#target'), app);
        assert.equal(await count(), 1);
        await page.goto(existing);
        await page.waitForSelector('time');
        assert.equal(await count(), 2);
        // Undo deletes the event. The receipt then offers to record it again.
        const undone = page.url();
        await page.click('.choices button');
        await page.waitForSelector('.deleted');
        assert.equal(page.url(), undone);
        assert.equal(await count(), 1);
        await page.reload();
        assert(await page.isVisible('.deleted'));
        assert.equal(await page.locator('.choices button').count(), 0);
        await page.click('.choices a');
        await page.waitForSelector('.success');
        assert.notEqual(page.url(), undone);
        assert.equal(await page.getAttribute('a.tag', 'href'), '/tag/' + id + '/edit');
        assert.equal(await count(), 2);

        // Tags linked to other events on this Event Hub show that event too.
        const tea = await (await fetch(api + '/endpoints', {
            method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({name: 'Te', emoji: '🍵', background_color: '#cfe8cf'}),
        })).json();
        await page.goto(existing + '/edit');
        const webhook = base + new URL(tea.webhook_url).pathname.toUpperCase().replace('/HOOK/', '/hook/');
        await page.fill('#target', webhook);
        await page.click('#connect button');
        await page.waitForSelector('#saved');
        // The webhook address is an API call: the tag opens it as is, without a receipt.
        await page.goto(existing);
        await page.click('#destination');
        await page.waitForURL(webhook);
        assert.equal(JSON.parse(await page.innerText('body')).ok, true);
        assert.equal(await count(), 3);
        await page.goto(base);
        await page.waitForSelector('#list li:has-text("Gul") small:text-is("🍵 Te")');
        await page.waitForSelector('#list li:has-text("Rød") small:text-is("☕ Kaffe <&>")');
        await page.goto(setup + '#nfc');
        await page.waitForFunction(() => document.querySelector('#tag option:last-child').text === '⚠️ Gul · 🍵 Te');
        await page.selectOption('#tag', id);
        assert.equal(await page.textContent('#link-button'), 'Replace the tag’s link');
        assert.equal(await count(), 3);

        await page.goto(existing + '/edit');
        await page.fill('#target', 'example.org');
        await page.click('#connect button');
        await page.waitForSelector('#saved');
        await page.goto(setup + '#nfc');
        await page.selectOption('#tag', id);
        assert.equal(await page.textContent('#tag option:last-child'), '⚠️ Gul');
        assert.equal(await page.textContent('#link-button'), 'Replace the tag’s link');
        page.once('dialog', dialog => dialog.dismiss());
        await page.click('#link-button');
        assert(await page.isVisible('#link-tag'));
        await page.goto(existing + '/edit');
        await page.waitForSelector('#pair');
        assert.equal(await page.inputValue('#target'), 'https://example.org/');
        await page.goto(setup + '#nfc');
        await page.selectOption('#tag', id);
        page.once('dialog', dialog => dialog.accept());
        await page.click('#link-button');
        await page.waitForSelector('#linked');
        await page.goto(existing + '/edit');
        await page.waitForSelector('#pair');
        assert.equal(await page.inputValue('#target'), app);
        assert.equal(await count(), 3);

        // A browser that prefers Norwegian gets the same pages in Norwegian.
        const norwegian = await browser.newPage({...devices[profile], locale: 'nb-NO'});
        norwegian.on('pageerror', err => errors.push(err.message));
        await norwegian.goto(setup + '#nfc');
        assert.equal(await norwegian.getAttribute('html', 'lang'), 'nb');
        assert.equal(await norwegian.textContent('#summary'), 'Registrer «Kaffe <&>» med en Event Hub-brikke.');
        assert.equal((await norwegian.textContent('#copy-link')).trim(), 'Kopier registreringslenke');
        await norwegian.click('#home');
        assert.equal(await norwegian.textContent('#summary'), 'Ett trykk på ikonet registrerer «Kaffe <&>».');
        await norwegian.goto(app);
        await norwegian.waitForSelector('time');
        assert.equal(await norwegian.textContent('.success'), '✓ Registrert');
        assert.equal(await norwegian.locator('a.tag').count(), 0);
        const [shown, expected] = await norwegian.evaluate(() => [document.getElementById('date').textContent,
            new Date(document.querySelector('time').dateTime).toLocaleDateString('nb-NO', {dateStyle: 'long'})]);
        assert.equal(shown, expected);
        assert.equal(await count(), 4);

        // A toggle: the receipt names the state, and its buttons record the opposite or the same state.
        const lamp = await (await fetch(api + '/endpoints', {
            method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({name: 'Lampe', emoji: '💡', background_color: '#ffd86b', toggle: 'on-off'}),
        })).json();
        const state = async () => (await (await fetch(api + '/endpoints')).json()).find(row => row.id === lamp.id).state;
        const lampApp = base + new URL(lamp.install_url).pathname.slice(0, -4);
        // On the setup page, a toggle's icon or tag can flip the state or record a given one.
        await page.goto(lampApp + '/add');
        await page.waitForURL(lampApp);
        assert.deepEqual(await page.locator('.states button').allTextContents(), ['Toggle', 'Switch on', 'Switch off']);
        await page.click('.states [data-state=false]');
        assert.equal(page.url(), lampApp + '?state=false');
        assert.equal(await page.getAttribute('link[rel=manifest]', 'href'),
            new URL(lampApp).pathname + '/manifest.webmanifest?state=false');
        await page.click('#nfc-button');
        await page.click('#copy-link');
        assert.equal(await page.inputValue('#copyText'), lampApp + '?state=false');
        await page.click('#close');
        await page.selectOption('#tag', id);
        page.once('dialog', dialog => dialog.accept());
        await page.click('#link-button');
        await page.waitForSelector('#linked');
        await page.click('#another');
        await page.selectOption('#tag', id);
        assert.equal(await page.textContent('#current-tag'), 'Already linked to “Lampe”.');
        await page.click('.states [data-state=""]');
        await page.selectOption('#tag', id);
        assert.equal(await page.textContent('#link-button'), 'Replace the tag’s link');
        await page.click('#home');
        assert.equal(page.url(), lampApp);
        assert.equal(await state(), null);
        await page.goto(existing);
        await page.waitForSelector('.success:text-is("✓ Switched off")');
        assert.equal(await page.getAttribute('a.tag', 'href'), '/tag/' + id + '/edit');
        await page.goto(lampApp);
        await page.waitForSelector('time');
        assert.equal(await page.textContent('.success'), '✓ Switched on');
        assert.deepEqual(await page.locator('.choices :is(a, button)').allTextContents(), ['Undo', 'Switch off']);
        await page.click('.choices a');
        await page.waitForSelector('.success:text-is("✓ Switched off")');
        assert.equal(await state(), false);
        const first = page.url();
        await page.click('a.same');
        await page.waitForURL(url => url.href !== first);
        assert.equal(await page.textContent('.success'), '✓ Switched off');
        await page.click('.choices button');
        await page.waitForSelector('.deleted');
        assert.deepEqual(await page.locator('.choices :is(a, button)').allTextContents(), ['Switch off', 'Switch on']);
        assert.equal(await page.locator('a.same').count(), 0);
        assert.equal(await state(), false);
        await page.click('.choices a:text-is("Switch on")');
        await page.waitForSelector('.success:text-is("✓ Switched on")');
        assert.equal(await state(), true);
        for (const width of [320, 390]) {
            await page.setViewportSize({width, height: 760});
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        }
        assert.deepEqual(errors, []);
        console.log('OK:', engine.name(), 'home screen, NFC, receipts and toggles');
    } finally {
        await browser.close();
    }
}

(async () => {
    await exercise(chromium, 'Pixel 7', 'android');
    await exercise(webkit, 'iPhone 13', 'ios');
})();
