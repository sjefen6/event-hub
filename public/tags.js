import {
    byId, notice, error, uuidV4, tagLink, destination, createsLoop, eventPath, eventLabel,
    parseTags, readTags, serialize, save, resetFeedback, run, copy,
} from './tag-tools.js';

const pair = byId('pair');

function openTag() {
    const id = pair.dataset.tag;
    const stored = readTags();
    const saved = stored.get(id);
    if (saved?.url && !pair.hasAttribute('data-edit')) {
        if (createsLoop(stored, id)) {
            error.textContent = 'Brikken peker tilbake til seg selv. Fjern koblingen på forsiden.';
            return;
        }
        location.replace(saved.url);
        return;
    }
    const name = byId('name');
    const target = byId('target');
    const suggestion = new URLSearchParams(location.search).get('name') ?? '';
    name.value = saved?.name ?? suggestion.trim().slice(0, name.maxLength);
    target.value = saved?.url ?? '';
    if (saved) {
        byId('title').textContent = 'Rediger brikke';
        byId('connect').querySelector('button').textContent = 'Lagre endringer';
    }
    pair.hidden = byId('address').hidden = false;
    byId('address').onclick = () => copy(tagLink(id, name.value.trim()), 'Brikkelenken er kopiert.');
    byId('connect').onsubmit = event => {
        event.preventDefault();
        run(() => {
            let url = null;
            try {
                if (target.value.trim()) url = destination(target.value);
            } catch {
                error.textContent = 'Ugyldig lenke';
                return;
            }
            const tags = readTags();
            const current = tags.get(id);
            if (current?.url !== saved?.url || current?.name !== saved?.name) {
                error.textContent = 'Brikken er endret i en annen fane. Last siden på nytt.';
                return;
            }
            tags.set(id, {name: name.value.trim(), url: url?.href ?? ''});
            if (createsLoop(tags, id)) {
                error.textContent = 'Brikken kan ikke peke tilbake til seg selv.';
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
            edit.setAttribute('aria-label', (url ? 'Rediger ' : 'Legg til lenke for ') + label);
            detail.textContent = url ? new URL(url).host : 'Legg til lenke';
            const event = eventPath(url);
            if (event) {
                eventLabel(event).then(linked => {
                    if (linked) detail.textContent = linked;
                });
            }
            detail.classList.toggle('unlinked', !url);
            address.setAttribute('aria-label', 'Kopier brikkelenken til ' + label);
            address.onclick = () => copy(tagLink(id, name), 'Brikkelenken er kopiert.');
        } else {
            detail.textContent = 'Ugyldig';
            address.hidden = true;
        }
        const remove = row.querySelector('.delete');
        remove.setAttribute('aria-label', 'Slett brikken ' + label);
        remove.onclick = () => run(() => {
            if (!confirm('Slette brikken «' + label + '» i denne nettleseren?')) return;
            const current = readTags();
            current.delete(id);
            save(current);
            renderTags();
            notice.textContent = 'Brikken er slettet.';
        });
        list.append(row);
    }
}

function manageTags() {
    byId('export').onclick = () => run(() => {
        const tags = readTags();
        const valid = new Map([...tags].filter(([id]) => uuidV4.test(id)));
        const warning = valid.size < tags.size ? ' Brikker med ugyldig ID utelates.' : '';
        if (confirm('Kopiere koblinger, inkludert hemmelige lenker?' + warning)) {
            copy(serialize(valid), 'Koblingene er kopiert.');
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
                error.textContent = 'Ugyldig kopi. Lim inn hele teksten fra «Kopier koblinger».';
                return;
            }
            for (const [id, entry] of imported) {
                if (!uuidV4.test(id)) {
                    error.textContent = 'Ugyldig';
                    return;
                }
                const current = tags.get(id);
                if (current?.url && entry.url && current.url !== entry.url) {
                    error.textContent = '«' + id + '» er koblet til en annen lenke. Ingen koblinger ble importert.';
                    return;
                }
                tags.set(id, {name: current?.name || entry.name, url: current?.url || entry.url});
            }
            save(tags);
            byId('import').click();
            renderTags();
            notice.textContent = 'Koblingene er importert.';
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
