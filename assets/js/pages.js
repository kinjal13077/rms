// Quick "Add to cart" without a page reload (Menu + Home pages).
// Falls back to the normal form post if JavaScript or fetch fails.
document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form.classList || !form.classList.contains('quick-add-form')) return;
    e.preventDefault();
    var btn = form.querySelector('button');
    if (btn.classList.contains('busy')) return;
    btn.classList.add('busy');

    var data = new URLSearchParams(new FormData(form));
    data.set('add_to_cart', '1');
    data.set('ajax', '1');

    fetch('menu.php', { method: 'POST', body: data, credentials: 'same-origin' })
        .then(function (res) {
            var type = res.headers.get('content-type') || '';
            if (type.indexOf('application/json') === -1) { window.location.href = 'login.php'; throw new Error('login'); }
            return res.json();
        })
        .then(function (d) {
            if (!d.success) throw new Error('fail');
            var badge = document.getElementById('navCartCount');
            if (badge) { badge.textContent = d.total_qty; badge.classList.remove('bump'); void badge.offsetWidth; badge.classList.add('bump'); }
            var cf = document.getElementById('cartFloat');
            if (cf) {
                cf.classList.add('show');
                document.getElementById('cfCount').textContent = d.total_qty;
                document.getElementById('cfTotal').textContent = Math.round(d.total).toLocaleString('en-IN');
            }
            btn.classList.add('added');
            setTimeout(function () { btn.classList.remove('added'); }, 1200);
            if (window.showToast) {
                if (d.limit_hit) window.showToast('Maximum quantity (' + d.max + ') reached for ' + d.name + '.', 'warn');
                else window.showToast(d.name + ' added to cart!');
            }
        })
        .catch(function (err) { if (err.message !== 'login') form.submit(); })
        .finally(function () { btn.classList.remove('busy'); });
});
