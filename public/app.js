const time = document.querySelector('time');
if (time) {
    const instant = new Date(time.dateTime);
    // Keep the reader's regional format when it matches the page language.
    const language = document.documentElement.lang;
    const locale = navigator.languages.find(tag => tag.startsWith(language)) ?? language;
    time.textContent = instant.toLocaleTimeString(locale, {timeStyle: 'medium'});
    document.getElementById('date').textContent = instant.toLocaleDateString(locale, {dateStyle: 'long'});
}
