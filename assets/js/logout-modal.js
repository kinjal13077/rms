/* Logout confirmation modal.
 * Intercepts every click on a link to logout.php in the capture phase, so it
 * runs before (and blocks) any older confirm() handler on the link itself. */
(function () {
    var modal, confirmBtn, cancelBtn, lastFocused;

    function isLogoutLink(a) {
        var href = a.getAttribute('href') || '';
        return /(^|\/)logout\.php(\?|#|$)/.test(href);
    }

    function build() {
        modal = document.createElement('div');
        modal.className = 'lo-modal';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-labelledby', 'loModalTitle');
        modal.innerHTML =
            '<div class="lo-card">' +
            '  <button type="button" class="lo-x" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>' +
            '  <div class="lo-icon"><span class="lo-ring"></span><span class="lo-ring lo-ring-2"></span><i class="fa-solid fa-right-from-bracket"></i></div>' +
            '  <h3 id="loModalTitle">Leaving so soon?</h3>' +
            '  <p>You\'re about to log out of <strong>Tasty Bites</strong>. Your cart will be cleared and you\'ll need to sign in again to order.</p>' +
            '  <div class="lo-actions">' +
            '    <button type="button" class="lo-cancel"><i class="fa-solid fa-arrow-left"></i> Stay here</button>' +
            '    <a href="#" class="lo-confirm"><i class="fa-solid fa-right-from-bracket"></i> Yes, log out</a>' +
            '  </div>' +
            '</div>';
        document.body.appendChild(modal);

        confirmBtn = modal.querySelector('.lo-confirm');
        cancelBtn = modal.querySelector('.lo-cancel');

        cancelBtn.addEventListener('click', close);
        modal.querySelector('.lo-x').addEventListener('click', close);
        modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal.classList.contains('show')) close();
        });
        confirmBtn.addEventListener('click', function () {
            confirmBtn.classList.add('is-loading');
            confirmBtn.innerHTML = '<i class="fa-solid fa-circle-notch"></i> Logging out…';
        });
    }

    function open(href) {
        if (!modal) build();
        lastFocused = document.activeElement;
        confirmBtn.href = href;
        // force reflow so the entrance transition plays every time
        void modal.offsetWidth;
        modal.classList.add('show');
        document.documentElement.classList.add('lo-open');
        setTimeout(function () { cancelBtn.focus({ preventScroll: true }); }, 60);
    }

    function close() {
        modal.classList.remove('show');
        document.documentElement.classList.remove('lo-open');
        if (lastFocused && lastFocused.focus) lastFocused.focus({ preventScroll: true });
    }

    window.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey) return;
        var a = e.target.closest ? e.target.closest('a[href]') : null;
        if (!a || (modal && modal.contains(a)) || !isLogoutLink(a)) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        open(a.href);
    }, true);
})();
