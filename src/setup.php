<main class="tags setup" data-app="<?= $path ?>" data-emoji="<?= escape($appearance['emoji']) ?>">
    <header>
        <a href="/" class="brand"><img src="/icon.svg" width="26" height="26" alt="">Event Hub</a>
        <select id="device" aria-label="Velg operativsystem">
            <option value="ios">iPhone</option>
            <option value="android">Android</option>
        </select>
    </header>
    <div class="icon">
        <svg class="wave" viewBox="0 0 32 44" aria-hidden="true"><path d="M8 15q5 7 0 14M14 10q10 12 0 24M20 5q15 17 0 34"/></svg>
        <img src="<?= $path ?>/icon.png" width="90" height="90" alt="">
        <svg class="wave" viewBox="0 0 32 44" aria-hidden="true"><path d="M8 15q5 7 0 14M14 10q10 12 0 24M20 5q15 17 0 34"/></svg>
    </div>
    <h1><?= $name ?></h1>
    <p id="summary" aria-live="polite">Ett trykk på ikonet registrerer «<?= $name ?>».</p>
    <div class="methods" role="group" aria-label="Registreringsmåte">
        <button id="home" aria-pressed="true" aria-controls="instructions">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/></svg>
            Hjem-skjerm
        </button>
        <button id="nfc-button" aria-pressed="false" aria-controls="pairing">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9q2 3 0 6M8 7q3 5 0 10M12 5q5 7 0 14M16 3q7 9 0 18"/></svg>
            NFC-brikke
        </button>
    </div>
    <section id="instructions" aria-label="Legg til på hjemskjermen">
        <ol id="ios">
            <li><span>Trykk på <strong><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 15V2m-5 5 5-5 5 5M7 10H4v12h16V10h-3"/></svg> Del</strong> i Safari.</span></li>
            <li><span>Velg <strong>Legg til på Hjem-skjerm</strong>.</span></li>
            <li><span>Slå av <strong>Åpne som nettapp</strong> hvis du får valget, og trykk på <strong>Legg til</strong>.</span></li>
        </ol>
        <ol id="android" hidden>
            <li><span>Trykk på <strong>⋮ Mer</strong> i Chrome.</span></li>
            <li><span>Velg <strong>Installer og opprett snarvei</strong> og deretter <strong>Opprett snarvei</strong>.</span></li>
            <li><span>Trykk på <strong>Legg til</strong>.</span></li>
        </ol>
    </section>
    <section id="pairing" aria-label="Koble til NFC-brikke" hidden>
        <form id="link-tag" hidden>
            <h2>Lagret brikke</h2>
            <select id="tag" aria-label="Velg lagret brikke" required></select>
            <p id="current-tag" role="status"></p>
            <button class="primary" id="link-button" hidden>Koble til brikken</button>
        </form>
        <div id="linked" hidden>
            <p id="linked-title" role="status"></p>
            <button id="another">Koble til en annen</button>
        </div>
        <div id="scan">
            <h2>Ny brikke</h2>
            <button id="copy-link">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="13" height="13" rx="3"/><path d="M15 5a2 2 0 0 0-2-2H6a3 3 0 0 0-3 3v7a2 2 0 0 0 2 2"/></svg>
                Kopier registreringslenke
            </button>
            <p>Kopier lenken, skann <a href="<?= NFC_GUIDE_URL ?>" target="_blank" rel="noopener noreferrer">Event Hub-brikken</a> du ønsker å bruke, og lim inn adressen for å registrere den.</p>
        </div>
        <p id="notice" role="status"></p>
        <?php copyFallback() ?>
    </section>
</main>
