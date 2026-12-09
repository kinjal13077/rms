document.addEventListener('DOMContentLoaded', function () {
    // Page loader
    const pageLoader = document.getElementById('page-loader');
    if (pageLoader) {
        const hideLoader = function () {
            pageLoader.classList.add('loader-hidden');
            setTimeout(function () { pageLoader.remove(); }, 200);
        };
        const minTime = new Promise(function (resolve) { setTimeout(resolve, 120); });
        const loaded = new Promise(function (resolve) {
            if (document.readyState === 'complete') resolve();
            else window.addEventListener('load', resolve);
        });
        const maxWait = new Promise(function (resolve) { setTimeout(resolve, 2000); });
        Promise.race([Promise.all([minTime, loaded]), maxWait]).then(hideLoader);
    }

    // Mobile nav toggle
    const toggle = document.querySelector('.nav-toggle');
    const links = document.querySelector('.nav-links');
    if (toggle) {
        toggle.addEventListener('click', function () {
            links.classList.toggle('show');
            toggle.classList.toggle('open');
        });
    }

    // Navbar shadow on scroll
    const navbar = document.querySelector('.navbar');
    if (navbar) {
        window.addEventListener('scroll', function () {
            navbar.classList.toggle('scrolled', window.scrollY > 10);
        });
    }

    // Confirm delete actions
    document.querySelectorAll('.confirm-delete').forEach(function (el) {
        el.addEventListener('click', function (e) {
            if (!confirm('Are you sure you want to delete this item?')) {
                e.preventDefault();
            }
        });
    });

    // Confirm logout (custom modal)
    const logoutLinks = document.querySelectorAll('.confirm-logout');
    if (logoutLinks.length) {
        const modal = document.createElement('div');
        modal.className = 'logout-modal';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-labelledby', 'logoutModalTitle');
        modal.innerHTML =
            '<div class="logout-modal-card">' +
            '  <button type="button" class="logout-modal-x" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>' +
            '  <div class="logout-modal-icon"><span></span><i class="fa-solid fa-right-from-bracket"></i></div>' +
            '  <h3 id="logoutModalTitle">Leaving so soon?</h3>' +
            '  <p>You\'re about to log out of Tasty Bites. Your cart will be cleared and you\'ll need to sign in again to order.</p>' +
            '  <div class="logout-modal-actions">' +
            '    <button type="button" class="logout-btn-cancel"><i class="fa-solid fa-arrow-left"></i> Stay here</button>' +
            '    <a href="#" class="logout-btn-confirm"><i class="fa-solid fa-right-from-bracket"></i> Yes, log out</a>' +
            '  </div>' +
            '</div>';
        document.body.appendChild(modal);

        const confirmBtn = modal.querySelector('.logout-btn-confirm');
        const cancelBtn = modal.querySelector('.logout-btn-cancel');
        let lastFocused = null;

        const openModal = function (href) {
            lastFocused = document.activeElement;
            confirmBtn.href = href;
            modal.classList.add('show');
            document.body.classList.add('modal-open');
            setTimeout(function () { cancelBtn.focus(); }, 50);
        };
        const closeModal = function () {
            modal.classList.remove('show');
            document.body.classList.remove('modal-open');
            if (lastFocused) lastFocused.focus();
        };

        logoutLinks.forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                openModal(el.getAttribute('href'));
            });
        });
        cancelBtn.addEventListener('click', closeModal);
        modal.querySelector('.logout-modal-x').addEventListener('click', closeModal);
        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeModal();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal.classList.contains('show')) closeModal();
        });
        confirmBtn.addEventListener('click', function () {
            confirmBtn.classList.add('is-loading');
            confirmBtn.innerHTML = '<i class="fa-solid fa-spinner"></i> Logging out…';
        });
    }

    // Stagger card entrance animation
    document.querySelectorAll('.menu-grid .card').forEach(function (card, i) {
        card.style.animationDelay = (i * 0.06) + 's';
    });

    // Scroll reveal for generic sections
    const revealEls = document.querySelectorAll('.reveal');
    if (revealEls.length && 'IntersectionObserver' in window) {
        const io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('in-view');
                    io.unobserve(entry.target);
                }
            });
        }, { threshold: 0.15 });
        revealEls.forEach(function (el) { io.observe(el); });
    }

    // Live client-side search for menu items
    const searchInput = document.getElementById('menuSearch');
    if (searchInput) {
        const cards = Array.from(document.querySelectorAll('.menu-grid .card'));
        const noResults = document.querySelector('.no-results');
        searchInput.addEventListener('input', function () {
            const term = searchInput.value.trim().toLowerCase();
            let visibleCount = 0;
            cards.forEach(function (card) {
                const name = (card.dataset.name || '').toLowerCase();
                const match = name.includes(term);
                card.style.display = match ? '' : 'none';
                if (match) visibleCount++;
            });
            if (noResults) {
                noResults.classList.toggle('show', visibleCount === 0);
            }
        });
    }

    // Simple toast helper (used after add-to-cart, if a flash flag is present)
    const toastTrigger = document.querySelector('[data-toast]');
    if (toastTrigger) {
        showToast(toastTrigger.getAttribute('data-toast'), toastTrigger.getAttribute('data-toast-type') || 'success');
    }

    function showToast(message, type) {
        const toast = document.createElement('div');
        toast.className = 'toast' + (type === 'warn' ? ' toast-warn' : '');
        const icon = type === 'warn' ? 'fa-triangle-exclamation' : 'fa-circle-check';
        toast.innerHTML = '<i class="fa-solid ' + icon + '"></i><span>' + message + '</span>';
        document.body.appendChild(toast);
        requestAnimationFrame(function () { toast.classList.add('show'); });
        setTimeout(function () {
            toast.classList.remove('show');
            setTimeout(function () { toast.remove(); }, 400);
        }, 2500);
    }
    window.showToast = showToast;
});
