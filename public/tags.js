import {
    byId, notice, error, uuidV4, tagLink, destination, createsLoop, eventPath, eventLabel,
    parseTags, readTags, serialize, save, resetFeedback, run, copy,
} from './tag-tools.js';
import {t} from './language.js';

const pair = byId('pair');

function openTag() {
    const id = pair.dataset.tag;
    const stored = readTags();
    const saved = stored.get(id);
    if (saved?.url && !pair.hasAttribute('data-edit')) {
        if (createsLoop(stored, id)) {
            error.textContent = t('The tag points back to itself. Remove the link on the home page.');
            return;
        }
        const url = new URL(saved.url);
        if (url.origin === location.origin && /^\/app\/[^/]+$/.test(url.pathname)) {
            // Name the tag for a button here, so that the receipt can link back to it.
            url.searchParams.set('tag', id);
            location.replace(url);
        } else {
            forward(url, saved.name);
        }
        return;
    }
    const name = byId('name');
    const target = byId('target');
    const suggestion = new URLSearchParams(location.search).get('name') ?? '';
    name.value = saved?.name ?? suggestion.trim().slice(0, name.maxLength);
    target.value = saved?.url ?? '';
    if (saved) {
        byId('title').textContent = t('Edit tag');
        byId('connect').querySelector('button').textContent = t('Save changes');
    }
    pair.hidden = byId('address').hidden = false;
    byId('address').onclick = () => copy(tagLink(id, name.value.trim()), t('Tag link copied.'));
    byId('connect').onsubmit = event => {
        event.preventDefault();
        run(() => {
            let url = null;
            try {
                if (target.value.trim()) url = destination(target.value);
            } catch {
                error.textContent = t('Invalid link');
                return;
            }
            const tags = readTags();
            const current = tags.get(id);
            if (current?.url !== saved?.url || current?.name !== saved?.name) {
                error.textContent = t('The tag was changed in another tab. Reload the page.');
                return;
            }
            tags.set(id, {name: name.value.trim(), url: url?.href ?? ''});
            if (createsLoop(tags, id)) {
                error.textContent = t('A tag cannot point back to itself.');
                return;
            }
            save(tags);
            if (!url) {
                location.replace('/');
                return;
            }
            target.value = '';
            pair.hidden = true;
            byId('host').textContent = url.host;
            byId('saved').hidden = false;
            byId('try').focus();
        });
    };
}

// Other links have no receipt. Wait a few seconds, so that the tag can still be edited.
function forward(url, name) {
    const link = byId('destination');
    link.textContent = url.host;
    link.href = url;
    if (name) byId('forward-title').textContent = name;
    let seconds = 3;
    let timer;
    const tick = () => {
        if (seconds === 0) {
            location.replace(url);
            return;
        }
        byId('countdown').textContent = seconds === 1 ? t('1 second') : t('{count} seconds', {count: seconds});
        seconds--;
        timer = setTimeout(tick, 1000);
    };
    // Leave by replacing this page. If it stayed in the history, Back would send the reader on again.
    for (const choice of [link, byId('edit')]) {
        choice.onclick = event => {
            event.preventDefault();
            clearTimeout(timer);
            location.replace(choice.href);
        };
    }
    tick();
    byId('forward').hidden = false;
}

function renderTags() {
    const tags = readTags();
    byId('manager').hidden = false;
    byId('empty').hidden = tags.size > 0;
    byId('export').hidden = ![...tags.keys()].some(id => uuidV4.test(id));
    const list = byId('list');
    list.replaceChildren();
    for (const [id, {name, url}] of tags) {
        const row = byId('row').content.firstElementChild.cloneNode(true);
        const label = name || id;
        const edit = row.querySelector('.edit');
        row.querySelector('strong').textContent = label;
        const detail = row.querySelector('small');
        const address = row.querySelector('.address');
        if (uuidV4.test(id)) {
            edit.href = tagLink(id) + '/edit';
            edit.setAttribute('aria-label', url ? t('Edit {tag}', {tag: label}) : t('Add a link to {tag}', {tag: label}));
            detail.textContent = url ? new URL(url).host : t('Add link');
            const event = eventPath(url);
            if (event) {
                eventLabel(event).then(linked => {
                    if (linked) detail.textContent = linked;
                });
            }
            detail.classList.toggle('unlinked', !url);
            address.setAttribute('aria-label', t('Copy the tag link for {tag}', {tag: label}));
            address.onclick = () => copy(tagLink(id, name), t('Tag link copied.'));
        } else {
            detail.textContent = t('Invalid');
            address.hidden = true;
        }
        const remove = row.querySelector('.delete');
        remove.setAttribute('aria-label', t('Delete the tag {tag}', {tag: label}));
        remove.onclick = () => run(() => {
            if (!confirm(t('Delete the tag “{tag}” from this browser?', {tag: label}))) return;
            const current = readTags();
            current.delete(id);
            save(current);
            renderTags();
            notice.textContent = t('Tag deleted.');
        });
        list.append(row);
    }
}

function manageTags() {
    byId('export').onclick = () => run(() => {
        const tags = readTags();
        const valid = new Map([...tags].filter(([id]) => uuidV4.test(id)));
        const warning = valid.size < tags.size ? ' ' + t('Tags with an invalid ID are left out.') : '';
        if (confirm(t('Copy tags, including secret links?') + warning)) {
            copy(serialize(valid), t('Tags copied.'));
        }
    });
    const restore = byId('restore');
    byId('import').onclick = () => {
        resetFeedback();
        restore.hidden = !restore.hidden;
        byId('import').setAttribute('aria-expanded', String(!restore.hidden));
        if (!restore.hidden) byId('backup').focus();
        else restore.reset();
    };
    restore.onsubmit = event => {
        event.preventDefault();
        run(() => {
            const tags = readTags();
            let imported;
            try {
                imported = parseTags(byId('backup').value);
                if (!imported.size) throw new Error();
            } catch {
                error.textContent = t('Invalid copy. Paste the whole text from “Copy tags”.');
                return;
            }
            for (const [id, entry] of imported) {
                if (!uuidV4.test(id)) {
                    error.textContent = t('Invalid');
                    return;
                }
                const current = tags.get(id);
                if (current?.url && entry.url && current.url !== entry.url) {
                    error.textContent = t('“{tag}” already has a different link. No tags were imported.', {tag: id});
                    return;
                }
                tags.set(id, {name: current?.name || entry.name, url: current?.url || entry.url});
            }
            save(tags);
            byId('import').click();
            renderTags();
            notice.textContent = t('Tags imported.');
        });
    };
    window.addEventListener('storage', () => run(renderTags));
    window.addEventListener('pageshow', event => {
        if (event.persisted) run(renderTags);
    });
    renderTags();
}

if (pair && document.prerendering) {
    document.addEventListener('prerenderingchange', () => run(openTag), {once: true});
} else {
    run(pair ? openTag : manageTags);
}
