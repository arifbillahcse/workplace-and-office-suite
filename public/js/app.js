// Kept free of inline handlers so the Content-Security-Policy can stay at script-src 'self'.

// Ask before submitting forms marked with data-confirm.
document.addEventListener('submit', function (event) {
    var message = event.target.getAttribute('data-confirm');
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

document.addEventListener('click', function (event) {
    // Copy buttons: <button data-copy="text">.
    var copyButton = event.target.closest('[data-copy]');
    if (copyButton && navigator.clipboard) {
        navigator.clipboard.writeText(copyButton.getAttribute('data-copy')).then(function () {
            copyButton.classList.add('copied');
            setTimeout(function () { copyButton.classList.remove('copied'); }, 1500);
        });
        return;
    }

    // Mobile menu: open with the menu button, close by tapping outside the sidebar.
    if (event.target.closest('[data-toggle="sidebar"]')) {
        document.body.classList.toggle('nav-open');
    } else if (document.body.classList.contains('nav-open') && !event.target.closest('#sidebar')) {
        document.body.classList.remove('nav-open');
    }
});
