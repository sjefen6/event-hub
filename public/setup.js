import {byId, copy, error, eventLabel, eventLabels, eventPath, readTags, resetFeedback, run, save, uuidV4} from './tag-tools.js';
import {t} from './language.js';

const setup = document.querySelector('.setup');
const name = setup.querySelector('h1').textContent;
const path = setup.dataset.app;
// On a toggle, the state that a tap records. Empty takes the opposite of the current state.
let state = '';
const trigger = () => path + (state ? '?state=' + state : '');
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
    history.replaceState(null, '', nfc ? path + '/add#nfc' : trigger());
    setup.classList.toggle('nfc', nfc);
    device.hidden = nfc;
    byId('home').setAttribute('aria-pressed', String(!nfc));
    byId('nfc-button').setAttribute('aria-pressed', String(nfc));
    byId('instructions').hidden = nfc;
    byId('pairing').hidden = !nfc;
    byId('summary').textContent = nfc
        ? t('Record “{name}” with an Event Hub tag.', {name})
        : t('One tap on the icon records “{name}”.', {name});
    resetFeedback();
    if (nfc) run(loadTags);
}

function tagStatus(address) {
    if (!address) return 'free';
    const same = eventPath(address) === path && (new URL(address).searchParams.get('state') ?? '') === state;
    return same ? 'current' : 'other';
}

function showAction() {
    const status = picker.selectedOptions[0]?.dataset.status;
    linkButton.hidden = !status || status === 'current';
    linkButton.textContent = status === 'other' ? t('Replace the tag’s link') : t('Link to the tag');
    byId('current-tag').textContent = status === 'current' ? t('Already linked to “{name}”.', {name}) : '';
}

function loadTags() {
    const tags = readTags();
    picker.replaceChildren(new Option(t('Choose a tag'), ''));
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
            error.textContent = t('The tag list has changed. Choose a tag again.');
            return;
        }
        if (status === 'current') return;
        const label = tag.name || id;
        if (tag.url &&
            !confirm(t('Replace the link for “{tag}” with “{name}”?', {tag: label, name}))) return;
        tag.url = location.origin + trigger();
        save(tags);
        form.hidden = true;
        byId('linked').hidden = false;
        byId('linked-title').textContent = t('“{tag}” is linked to “{name}”.', {tag: label, name});
    });
};

picker.onchange = showAction;
byId('copy-link').onclick = () => copy(location.origin + trigger(), t('Event link copied.'));
for (const choice of document.querySelectorAll('.states button')) {
    choice.onclick = () => {
        state = choice.dataset.state;
        for (const other of choice.parentElement.children) other.setAttribute('aria-pressed', String(other === choice));
        // The Home Screen icon gets its address from the manifest or from the page address.
        document.querySelector('link[rel=manifest]').href = path + '/manifest.webmanifest' + (state ? '?state=' + state : '');
        showMethod(setup.classList.contains('nfc'));
    };
}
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
