import {byId, copy, error, eventLabel, eventLabels, eventPath, readTags, resetFeedback, run, save, uuidV4} from './tag-tools.js';

const setup = document.querySelector('.setup');
const name = setup.querySelector('h1').textContent;
const path = setup.dataset.app;
const appUrl = location.origin + path;
const device = byId('device');
const picker = byId('tag');
const form = byId('link-tag');
const linkButton = byId('link-button');
eventLabels.set(path, Promise.resolve(setup.dataset.emoji + ' ' + name));

function showDevice() {
    const android = device.value === 'android';
    byId('ios').hidden = android;
    byId('android').hidden = !android;
}

function showMethod(nfc) {
    // Home-screen bookmarks must open the trigger. NFC setup can safely reload.
    history.replaceState(null, '', nfc ? path + '/add#nfc' : path);
    setup.classList.toggle('nfc', nfc);
    device.hidden = nfc;
    byId('home').setAttribute('aria-pressed', String(!nfc));
    byId('nfc-button').setAttribute('aria-pressed', String(nfc));
    byId('instructions').hidden = nfc;
    byId('pairing').hidden = !nfc;
    byId('summary').textContent = nfc
        ? 'Registrer «' + name + '» med en Event Hub-brikke.'
        : 'Ett trykk på ikonet registrerer «' + name + '».';
    resetFeedback();
    if (nfc) run(loadTags);
}

function tagStatus(address) {
    if (!address) return 'free';
    return eventPath(address) === path ? 'current' : 'other';
}

function showAction() {
    const status = picker.selectedOptions[0]?.dataset.status;
    linkButton.hidden = !status || status === 'current';
    linkButton.textContent = status === 'other' ? 'Erstatt koblingen til brikken' : 'Koble til brikken';
    byId('current-tag').textContent = status === 'current' ? 'Allerede koblet til «' + name + '».' : '';
}

function loadTags() {
    const tags = readTags();
    picker.replaceChildren(new Option('Velg brikke', ''));
    for (const [id, entry] of tags) {
        if (!uuidV4.test(id)) continue;
        const status = tagStatus(entry.url);
        const label = entry.name || id;
        const option = new Option({free: '✅ ', current: '🔗 ', other: '⚠️ '}[status] + label, id);
        option.dataset.status = status;
        picker.add(option);
        const event = eventPath(entry.url);
        if (event) {
            eventLabel(event).then(linked => {
                if (linked) option.text += ' · ' + linked;
            });
        }
    }
    form.hidden = picker.length === 1;
    byId('linked').hidden = true;
    showAction();
}

form.onsubmit = event => {
    event.preventDefault();
    run(() => {
        const tags = readTags();
        const id = picker.value;
        const tag = tags.get(id);
        const status = picker.selectedOptions[0]?.dataset.status;
        if (!tag || !uuidV4.test(id) || tagStatus(tag.url) !== status) {
            loadTags();
            error.textContent = 'Brikkelisten er endret. Velg brikke på nytt.';
            return;
        }
        if (status === 'current') return;
        const label = tag.name || id;
        if (tag.url &&
            !confirm('Erstatte koblingen til «' + label + '» med «' + name + '»?')) return;
        tag.url = appUrl;
        save(tags);
        form.hidden = true;
        byId('linked').hidden = false;
        byId('linked-title').textContent = '«' + label + '» er koblet til «' + name + '».';
    });
};

picker.onchange = showAction;
byId('copy-link').onclick = () => copy(appUrl, 'Registreringslenken er kopiert.');
byId('another').onclick = () => run(loadTags);
byId('nfc-button').onclick = () => showMethod(true);
byId('home').onclick = () => showMethod(false);
device.onchange = showDevice;
if (/Android/i.test(navigator.userAgent)) device.value = 'android';
showDevice();
showMethod(location.hash === '#nfc');
function refreshTags() {
    if (!byId('pairing').hidden) run(loadTags);
}
window.addEventListener('storage', refreshTags);
window.addEventListener('pageshow', event => {
    if (event.persisted) refreshTags();
});
