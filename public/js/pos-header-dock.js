(function () {
    'use strict';

    var dock = document.getElementById('pos-header-dock');
    var toolbar = document.getElementById('pos-header-toolbar');
    var reveal = document.getElementById('pos-header-reveal');
    var pin = document.getElementById('pos-header-pin');
    if (!dock || !toolbar || !reveal || !pin) return;

    var pinned = false;
    var pointerInside = false;
    var timer;
    try { pinned = localStorage.getItem('pos_header_pinned') === 'true'; } catch (error) { /* Storage is optional. */ }

    function updatePin() {
        pin.setAttribute('aria-pressed', String(pinned));
        pin.setAttribute('aria-label', pinned ? 'Unpin toolbar' : 'Pin toolbar');
        pin.title = pinned ? 'Unpin toolbar' : 'Pin toolbar';
        pin.querySelector('span').textContent = pinned ? 'Pinned' : 'Pin';
    }
    function menuOpen() {
        return !!toolbar.querySelector('.is-open, .open, [aria-expanded="true"]') ||
            !!document.querySelector('.select2-container--open, .popover.in');
    }
    function scheduleHide() {
        clearTimeout(timer);
        if (pinned) return;
        timer = setTimeout(function () {
            if (pointerInside || toolbar.contains(document.activeElement) || menuOpen()) {
                scheduleHide();
                return;
            }
            toolbar.hidden = true;
            reveal.hidden = false;
            reveal.setAttribute('aria-expanded', 'false');
        }, 4000);
    }
    function showHeader(focusPin) {
        toolbar.hidden = false;
        reveal.hidden = true;
        reveal.setAttribute('aria-expanded', 'true');
        if (focusPin) pin.focus();
        scheduleHide();
    }
    pin.addEventListener('click', function () {
        pinned = !pinned;
        try { localStorage.setItem('pos_header_pinned', String(pinned)); } catch (error) { /* Keep the current session preference. */ }
        updatePin();
        scheduleHide();
    });
    reveal.addEventListener('click', function () { showHeader(true); });
    reveal.addEventListener('pointerenter', function (event) { if (event.pointerType === 'mouse') showHeader(false); });
    dock.addEventListener('pointerenter', function () { pointerInside = true; clearTimeout(timer); });
    dock.addEventListener('pointerleave', function () { pointerInside = false; scheduleHide(); });
    dock.addEventListener('focusout', scheduleHide);
    updatePin();
    scheduleHide();
})();
