const time = document.querySelector('time');
if (time) {
    const instant = new Date(time.dateTime);
    time.textContent = instant.toLocaleTimeString('nb-NO', {timeStyle: 'medium'});
    document.getElementById('date').textContent = instant.toLocaleDateString('nb-NO', {dateStyle: 'long'});
} else if (location.pathname.endsWith('/add')) {
    // Safari bookmarks may save the current document URL instead of start_url.
    // Change only the bookmark target, without requesting the trigger during setup.
    history.replaceState(null, '', location.pathname.slice(0, -4));
}
