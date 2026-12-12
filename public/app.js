const time = document.querySelector('time');
if (time) {
    const instant = new Date(time.dateTime);
    time.textContent = instant.toLocaleTimeString('nb-NO', {timeStyle: 'medium'});
    document.getElementById('date').textContent = instant.toLocaleDateString('nb-NO', {dateStyle: 'long'});
}
