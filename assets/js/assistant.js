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
            return c;
        },

        form: function (m) {
            return m.form === 'verify' ? verifyForm(m) : bookingForm(m);
        }
    };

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

    function request(payload, userLabel) {
        if (busy) return Promise.resolve();
        if (userLabel) {
            addUser(userLabel, true);
            history.push({ who: 'user', text: userLabel });
        }
        chipsBar.textContent = '';
        chipsBar.classList.remove('has-chips');
        setBusy(true);
        var typing = showTyping();
        var started = Date.now();
        payload.token = CFG.token;

        return fetch(API, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(payload)
        })
            .then(function (res) {
                return res.json().catch(function () { return null; });
            })
            .catch(function () { return null; })
            .then(function (data) {
                if (!data || !Array.isArray(data.messages)) {
                    data = { messages: [{ type: 'text', text: "I couldn't reach the server. Please check your connection and try again." }], chips: [] };
                }
                var wait = Math.max(0, 450 - (Date.now() - started));
                return new Promise(function (r) { setTimeout(function () { r(data); }, wait); });
            })
            .then(function (data) {
                typing.remove();
                data.messages.forEach(function (m, i) { renderMessage(m, true, i); });
                renderChips(data.chips);
                history.push({ who: 'bot', messages: data.messages, chips: data.chips || [] });
                saveHistory();
                if (typeof data.cart_count === 'number') {
                    var nb = document.getElementById('navCartCount');
                    if (nb && nb.textContent !== String(data.cart_count)) {
                        nb.textContent = data.cart_count;
                        nb.classList.remove('tba-bump');
                        void nb.offsetWidth;
                        nb.classList.add('tba-bump');
                    }
                }
                if (!isOpen()) badge.classList.add('show');
                setBusy(false);
                scrollDown();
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
