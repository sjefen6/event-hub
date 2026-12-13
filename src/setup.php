<main class="tags setup" data-app="<?= $path ?>" data-emoji="<?= escape($appearance['emoji']) ?>">
    <header>
        <a href="/" class="brand"><img src="/icon.svg" width="26" height="26" alt="">Event Hub</a>
        <select id="device" aria-label="<?= t('Choose operating system') ?>">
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
    <p id="summary" aria-live="polite"><?= t('One tap on the icon records “{name}”.', ['name' => $name]) ?></p>
    <?php if ($words = toggleWords($appearance['toggle'])): ?>
    <div class="states" role="group" aria-label="<?= t('What a tap does') ?>">
        <button data-state="" aria-pressed="true"><?= t('Toggle') ?></button>
        <?php foreach ([true, false] as $state): ?>
        <button data-state="<?= var_export($state, true) ?>" aria-pressed="false"><?= $words[$state]['do'] ?></button>
        <?php endforeach ?>
    </div>
    <?php endif ?>
    <div class="methods" role="group" aria-label="<?= t('Recording method') ?>">
        <button id="home" aria-pressed="true" aria-controls="instructions">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/></svg>
            <?= t('Home Screen') ?>
        </button>
        <button id="nfc-button" aria-pressed="false" aria-controls="pairing">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9q2 3 0 6M8 7q3 5 0 10M12 5q5 7 0 14M16 3q7 9 0 18"/></svg>
            <?= t('NFC tag') ?>
        </button>
    </div>
    <section id="instructions" aria-label="<?= t('Add to the Home Screen') ?>">
        <ol id="ios">
            <li><span><?= t('Tap <strong>{icon} Share</strong> in Safari.', ['icon' => '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 15V2m-5 5 5-5 5 5M7 10H4v12h16V10h-3"/></svg>']) ?></span></li>
            <li><span><?= t('Choose <strong>Add to Home Screen</strong>.') ?></span></li>
            <li><span><?= t('Turn off <strong>Open as Web App</strong> if you get the option, then tap <strong>Add</strong>.') ?></span></li>
        </ol>
        <ol id="android" hidden>
            <li><span><?= t('Tap <strong>⋮ More</strong> in Chrome.') ?></span></li>
            <li><span><?= t('Choose <strong>Add to Home screen</strong>, then <strong>Create shortcut</strong>.') ?></span></li>
            <li><span><?= t('Tap <strong>Add</strong>.') ?></span></li>
        </ol>
    </section>
    <section id="pairing" aria-label="<?= t('Link to an NFC tag') ?>" hidden>
        <form id="link-tag" hidden>
            <h2><?= t('Saved tag') ?></h2>
            <select id="tag" aria-label="<?= t('Choose a saved tag') ?>" required></select>
            <p id="current-tag" role="status"></p>
            <button class="primary" id="link-button" hidden><?= t('Link to the tag') ?></button>
        </form>
        <div id="linked" hidden>
            <p id="linked-title" role="status"></p>
            <button id="another"><?= t('Link another') ?></button>
        </div>
        <div id="scan">
            <h2><?= t('New tag') ?></h2>
            <button id="copy-link">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="13" height="13" rx="3"/><path d="M15 5a2 2 0 0 0-2-2H6a3 3 0 0 0-3 3v7a2 2 0 0 0 2 2"/></svg>
                <?= t('Copy event link') ?>
            </button>
            <p><?= t('Copy the link, scan the <a {guide}>Event Hub tag</a> you want to use, and paste the link to save it.',
                ['guide' => 'href="' . nfcGuideUrl() . '" target="_blank" rel="noopener noreferrer"']) ?></p>
        </div>
        <p id="notice" role="status"></p>
        <?php copyFallback() ?>
    </section>
</main>
