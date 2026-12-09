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

    // Confirm logout
    document.querySelectorAll('.confirm-logout').forEach(function (el) {
        el.addEventListener('click', function (e) {
            if (!confirm('Are you sure you want to logout?')) {
                e.preventDefault();
            }
        });
    });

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
