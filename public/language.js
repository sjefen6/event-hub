// Norwegian Bokmål for the texts passed to t(). The server picks the page language.
const norwegian = {
    'The tag points back to itself. Remove the link on the home page.': 'Merket peker tilbake til seg selv. Fjern koblingen på forsiden.',
    'Edit tag': 'Rediger merke',
    'Save changes': 'Lagre endringer',
    '1 second': '1 sekund',
    '{count} seconds': '{count} sekunder',
    'Tag link copied.': 'Merkelenken er kopiert.',
    'Invalid link': 'Ugyldig lenke',
    'The tag was changed in another tab. Reload the page.': 'Merket er endret i en annen fane. Last siden på nytt.',
    'A tag cannot point back to itself.': 'Merket kan ikke peke tilbake til seg selv.',
    'Edit {tag}': 'Rediger {tag}',
    'Add a link to {tag}': 'Legg til lenke for {tag}',
    'Add link': 'Legg til lenke',
    'Copy the tag link for {tag}': 'Kopier merkelenken til {tag}',
    'Show the QR code for {tag}': 'Vis QR-koden til {tag}',
    'QR code': 'QR-kode',
    'Invalid': 'Ugyldig',
    'Delete the tag {tag}': 'Slett merket {tag}',
    'Delete the tag “{tag}” from this browser?': 'Slette merket «{tag}» i denne nettleseren?',
    'Tag deleted.': 'Merket er slettet.',
    'Copy tags, including secret links?': 'Kopiere koblinger, inkludert hemmelige lenker?',
    'Tags with an invalid ID are left out.': 'Merker med ugyldig ID utelates.',
    'Tags copied.': 'Koblingene er kopiert.',
    'Invalid copy. Paste the whole text from “Copy tags”.': 'Ugyldig kopi. Lim inn hele teksten fra «Kopier koblinger».',
    '“{tag}” already has a different link. No tags were imported.': '«{tag}» er koblet til en annen lenke. Ingen koblinger ble importert.',
    'Tags imported.': 'Koblingene er importert.',
    'Could not use local storage. Check that the browser allows this site to store data.': 'Kunne ikke bruke lokal lagring. Sjekk at nettleseren tillater lagring på dette nettstedet.',
    'Record “{name}” with an Event Hub tag.': 'Registrer «{name}» med et Event Hub-merke.',
    'One tap on the icon records “{name}”.': 'Ett trykk på ikonet registrerer «{name}».',
    'Replace the tag’s link': 'Erstatt koblingen til merket',
    'Link to the tag': 'Koble til merket',
    'Already linked to “{name}”.': 'Allerede koblet til «{name}».',
    'Choose a tag': 'Velg merke',
    'The tag list has changed. Choose a tag again.': 'Merkelisten er endret. Velg merke på nytt.',
    'Replace the link for “{tag}” with “{name}”?': 'Erstatte koblingen til «{tag}» med «{name}»?',
    '“{tag}” is linked to “{name}”.': '«{tag}» er koblet til «{name}».',
    'Event link copied.': 'Registreringslenken er kopiert.',
};

const catalog = document.documentElement.lang === 'nb' ? norwegian : {};

// The English text is the key.
export function t(text, values = {}) {
    return (catalog[text] ?? text).replace(/\{(\w+)\}/g, (_, key) => values[key]);
}
