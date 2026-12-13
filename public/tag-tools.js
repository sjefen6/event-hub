import {t} from './language.js';

const byId = id => document.getElementById(id);
const storageKey = 'event-hub.tags.v1';
const notice = byId('notice');
const error = byId('error');
const uuidV4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

// The address written to a tag. Its pages, such as '/qr', take the same name.
function tagLink(id, name = '', page = '') {
    const link = new URL('/tag/' + encodeURIComponent(id) + page, location.origin);
    if (name) link.searchParams.set('name', name);
    return link.href;
}

function destination(value) {
    if (typeof value !== 'string') throw new Error();
    const address = value.trim();
    if (/^https?:\/\//i.test(address)) return new URL(address);

    const bare = address.replace(/^\/\//, '');
    // A host with a port (e.g. localhost:8091) also looks like a URL scheme.
    const hasScheme = /^[a-z][a-z0-9+.-]*:/i.test(bare);
    const hasPort = /^[^:/?#]+:\d+(?:[/?#]|$)/.test(bare);
    if ((hasScheme && !hasPort) || /^[/\\?#]/.test(bare)) throw new Error();
    return new URL('https://' + bare);
}

function createsLoop(tags, id) {
    const visited = new Set();
    while (tags.get(id)?.url) {
        if (visited.has(id)) return true;
        visited.add(id);
        const url = new URL(tags.get(id).url);
        const next = url.pathname.match(/^\/tag\/([^/]+)\/?$/);
        if (url.origin !== location.origin || !next) return false;
        id = decodeURIComponent(next[1]).toLowerCase();
        if (!uuidV4.test(id)) return false;
    }
    return false;
}

// The button path when a link triggers an event on this Event Hub.
function eventPath(address) {
    if (!address) return null;
    const url = new URL(address);
    const trigger = url.pathname.match(/^\/(?:app|hook)\/([^/]+)$/);
    return url.origin === location.origin && trigger ? '/app/' + trigger[1].toLowerCase() : null;
}

const eventLabels = new Map();

// Resolves to e.g. “☕ Coffee”, or '' when the event is unknown. Never registers an event.
function eventLabel(path) {
    if (!eventLabels.has(path)) {
        eventLabels.set(path, fetch(path + '/info')
            .then(response => response.ok ? response.json() : null)
            .then(event => event ? event.emoji + ' ' + event.name : '')
            .catch(() => ''));
    }
    return eventLabels.get(path);
}

// Validate backups and local data before using any of it for navigation.
function parseTags(json) {
    const data = JSON.parse(json);
    if (!data || typeof data !== 'object' || Array.isArray(data)) throw new Error();
    const tags = new Map();
    for (const [key, entry] of Object.entries(data)) {
        const id = uuidV4.test(key) ? key.toLowerCase() : key;
        if (tags.has(id) || typeof entry?.name !== 'string' || entry.name.length > 80) throw new Error();
        tags.set(id, {name: entry.name, url: entry.url === '' ? '' : destination(entry.url).href});
    }
    return tags;
}

function readTags() {
    return parseTags(localStorage.getItem(storageKey) ?? '{}');
}

function serialize(tags) {
    return JSON.stringify(Object.fromEntries(tags));
}

function save(tags) {
    localStorage.setItem(storageKey, serialize(tags));
}

function resetFeedback() {
    error.textContent = notice.textContent = byId('copyText').value = '';
    byId('manual').hidden = true;
}

function run(action) {
    resetFeedback();
    try {
        action();
    } catch {
        error.textContent = t('Could not use local storage. Check that the browser allows this site to store data.');
    }
}

// HTTP on the LAN may not expose the Clipboard API.
async function copy(text, message) {
    resetFeedback();
    try {
        await navigator.clipboard.writeText(text);
    } catch {
        const area = byId('copyText');
        area.value = text;
        byId('manual').hidden = false;
        area.focus();
        area.select();
        try {
            if (!document.execCommand('copy')) return;
        } catch {
            return;
        }
        resetFeedback();
    }
    notice.textContent = message;
}

byId('close').onclick = resetFeedback;

export {
    byId, notice, error, uuidV4, tagLink, destination, createsLoop, eventPath, eventLabel, eventLabels,
    parseTags, readTags, serialize, save, resetFeedback, run, copy,
};
