/* Tasty Assistant - chat widget (bottom-right).
 * Talks to api/assistant.php, which answers using MySQL queries.
 * All server text is inserted with textContent (never innerHTML) to stay XSS-safe. */
(function () {
    var CFG = window.TB_ASSIST;
    if (!CFG || document.querySelector('.tba-root')) return;

    var BASE = CFG.base || '';
    var API = BASE + 'api/assistant.php';
    var KEY_HISTORY = 'tba_history_v1';
    var KEY_OPEN = 'tba_open_v1';
    var KEY_TEASER = 'tba_teaser_v1';
    var IDENTITY = (CFG.loggedIn ? 'u:' + CFG.userId : 'guest');
    var MAX_HISTORY = 40;

    var busy = false;
    var history = [];

    /* Chef-bot AI avatar (static markup, no user data). */
    var AVATAR_SVG =
        '<svg viewBox="0 0 64 64" aria-hidden="true" focusable="false">' +
        '<path class="tba-spark" d="M54 4l1.6 4.4L60 10l-4.4 1.6L54 16l-1.6-4.4L48 10l4.4-1.6z" fill="#ffd56b"/>' +
        '<g class="tba-hat">' +
        '<circle cx="22" cy="17" r="8" fill="#fff"/><circle cx="32" cy="12.5" r="10" fill="#fff"/><circle cx="42" cy="17" r="8" fill="#fff"/>' +
        '<rect x="18" y="17" width="28" height="9" rx="3" fill="#fff"/>' +
        '<path d="M20 23.5h24" stroke="#f3d9cc" stroke-width="1.6" stroke-linecap="round"/>' +
        '</g>' +
        '<circle cx="13" cy="39" r="3.2" fill="#ffb08a"/><circle cx="51" cy="39" r="3.2" fill="#ffb08a"/>' +
        '<rect x="14" y="25" width="36" height="29" rx="12" fill="#fff4ec"/>' +
        '<rect x="19" y="31" width="26" height="16" rx="8" fill="#1b1b23"/>' +
        '<rect class="tba-eye" x="24.2" y="35" width="5" height="6.4" rx="2.5" fill="#ffd56b"/>' +
        '<rect class="tba-eye" x="34.8" y="35" width="5" height="6.4" rx="2.5" fill="#ffd56b"/>' +
        '<path d="M28.5 43.6q3.5 2.4 7 0" stroke="#ff9a6b" stroke-width="1.8" fill="none" stroke-linecap="round"/>' +
        '<circle cx="21" cy="50.5" r="1.3" fill="#ffc3a6"/><circle cx="43" cy="50.5" r="1.3" fill="#ffc3a6"/>' +
        '</svg>';
    function avatarIcon(extra) {
        var s = document.createElement('span');
        s.className = 'tba-bot' + (extra ? ' ' + extra : '');
        s.innerHTML = AVATAR_SVG;
        return s;
    }

    /* ---------------- tiny DOM helpers ---------------- */
    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text !== undefined && text !== null) n.textContent = String(text);
        return n;
    }
    function icon(name, extra) {
        return el('i', 'fa-solid fa-' + name + (extra ? ' ' + extra : ''));
    }
    function url(path) {
        if (!path) return '#';
        if (/^https?:\/\//i.test(path)) return path;
        return BASE + path.replace(/^\/+/, '');
    }
    function img(src, alt, cls) {
        var i = el('img', cls);
        i.alt = alt || '';
        i.loading = 'lazy';
        i.decoding = 'async';
        i.src = url(src);
        i.onerror = function () { i.onerror = null; i.src = url('assets/img/placeholder.svg'); };
        i.onload = function () { i.classList.add('is-loaded'); };
        return i;
    }
    /* Plain text with **bold** and line breaks, built safely. */
    function richText(text) {
        var frag = document.createDocumentFragment();
        String(text).split('\n').forEach(function (line, li) {
            if (li) frag.appendChild(document.createElement('br'));
            line.split(/(\*\*[^*]+\*\*)/g).forEach(function (part) {
                if (/^\*\*[^*]+\*\*$/.test(part)) frag.appendChild(el('strong', null, part.slice(2, -2)));
                else if (part) frag.appendChild(document.createTextNode(part));
            });
        });
        return frag;
    }
    function statusPill(status) {
        var s = String(status || '').toLowerCase();
        return el('span', 'tba-pill tba-pill-' + s, s.charAt(0).toUpperCase() + s.slice(1));
    }

    /* ---------------- build widget ---------------- */
    var root = el('div', 'tba-root');

    var launcher = el('button', 'tba-launcher');
    launcher.type = 'button';
    launcher.setAttribute('aria-label', 'Open Tasty Assistant chat');
    launcher.setAttribute('aria-expanded', 'false');
    launcher.appendChild(el('span', 'tba-launcher-ring'));
    launcher.appendChild(el('span', 'tba-launcher-ring tba-launcher-ring-2'));
    var launchIcon = el('span', 'tba-launcher-icon');
    launchIcon.appendChild(avatarIcon('tba-ico-open'));
    launchIcon.appendChild(icon('xmark', 'tba-ico-close'));
    launcher.appendChild(launchIcon);
    var badge = el('span', 'tba-launcher-badge', '1');
    launcher.appendChild(badge);

    var teaser = el('div', 'tba-teaser');
    var teaserClose = el('button', 'tba-teaser-x');
    teaserClose.type = 'button';
    teaserClose.setAttribute('aria-label', 'Dismiss');
    teaserClose.appendChild(icon('xmark'));
    teaser.appendChild(teaserClose);
    teaser.appendChild(el('strong', null, CFG.loggedIn ? 'Hi ' + CFG.firstName + '! 👋' : 'Hi there! 👋'));
    teaser.appendChild(el('span', null, 'Need dish details, a table or your order status? Ask me!'));

    var panel = el('section', 'tba-panel');
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-label', 'Tasty Assistant chat');

    var head = el('header', 'tba-head');
    var avatar = el('div', 'tba-avatar');
    avatar.appendChild(avatarIcon());
    avatar.appendChild(el('span', 'tba-online'));
    var headText = el('div', 'tba-head-text');
    headText.appendChild(el('strong', null, 'Tasty Assistant'));
    headText.appendChild(el('span', null, CFG.loggedIn ? 'Online · signed in as ' + CFG.firstName : 'Online · replies instantly'));
    var btnReset = el('button', 'tba-head-btn');
    btnReset.type = 'button';
    btnReset.title = 'Start over';
    btnReset.setAttribute('aria-label', 'Start a new chat');
    btnReset.appendChild(icon('rotate-right'));
    var btnClose = el('button', 'tba-head-btn');
    btnClose.type = 'button';
    btnClose.title = 'Close';
    btnClose.setAttribute('aria-label', 'Close chat');
    btnClose.appendChild(icon('chevron-down'));
    head.appendChild(avatar);
    head.appendChild(headText);
    head.appendChild(btnReset);
    head.appendChild(btnClose);

    var body = el('div', 'tba-body');
    body.setAttribute('aria-live', 'polite');
    var chipsBar = el('div', 'tba-chips');

    var form = el('form', 'tba-input');
    var input = el('input');
    input.type = 'text';
    input.maxLength = 300;
    input.placeholder = 'Ask about dishes, bookings, orders…';
    input.setAttribute('aria-label', 'Type your message');
    input.autocomplete = 'off';
    var send = el('button', 'tba-send');
    send.type = 'submit';
    send.setAttribute('aria-label', 'Send');
    send.appendChild(icon('paper-plane'));
    form.appendChild(input);
    form.appendChild(send);

    var foot = el('div', 'tba-foot', 'Answers come live from our menu, orders & reservations');

    panel.appendChild(head);
    panel.appendChild(body);
    panel.appendChild(chipsBar);
    panel.appendChild(form);
    panel.appendChild(foot);

    root.appendChild(panel);
    root.appendChild(teaser);
    root.appendChild(launcher);
    document.body.appendChild(root);

    /* ---------------- open / close ---------------- */
    function isOpen() { return root.classList.contains('is-open'); }
    function open() {
        root.classList.add('is-open');
        launcher.setAttribute('aria-expanded', 'true');
        hideTeaser();
        badge.classList.remove('show');
        sessionStorage.setItem(KEY_OPEN, '1');
        if (!history.length) request({ action: 'welcome' }, null);
        setTimeout(function () { if (window.innerWidth > 520) input.focus({ preventScroll: true }); }, 300);
        scrollDown(false);
    }
    function close() {
        root.classList.remove('is-open');
        launcher.setAttribute('aria-expanded', 'false');
        sessionStorage.removeItem(KEY_OPEN);
    }
    launcher.addEventListener('click', function () { isOpen() ? close() : open(); });
    btnClose.addEventListener('click', close);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && isOpen()) close();
    });
    btnReset.addEventListener('click', function () {
        history = [];
        saveHistory();
        body.textContent = '';
        chipsBar.textContent = '';
        request({ action: 'welcome' }, null);
    });

    function hideTeaser() {
        teaser.classList.remove('show');
        sessionStorage.setItem(KEY_TEASER, '1');
    }
    teaserClose.addEventListener('click', function (e) { e.stopPropagation(); hideTeaser(); });
    teaser.addEventListener('click', function (e) { if (e.target === teaser || e.target.tagName !== 'BUTTON') open(); });

    /* ---------------- history (persists while browsing pages) ---------------- */
    function saveHistory() {
        try {
            sessionStorage.setItem(KEY_HISTORY, JSON.stringify({ id: IDENTITY, items: history.slice(-MAX_HISTORY) }));
        } catch (e) { /* storage full or disabled */ }
    }
    function loadHistory() {
        try {
            var data = JSON.parse(sessionStorage.getItem(KEY_HISTORY) || 'null');
            if (data && data.id === IDENTITY && Array.isArray(data.items)) return data.items;
        } catch (e) { /* ignore */ }
        return [];
    }

    /* ---------------- rendering ---------------- */
    function scrollDown(smooth) {
        requestAnimationFrame(function () {
            body.scrollTo({ top: body.scrollHeight, behavior: smooth === false ? 'auto' : 'smooth' });
        });
    }

    function addUser(text, animate) {
        var row = el('div', 'tba-row tba-row-user' + (animate ? ' tba-in' : ''));
        row.appendChild(el('div', 'tba-bubble tba-bubble-user', text));
        body.appendChild(row);
    }

    function botRow(animate, delayIndex) {
        var row = el('div', 'tba-row tba-row-bot' + (animate ? ' tba-in' : ''));
        if (animate && delayIndex) row.style.animationDelay = (delayIndex * 0.12) + 's';
        var av = el('div', 'tba-mini-avatar');
        av.appendChild(avatarIcon());
        row.appendChild(av);
        var wrap = el('div', 'tba-msg');
        row.appendChild(wrap);
        body.appendChild(row);
        return wrap;
    }

    function renderMessage(m, animate, i) {
        var wrap = botRow(animate, i);
        var renderer = RENDER[m.type] || RENDER.text;
        wrap.appendChild(renderer(m));
    }

    function renderChips(chips) {
        chipsBar.textContent = '';
        (chips || []).forEach(function (c, i) {
            var b = el(c.href ? 'a' : 'button', 'tba-chip', c.label);
            b.style.animationDelay = (i * 0.05) + 's';
            if (c.href) {
                b.href = url(c.href);
            } else {
                b.type = 'button';
                b.addEventListener('click', function () {
                    if (c.text) ask(c.text);
                    else request({ action: c.action, payload: c.payload || {} }, c.label);
                });
            }
            chipsBar.appendChild(b);
        });
        chipsBar.classList.toggle('has-chips', !!(chips && chips.length));
    }

    var RENDER = {
        text: function (m) {
            var b = el('div', 'tba-bubble');
            b.appendChild(richText(m.text || ''));
            return b;
        },

        info: function (m) {
            var c = el('div', 'tba-card tba-info');
            var h = el('div', 'tba-info-head');
            h.appendChild(icon(m.icon || 'circle-info'));
            h.appendChild(el('strong', null, m.title));
            c.appendChild(h);
            (m.rows || []).forEach(function (r) {
                var row = el('div', 'tba-info-row');
                row.appendChild(icon(r.icon || 'circle'));
                var t = el('div');
                t.appendChild(el('span', null, r.label));
                t.appendChild(el('strong', null, r.value));
                row.appendChild(t);
                c.appendChild(row);
            });
            return c;
        },

        login: function (m) {
            var c = el('div', 'tba-card tba-login');
            var ic = el('div', 'tba-login-icon');
            ic.appendChild(icon('user-lock'));
            c.appendChild(ic);
            c.appendChild(el('p', null, m.text));
            var acts = el('div', 'tba-actions');
            var a1 = el('a', 'tba-btn', 'Login');
            a1.href = url('login.php');
            a1.prepend(icon('right-to-bracket'));
            var a2 = el('a', 'tba-btn tba-btn-ghost', 'Register');
            a2.href = url('register.php');
            a2.prepend(icon('user-plus'));
            acts.appendChild(a1);
            acts.appendChild(a2);
            c.appendChild(acts);
            return c;
        },

        items: function (m) {
            var track = el('div', 'tba-carousel');
            (m.items || []).forEach(function (it, i) {
                var card = el('button', 'tba-mini-card' + (it.available ? '' : ' is-off'));
                card.type = 'button';
                card.style.animationDelay = (i * 0.06) + 's';
                var pic = el('div', 'tba-mini-img');
                pic.appendChild(img(it.image, it.name));
                card.appendChild(pic);
                var info = el('div', 'tba-mini-info');
                info.appendChild(el('span', 'tba-mini-cat', it.category));
                info.appendChild(el('strong', null, it.name));
                info.appendChild(el('span', 'tba-mini-price', it.price));
                card.appendChild(info);
                card.addEventListener('click', function () {
                    request({ action: 'item', payload: { id: it.id } }, it.name);
                });
                track.appendChild(card);
            });
            return track;
        },

        item: function (m) {
            var it = m.item;
            var c = el('div', 'tba-card tba-food');
            var pic = el('div', 'tba-food-img');
            pic.appendChild(img(it.image, it.name));
            var tags = el('div', 'tba-food-tags');
            var vt = el('span', 'tba-tag ' + (it.veg ? 'tba-tag-veg' : 'tba-tag-nonveg'));
            vt.appendChild(el('i', 'tba-dot'));
            vt.appendChild(document.createTextNode(it.veg ? 'Veg' : 'Non-veg'));
            tags.appendChild(vt);
            tags.appendChild(el('span', 'tba-tag', it.category));
            pic.appendChild(tags);
            c.appendChild(pic);

            var b = el('div', 'tba-food-body');
            var top = el('div', 'tba-food-top');
            top.appendChild(el('h4', null, it.name));
            top.appendChild(el('span', 'tba-food-price', it.price));
            b.appendChild(top);
            b.appendChild(el('p', null, it.description));

            var meta = el('div', 'tba-food-meta');
            var av = el('span', it.available ? 'is-ok' : 'is-off');
            av.appendChild(icon(it.available ? 'circle-check' : 'circle-xmark'));
            av.appendChild(document.createTextNode(it.available ? ' Available now' : ' Currently unavailable'));
            meta.appendChild(av);
            if (it.sold > 0) {
                var sold = el('span');
                sold.appendChild(icon('fire'));
                sold.appendChild(document.createTextNode(' Ordered ' + it.sold + ' times'));
                meta.appendChild(sold);
            }
            b.appendChild(meta);

            var acts = el('div', 'tba-actions');
            if (it.available && it.can_order) {
                var add = el('button', 'tba-btn', 'Add to cart');
                add.type = 'button';
                add.prepend(icon('cart-plus'));
                add.addEventListener('click', function () {
                    add.disabled = true;
                    request({ action: 'add_to_cart', payload: { id: it.id } }, 'Add ' + it.name + ' to cart').then(function () {
                        add.disabled = false;
                    });
                });
                acts.appendChild(add);
            } else if (it.available) {
                var lg = el('a', 'tba-btn', 'Login to order');
                lg.href = url('login.php');
                lg.prepend(icon('right-to-bracket'));
                acts.appendChild(lg);
            }
            var view = el('a', 'tba-btn tba-btn-ghost', 'View in menu');
            view.href = url('menu.php?category=' + encodeURIComponent(it.category_id));
            acts.appendChild(view);
            b.appendChild(acts);
            c.appendChild(b);
            return c;
        },

        order: function (m) {
            var o = m.order;
            var c = el('div', 'tba-card tba-order');
            var h = el('div', 'tba-order-head');
            var ht = el('div');
            ht.appendChild(el('strong', null, 'Order #' + o.id));
            ht.appendChild(el('span', null, o.date + (o.name ? ' · ' + o.name : '')));
            h.appendChild(ht);
            h.appendChild(statusPill(o.status));
            c.appendChild(h);

            if (o.status === 'cancelled') {
                var cx = el('div', 'tba-order-cancel');
                cx.appendChild(icon('ban'));
                cx.appendChild(document.createTextNode(' This order was cancelled.'));
                c.appendChild(cx);
            } else {
                var steps = ['pending', 'preparing', 'ready', 'delivered'];
                var labels = ['Placed', 'Preparing', 'Ready', 'Delivered'];
                var icons = ['receipt', 'fire-burner', 'bell-concierge', 'house-circle-check'];
                var idx = Math.max(0, steps.indexOf(o.status));
                var track = el('div', 'tba-track');
                var bar = el('span', 'tba-track-bar');
                var fill = el('span', 'tba-track-fill');
                bar.appendChild(fill);
                track.appendChild(bar);
                steps.forEach(function (s, i) {
                    var st = el('div', 'tba-track-step' + (i < idx ? ' is-done' : '') + (i === idx ? ' is-now' : ''));
                    var dot = el('span', 'tba-track-dot');
                    dot.appendChild(icon(icons[i]));
                    st.appendChild(dot);
                    st.appendChild(el('small', null, labels[i]));
                    track.appendChild(st);
                });
                c.appendChild(track);
                requestAnimationFrame(function () {
                    setTimeout(function () { fill.style.width = (idx / (steps.length - 1) * 100) + '%'; }, 80);
                });
            }

            var list = el('div', 'tba-order-items');
            (o.items || []).forEach(function (it) {
                var r = el('div', 'tba-order-item');
                r.appendChild(img(it.image, it.name));
                var t = el('div');
                t.appendChild(el('strong', null, it.name));
                t.appendChild(el('span', null, 'Qty ' + it.qty));
                r.appendChild(t);
                r.appendChild(el('b', null, it.price));
                list.appendChild(r);
            });
            c.appendChild(list);

            var tot = el('div', 'tba-order-total');
            var pay = el('span');
            pay.appendChild(icon('wallet'));
            pay.appendChild(document.createTextNode(' ' + o.payment_method + ' · '));
            pay.appendChild(statusPill(o.payment_status));
            tot.appendChild(pay);
            tot.appendChild(el('strong', null, o.total));
            c.appendChild(tot);

            if (o.link) {
                var a = el('a', 'tba-btn tba-btn-block', 'View full order');
                a.href = url(o.link);
                a.appendChild(icon('arrow-right'));
                c.appendChild(a);
            }
            return c;
        },

        reservation: function (m) {
            var r = m.res;
            var c = el('div', 'tba-card tba-ticket');
            var left = el('div', 'tba-ticket-date');
            left.appendChild(el('strong', null, r.day));
            left.appendChild(el('span', null, r.month));
            c.appendChild(left);
            var right = el('div', 'tba-ticket-body');
            var top = el('div', 'tba-ticket-top');
            top.appendChild(el('span', 'tba-ticket-id', 'Reservation #' + r.id));
            top.appendChild(statusPill(r.status));
            right.appendChild(top);
            right.appendChild(el('strong', 'tba-ticket-when', r.date));
            var grid = el('div', 'tba-ticket-grid');
            [['clock', r.time], ['user-group', r.guests + (r.guests > 1 ? ' guests' : ' guest')], ['chair', 'Table ' + r.table + ' (' + r.capacity + ' seats)']]
                .forEach(function (x) {
                    var s = el('span');
                    s.appendChild(icon(x[0]));
                    s.appendChild(document.createTextNode(' ' + x[1]));
                    grid.appendChild(s);
                });
            if (r.name) {
                var n = el('span');
                n.appendChild(icon('user'));
                n.appendChild(document.createTextNode(' ' + r.name));
                grid.appendChild(n);
            }
            right.appendChild(grid);
            if (!r.upcoming) right.appendChild(el('small', 'tba-ticket-past', 'This reservation date has passed.'));
            c.appendChild(right);
            return c;
        },

        list: function (m) {
            var c = el('div', 'tba-card tba-list');
            (m.rows || []).forEach(function (r) {
                var b = el('button', 'tba-list-row');
                b.type = 'button';
                var ic = el('span', 'tba-list-icon');
                ic.appendChild(icon(m.kind === 'order' ? 'receipt' : 'calendar-check'));
                b.appendChild(ic);
                var t = el('span', 'tba-list-text');
                t.appendChild(el('strong', null, r.title));
                t.appendChild(el('small', null, r.sub));
                b.appendChild(t);
                b.appendChild(statusPill(r.status));
                b.addEventListener('click', function () {
                    request({ action: m.kind, payload: { id: r.id } }, (m.kind === 'order' ? 'Order #' : 'Reservation #') + r.id);
                });
                c.appendChild(b);
            });
            return c;
        },

        cart: function (m) {
            var c = el('div', 'tba-card tba-order');
            var h = el('div', 'tba-order-head');
            var ht = el('div');
            ht.appendChild(el('strong', null, 'Your cart'));
            ht.appendChild(el('span', null, (m.items || []).length + ' dishes'));
            h.appendChild(ht);
            c.appendChild(h);
            var list = el('div', 'tba-order-items');
            (m.items || []).forEach(function (it) {
                var r = el('div', 'tba-order-item');
                r.appendChild(img(it.image, it.name));
                var t = el('div');
                t.appendChild(el('strong', null, it.name));
                t.appendChild(el('span', null, 'Qty ' + it.qty));
                r.appendChild(t);
                r.appendChild(el('b', null, it.price));
                list.appendChild(r);
            });
            c.appendChild(list);
            [['Subtotal', m.subtotal], ['Delivery', m.delivery]].forEach(function (x) {
                var row = el('div', 'tba-cart-line');
                row.appendChild(el('span', null, x[0]));
                row.appendChild(el('span', null, x[1]));
                c.appendChild(row);
            });
            var tot = el('div', 'tba-order-total');
            tot.appendChild(el('span', null, 'Total'));
            tot.appendChild(el('strong', null, m.total));
            c.appendChild(tot);
            var co = el('button', 'tba-btn tba-btn-block', 'Checkout');
            co.type = 'button';
            co.prepend(icon('bag-shopping'));
            co.addEventListener('click', function () { request({ action: 'checkout' }, 'Checkout'); });
            c.appendChild(co);
            return c;
        },

        form: function (m) {
            return m.form === 'verify' ? verifyForm(m) : bookingForm(m);
        },

        checkout: function (m) { return checkoutCard(m); },

        receipt: function (m) { return receiptCard(m.order); }
    };

    /* ---------------- checkout: review card ---------------- */
    function checkoutCard(m) {
        var c = el('div', 'tba-card tba-checkout' + (m.done ? ' is-done' : ''));
        var h = el('div', 'tba-co-head');
        var hi = el('span', 'tba-co-head-icon');
        hi.appendChild(icon('bag-shopping'));
        h.appendChild(hi);
        var ht = el('div');
        ht.appendChild(el('strong', null, 'Review your order'));
        var count = (m.items || []).reduce(function (n, it) { return n + it.qty; }, 0);
        ht.appendChild(el('span', null, count + (count === 1 ? ' item' : ' items')));
        h.appendChild(ht);
        c.appendChild(h);

        var list = el('div', 'tba-co-items');
        (m.items || []).forEach(function (it) {
            var r = el('div', 'tba-co-item');
            r.appendChild(img(it.image, it.name));
            var t = el('div', 'tba-co-item-text');
            t.appendChild(el('strong', null, it.name));
            t.appendChild(el('span', null, it.unit + ' each'));
            r.appendChild(t);
            var side = el('div', 'tba-co-item-side');
            side.appendChild(el('b', null, it.price));
            var q = el('div', 'tba-qty');
            var minus = el('button', null);
            minus.type = 'button';
            minus.setAttribute('aria-label', it.qty > 1 ? 'Decrease quantity' : 'Remove ' + it.name);
            minus.appendChild(icon(it.qty > 1 ? 'minus' : 'trash-can'));
            var out = el('output', null, it.qty);
            var plus = el('button', null);
            plus.type = 'button';
            plus.setAttribute('aria-label', 'Increase quantity');
            plus.appendChild(icon('plus'));
            plus.disabled = it.qty >= (m.max_qty || 5);
            minus.addEventListener('click', function () { updateCheckout(c, m, it.id, it.qty - 1); });
            plus.addEventListener('click', function () { updateCheckout(c, m, it.id, it.qty + 1); });
            q.appendChild(minus);
            q.appendChild(out);
            q.appendChild(plus);
            side.appendChild(q);
            r.appendChild(side);
            list.appendChild(r);
        });
        c.appendChild(list);

        var addr = el('div', 'tba-co-addr');
        addr.appendChild(icon('location-dot'));
        var at = el('div');
        at.appendChild(el('span', null, 'Deliver to'));
        at.appendChild(el('strong', null, m.address || 'No address saved yet'));
        addr.appendChild(at);
        var edit = el('a', null, m.address ? 'Change' : 'Add');
        edit.href = url('profile.php');
        addr.appendChild(edit);
        c.appendChild(addr);

        c.appendChild(el('div', 'tba-co-label', 'Payment method'));
        var pays = el('div', 'tba-pay-options');
        var chosen = m.payment || 'cash';
        (m.payments || []).forEach(function (p) {
            var b = el('button', 'tba-pay' + (p.value === chosen ? ' is-active' : ''));
            b.type = 'button';
            b.setAttribute('aria-pressed', p.value === chosen ? 'true' : 'false');
            var pi = el('span', 'tba-pay-icon');
            pi.appendChild(icon(p.icon));
            b.appendChild(pi);
            b.appendChild(el('span', 'tba-pay-label', p.label));
            b.appendChild(el('span', 'tba-pay-check'));
            b.addEventListener('click', function () {
                chosen = p.value;
                m.payment = p.value;
                pays.querySelectorAll('.tba-pay').forEach(function (x) {
                    x.classList.toggle('is-active', x === b);
                    x.setAttribute('aria-pressed', x === b ? 'true' : 'false');
                });
                saveHistory();
            });
            pays.appendChild(b);
        });
        c.appendChild(pays);

        var sums = el('div', 'tba-co-sums');
        [['Subtotal', m.subtotal], ['Delivery', m.delivery]].forEach(function (x) {
            var row = el('div', 'tba-cart-line');
            row.appendChild(el('span', null, x[0]));
            row.appendChild(el('span', x[1] === 'FREE' ? 'is-free' : null, x[1]));
            sums.appendChild(row);
        });
        sums.appendChild(el('small', 'tba-co-hint', m.delivery_hint));
        var tot = el('div', 'tba-order-total');
        tot.appendChild(el('span', null, 'Total to pay'));
        tot.appendChild(el('strong', null, m.total));
        sums.appendChild(tot);
        c.appendChild(sums);

        var go = el('button', 'tba-btn tba-btn-block tba-co-place');
        go.type = 'button';
        go.appendChild(icon('lock'));
        go.appendChild(document.createTextNode(' Place order · ' + m.total));
        go.disabled = !!m.done;
        go.addEventListener('click', function () {
            var opt = (m.payments || []).filter(function (p) { return p.value === chosen; })[0];
            openConfirm(c, m, opt);
        });
        c.appendChild(go);
        if (m.done) c.appendChild(el('div', 'tba-co-done', 'Order placed ✓'));
        return c;
    }

    /* Change a quantity without adding chat bubbles: the card refreshes in place. */
    function updateCheckout(card, m, id, qty) {
        if (busy || m.done) return;
        setBusy(true);
        card.classList.add('is-loading');
        api({ action: 'cart_update', payload: { id: id, qty: qty } }).then(function (data) {
            setBusy(false);
            var next = data.messages.filter(function (x) { return x.type === 'checkout'; })[0];
            var keep = m.payment;
            Object.keys(m).forEach(function (k) { delete m[k]; });
            if (next) {
                Object.assign(m, next, { payment: keep });
                card.replaceWith(checkoutCard(m));
            } else {
                // Cart became empty: turn the card into the server's text reply
                var txt = data.messages[data.messages.length - 1] || { type: 'text', text: 'Your cart is empty.' };
                Object.assign(m, txt);
                card.replaceWith(RENDER[txt.type] ? RENDER[txt.type](txt) : RENDER.text(txt));
                renderChips(data.chips);
            }
            saveHistory();
        });
    }

    /* ---------------- checkout: confirmation modal ---------------- */
    function openConfirm(card, m, opt) {
        if (busy || !opt) return;
        var overlay = el('div', 'tba-modal');
        overlay.setAttribute('role', 'alertdialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-label', 'Confirm your order');
        var box = el('div', 'tba-modal-box');

        var x = el('button', 'tba-modal-x');
        x.type = 'button';
        x.setAttribute('aria-label', 'Cancel');
        x.appendChild(icon('xmark'));
        box.appendChild(x);

        var mi = el('div', 'tba-modal-icon tba-pay-' + opt.value);
        mi.appendChild(icon(opt.icon));
        box.appendChild(mi);
        box.appendChild(el('h4', null, 'Confirm your order'));
        box.appendChild(el('div', 'tba-modal-amount', m.total));
        box.appendChild(el('p', 'tba-modal-sub', (m.items || []).reduce(function (n, it) { return n + it.qty; }, 0) + ' items · ' + opt.label));

        var details = el('div', 'tba-modal-details');
        var rows = [['money-check', 'Payment', opt.label], ['circle-info', 'How to pay', opt.note], ['location-dot', 'Deliver to', m.address || 'Address from your profile'], ['clock', 'Estimated arrival', '30–40 min']];
        rows.forEach(function (r) {
            var d = el('div');
            d.appendChild(icon(r[0]));
            var t = el('span');
            t.appendChild(el('small', null, r[1]));
            t.appendChild(el('strong', null, r[2]));
            d.appendChild(t);
            details.appendChild(d);
        });
        box.appendChild(details);

        var acts = el('div', 'tba-actions');
        var cancel = el('button', 'tba-btn tba-btn-ghost', 'Go back');
        cancel.type = 'button';
        var ok = el('button', 'tba-btn tba-modal-ok');
        ok.type = 'button';
        ok.appendChild(icon('check'));
        ok.appendChild(document.createTextNode(' Confirm order'));
        acts.appendChild(cancel);
        acts.appendChild(ok);
        box.appendChild(acts);
        overlay.appendChild(box);
        panel.appendChild(overlay);
        requestAnimationFrame(function () { overlay.classList.add('show'); });
        setTimeout(function () { ok.focus({ preventScroll: true }); }, 200);

        function close() {
            overlay.classList.remove('show');
            setTimeout(function () { overlay.remove(); }, 250);
        }
        x.addEventListener('click', close);
        cancel.addEventListener('click', close);
        overlay.addEventListener('click', function (e) { if (e.target === overlay && !busy) close(); });

        ok.addEventListener('click', function () {
            if (busy) return;
            setBusy(true);
            ok.disabled = cancel.disabled = x.disabled = true;
            ok.textContent = '';
            ok.appendChild(icon('circle-notch', 'fa-spin'));
            ok.appendChild(document.createTextNode(' Placing order…'));
            api({ action: 'place_order', payload: { payment: opt.value, nonce: m.nonce } }).then(function (data) {
                var placed = data.messages.some(function (msg) { return msg.type === 'receipt'; });
                if (placed) {
                    box.classList.add('is-success');
                    box.textContent = '';
                    var tick = el('div', 'tba-success-tick');
                    tick.innerHTML = '<svg viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="24"/><path d="M15 27l7 7 15-16"/></svg>';
                    box.appendChild(tick);
                    box.appendChild(el('h4', null, 'Order placed!'));
                    box.appendChild(el('p', 'tba-modal-sub', 'Sending it to our kitchen…'));
                    m.done = true;
                    var doneCard = checkoutCard(m);
                    card.replaceWith(doneCard);
                    setTimeout(function () {
                        close();
                        addUserMessage('Place order · ' + opt.label);
                        renderReply(data);
                        setBusy(false);
                    }, 1300);
                } else {
                    close();
                    setBusy(false);
                    renderReply(data);
                }
            });
        });
    }

    /* ---------------- order summary after placing ---------------- */
    function receiptCard(o) {
        var c = el('div', 'tba-card tba-receipt');
        var top = el('div', 'tba-receipt-top');
        var burst = el('div', 'tba-receipt-burst');
        burst.appendChild(icon('check'));
        for (var i = 0; i < 8; i++) burst.appendChild(el('i', 'tba-confetti tba-confetti-' + i));
        top.appendChild(burst);
        top.appendChild(el('strong', null, 'Order placed successfully!'));
        top.appendChild(el('span', null, 'Order #' + o.id + ' · ' + o.date));
        c.appendChild(top);

        var eta = el('div', 'tba-receipt-eta');
        eta.appendChild(icon('motorcycle'));
        var et = el('div');
        et.appendChild(el('small', null, 'Estimated delivery'));
        et.appendChild(el('strong', null, o.eta));
        eta.appendChild(et);
        eta.appendChild(statusPill(o.status));
        c.appendChild(eta);

        var body = el('div', 'tba-receipt-body');
        body.appendChild(el('div', 'tba-co-label', 'Order summary · ' + o.count + ' items'));
        var list = el('div', 'tba-order-items');
        (o.items || []).forEach(function (it) {
            var r = el('div', 'tba-order-item');
            r.appendChild(img(it.image, it.name));
            var t = el('div');
            t.appendChild(el('strong', null, it.name));
            t.appendChild(el('span', null, 'Qty ' + it.qty));
            r.appendChild(t);
            r.appendChild(el('b', null, it.price));
            list.appendChild(r);
        });
        body.appendChild(list);
        [['Subtotal', o.subtotal], ['Delivery', o.delivery]].forEach(function (x) {
            var row = el('div', 'tba-cart-line');
            row.appendChild(el('span', null, x[0]));
            row.appendChild(el('span', x[1] === 'FREE' ? 'is-free' : null, x[1]));
            body.appendChild(row);
        });
        var tot = el('div', 'tba-order-total');
        tot.appendChild(el('span', null, 'Total'));
        tot.appendChild(el('strong', null, o.total));
        body.appendChild(tot);

        var info = el('div', 'tba-receipt-info');
        [['wallet', o.payment_label, o.payment_status], ['location-dot', o.address || 'Address from your profile', null]].forEach(function (x) {
            var d = el('div');
            d.appendChild(icon(x[0]));
            d.appendChild(el('span', null, x[1]));
            if (x[2]) d.appendChild(statusPill(x[2]));
            info.appendChild(d);
        });
        body.appendChild(info);

        var acts = el('div', 'tba-actions');
        var track = el('button', 'tba-btn', 'Track order');
        track.type = 'button';
        track.prepend(icon('location-crosshairs'));
        track.addEventListener('click', function () { request({ action: 'order', payload: { id: o.id } }, 'Track order #' + o.id); });
        var full = el('a', 'tba-btn tba-btn-ghost', 'Full details');
        full.href = url(o.link);
        acts.appendChild(track);
        acts.appendChild(full);
        body.appendChild(acts);
        c.appendChild(body);
        return c;
    }

    function bookingForm(m) {
        var f = el('form', 'tba-card tba-form');
        f.appendChild(el('div', 'tba-form-title', 'Reserve a table'));

        var dWrap = el('label', 'tba-field');
        dWrap.appendChild(el('span', null, 'Date'));
        var d = el('input');
        d.type = 'date';
        d.required = true;
        d.min = m.min_date;
        d.max = m.max_date;
        d.value = m.date || m.min_date;
        dWrap.appendChild(d);
        f.appendChild(dWrap);

        var tWrap = el('label', 'tba-field');
        tWrap.appendChild(el('span', null, 'Time'));
        var t = el('select');
        t.required = true;
        var ph = el('option', null, 'Select a time');
        ph.value = '';
        t.appendChild(ph);
        (m.slots || []).forEach(function (s) {
            var o = el('option', null, s.label);
            o.value = s.value;
            if (s.value === m.time) o.selected = true;
            t.appendChild(o);
        });
        tWrap.appendChild(t);
        f.appendChild(tWrap);

        var gWrap = el('div', 'tba-field');
        gWrap.appendChild(el('span', null, 'Guests'));
        var stepper = el('div', 'tba-stepper');
        var minus = el('button', null, '−');
        minus.type = 'button';
        minus.setAttribute('aria-label', 'Fewer guests');
        var g = el('output', null, m.guests || 2);
        var plus = el('button', null, '+');
        plus.type = 'button';
        plus.setAttribute('aria-label', 'More guests');
        var guests = m.guests || 2;
        function setG(v) {
            guests = Math.max(1, Math.min(m.max_guests || 8, v));
            g.textContent = guests;
        }
        minus.addEventListener('click', function () { setG(guests - 1); });
        plus.addEventListener('click', function () { setG(guests + 1); });
        stepper.appendChild(minus);
        stepper.appendChild(g);
        stepper.appendChild(plus);
        gWrap.appendChild(stepper);
        f.appendChild(gWrap);

        var go = el('button', 'tba-btn tba-btn-block', 'Check availability & book');
        go.type = 'submit';
        go.prepend(icon('calendar-check'));
        f.appendChild(go);

        f.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!t.value) { t.focus(); t.classList.add('tba-shake'); setTimeout(function () { t.classList.remove('tba-shake'); }, 400); return; }
            var label = 'Book for ' + guests + ' on ' + d.value + ' at ' + t.options[t.selectedIndex].text;
            request({ action: 'book', payload: { date: d.value, time: t.value, guests: guests } }, label);
        });
        return f;
    }

    function verifyForm(m) {
        var f = el('form', 'tba-card tba-form');
        f.appendChild(el('div', 'tba-form-title', (m.kind === 'order' ? 'Order #' : 'Reservation #') + m.id));
        var w = el('label', 'tba-field');
        w.appendChild(el('span', null, 'Registered phone number'));
        var p = el('input');
        p.type = 'tel';
        p.inputMode = 'numeric';
        p.maxLength = 14;
        p.placeholder = '10-digit mobile number';
        p.required = true;
        w.appendChild(p);
        f.appendChild(w);
        var go = el('button', 'tba-btn tba-btn-block', 'Verify & show details');
        go.type = 'submit';
        go.prepend(icon('shield-halved'));
        f.appendChild(go);
        f.addEventListener('submit', function (e) {
            e.preventDefault();
            var digits = p.value.replace(/\D/g, '');
            if (digits.length < 10) { p.focus(); p.classList.add('tba-shake'); setTimeout(function () { p.classList.remove('tba-shake'); }, 400); return; }
            request({ action: m.kind, payload: { id: m.id, phone: digits } }, 'Phone ••••••' + digits.slice(-4));
        });
        return f;
    }

    /* ---------------- networking ---------------- */
    function showTyping() {
        var row = el('div', 'tba-row tba-row-bot tba-in tba-typing-row');
        var av = el('div', 'tba-mini-avatar');
        av.appendChild(avatarIcon());
        row.appendChild(av);
        var t = el('div', 'tba-bubble tba-typing');
        t.appendChild(el('span'));
        t.appendChild(el('span'));
        t.appendChild(el('span'));
        row.appendChild(t);
        body.appendChild(row);
        scrollDown();
        return row;
    }

    function setBusy(b) {
        busy = b;
        root.classList.toggle('is-busy', b);
        send.disabled = b;
    }

    /* Raw call to the endpoint; always resolves with a {messages, chips} object. */
    function api(payload) {
        payload.token = CFG.token;
        return fetch(API, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(payload)
        })
            .then(function (res) { return res.json().catch(function () { return null; }); })
            .catch(function () { return null; })
            .then(function (data) {
                if (!data || !Array.isArray(data.messages)) {
                    data = { messages: [{ type: 'text', text: "I couldn't reach the server. Please check your connection and try again." }], chips: [] };
                }
                syncCartCount(data);
                return data;
            });
    }

    function syncCartCount(data) {
        if (typeof data.cart_count !== 'number') return;
        var nb = document.getElementById('navCartCount');
        if (nb && nb.textContent !== String(data.cart_count)) {
            nb.textContent = data.cart_count;
            nb.classList.remove('tba-bump');
            void nb.offsetWidth;
            nb.classList.add('tba-bump');
        }
    }

    /* Shows a server reply as new bot messages and stores it in history. */
    function renderReply(data) {
        data.messages.forEach(function (m, i) { renderMessage(m, true, i); });
        renderChips(data.chips);
        history.push({ who: 'bot', messages: data.messages, chips: data.chips || [] });
        saveHistory();
        if (!isOpen()) badge.classList.add('show');
        scrollDown();
    }

    function addUserMessage(label) {
        addUser(label, true);
        history.push({ who: 'user', text: label });
    }

    function request(payload, userLabel) {
        if (busy) return Promise.resolve();
        if (userLabel) addUserMessage(userLabel);
        chipsBar.textContent = '';
        chipsBar.classList.remove('has-chips');
        setBusy(true);
        var typing = showTyping();
        var started = Date.now();
        return api(payload)
            .then(function (data) {
                var wait = Math.max(0, 450 - (Date.now() - started));
                return new Promise(function (r) { setTimeout(function () { r(data); }, wait); });
            })
            .then(function (data) {
                typing.remove();
                renderReply(data);
                setBusy(false);
            });
    }

    function ask(text) {
        text = String(text || '').trim();
        if (!text || busy) return;
        request({ action: 'message', text: text }, text);
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var v = input.value;
        input.value = '';
        ask(v);
    });

    /* ---------------- restore & boot ---------------- */
    history = loadHistory();
    if (history.length) {
        var lastChips = [];
        history.forEach(function (h) {
            if (h.who === 'user') addUser(h.text, false);
            else {
                (h.messages || []).forEach(function (m) { renderMessage(m, false); });
                lastChips = h.chips || [];
            }
        });
        renderChips(lastChips);
    }

    requestAnimationFrame(function () { root.classList.add('is-ready'); });

    if (sessionStorage.getItem(KEY_OPEN)) {
        open();
    } else if (!sessionStorage.getItem(KEY_TEASER)) {
        setTimeout(function () {
            if (!isOpen()) {
                teaser.classList.add('show');
                badge.classList.add('show');
            }
        }, 2500);
    }
})();
