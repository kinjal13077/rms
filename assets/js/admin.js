/* Admin panel helpers: modals, image picker with live preview,
 * themed delete confirmation and auto-hiding flash messages. */
(function () {
    var PLACEHOLDER = '../assets/img/placeholder.svg';
    var MAX_BYTES = 5 * 1024 * 1024;
    // Any image a browser can display; SVG is refused (it can carry scripts).
    function isAllowedImage(file) {
        var name = (file.name || '').toLowerCase();
        if (file.type === 'image/svg+xml' || /\.svgz?$/.test(name)) return false;
        if (file.type) return file.type.indexOf('image/') === 0;
        return /\.(jpe?g|jfif|pjpeg|png|gif|webp|bmp|avif|ico|heic|heif)$/.test(name);
    }

    /* ---------- Modals ---------- */
    function openModal(modal) {
        if (!modal) return;
        void modal.offsetWidth;
        modal.classList.add('show');
        document.documentElement.classList.add('admin-modal-open');
        var first = modal.querySelector('input:not([type=hidden]):not([type=file]), select, textarea');
        if (first) setTimeout(function () { first.focus({ preventScroll: true }); }, 80);
    }

    function closeModal(modal) {
        if (!modal) return;
        modal.classList.remove('show');
        document.documentElement.classList.remove('admin-modal-open');
        // Drop ?edit=ID so a refresh does not reopen the modal.
        var url = modal.getAttribute('data-close-url');
        if (url && /[?&]edit=/.test(location.search) && history.replaceState) {
            history.replaceState(null, '', url);
        }
    }

    function initModal(modal) {
        // .main-content is animated with a transform, which would make this
        // "fixed" overlay centre on the whole page instead of the screen.
        if (modal.parentNode !== document.body) document.body.appendChild(modal);
        modal.addEventListener('click', function (e) {
            if (e.target === modal) { closeModal(modal); return; }
            var closer = e.target.closest('[data-modal-close]');
            if (closer && modal.contains(closer)) {
                e.preventDefault();
                closeModal(modal);
            }
        });
        if (modal.classList.contains('show')) {
            document.documentElement.classList.add('admin-modal-open');
        }
        var form = modal.querySelector('form');
        if (form) {
            form.addEventListener('submit', function (e) {
                if (!form.checkValidity()) {
                    e.preventDefault();
                    form.reportValidity();
                    return;
                }
                var btn = form.querySelector('[data-submit]');
                if (form.dataset.submitting === '1') { e.preventDefault(); return; }
                form.dataset.submitting = '1';
                if (btn) {
                    btn.classList.add('is-loading');
                    btn.setAttribute('aria-disabled', 'true');
                }
            });
        }
    }

    /* ---------- Image picker ---------- */
    function pickerParts(picker) {
        return {
            img: picker.querySelector('.img-picker-preview'),
            input: picker.querySelector('input[type=file]'),
            badge: picker.querySelector('[data-badge]'),
            label: picker.querySelector('[data-label]'),
            note: picker.querySelector('[data-note]'),
            reset: picker.querySelector('[data-reset]')
        };
    }

    function showOriginal(picker) {
        var p = pickerParts(picker);
        var isEdit = picker.dataset.mode === 'edit';
        if (picker._blobUrl) { URL.revokeObjectURL(picker._blobUrl); picker._blobUrl = null; }
        p.img.src = p.img.getAttribute('data-original') || PLACEHOLDER;
        p.input.value = '';
        p.badge.textContent = isEdit ? 'Current photo' : 'No photo yet';
        p.badge.classList.remove('is-new');
        p.label.textContent = isEdit ? 'Change photo' : 'Upload photo';
        p.note.textContent = isEdit
            ? 'Leave empty to keep the current photo.'
            : 'Optional: without a photo, one is looked up by the item name.';
        p.note.classList.remove('is-error');
        p.reset.hidden = true;
        picker.classList.remove('has-new');
    }

    function setImagePicker(picker, url, isEdit) {
        var p = pickerParts(picker);
        picker.dataset.mode = isEdit ? 'edit' : 'add';
        p.img.setAttribute('data-original', url || PLACEHOLDER);
        showOriginal(picker);
    }

    function initImagePicker(picker) {
        var p = pickerParts(picker);
        var form = picker.closest('form');
        picker.dataset.mode = form && form.item_id && Number(form.item_id.value) > 0 ? 'edit' : 'add';

        p.img.addEventListener('error', function () {
            if (p.img.src.indexOf('placeholder.svg') === -1) p.img.src = PLACEHOLDER;
        });

        p.input.addEventListener('change', function () {
            var file = p.input.files && p.input.files[0];
            if (!file) { showOriginal(picker); return; }
            if (!isAllowedImage(file) || file.size > MAX_BYTES) {
                showOriginal(picker);
                p.note.textContent = file.size > MAX_BYTES
                    ? 'That image is larger than 5 MB. Please choose a smaller one.'
                    : 'Please choose an image file (JPG, PNG, WEBP, GIF, BMP or AVIF).';
                p.note.classList.add('is-error');
                return;
            }
            if (picker._blobUrl) URL.revokeObjectURL(picker._blobUrl);
            picker._blobUrl = URL.createObjectURL(file);
            p.img.src = picker._blobUrl;
            p.badge.textContent = 'New photo, not saved yet';
            p.badge.classList.add('is-new');
            p.label.textContent = file.name.length > 28 ? file.name.slice(0, 25) + '…' : file.name;
            p.note.textContent = 'This photo replaces the current one when you save.';
            p.note.classList.remove('is-error');
            p.reset.hidden = false;
            picker.classList.add('has-new');
        });

        p.reset.addEventListener('click', function () { showOriginal(picker); });

        ['dragenter', 'dragover'].forEach(function (t) {
            picker.addEventListener(t, function () { picker.classList.add('is-drag'); });
        });
        ['dragleave', 'drop'].forEach(function (t) {
            picker.addEventListener(t, function () { picker.classList.remove('is-drag'); });
        });
    }

    /* ---------- Delete confirmation ---------- */
    var confirmModal, confirmYes, confirmText, pendingAction;

    function buildConfirm() {
        confirmModal = document.createElement('div');
        confirmModal.className = 'lo-modal admin-confirm';
        confirmModal.setAttribute('role', 'alertdialog');
        confirmModal.setAttribute('aria-modal', 'true');
        confirmModal.setAttribute('aria-labelledby', 'adminConfirmTitle');
        confirmModal.innerHTML =
            '<div class="lo-card">' +
            '  <button type="button" class="lo-x" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>' +
            '  <div class="lo-icon admin-confirm-icon"><span class="lo-ring"></span><i class="fa-solid fa-trash-can"></i></div>' +
            '  <h3 id="adminConfirmTitle">Delete this record?</h3>' +
            '  <p class="admin-confirm-text"></p>' +
            '  <div class="lo-actions">' +
            '    <button type="button" class="lo-cancel"><i class="fa-solid fa-arrow-left"></i> Keep it</button>' +
            '    <button type="button" class="lo-confirm admin-confirm-yes"><i class="fa-solid fa-trash"></i> Yes, delete</button>' +
            '  </div>' +
            '</div>';
        document.body.appendChild(confirmModal);
        confirmYes = confirmModal.querySelector('.admin-confirm-yes');
        confirmText = confirmModal.querySelector('.admin-confirm-text');
        confirmModal.querySelector('.lo-cancel').addEventListener('click', closeConfirm);
        confirmModal.querySelector('.lo-x').addEventListener('click', closeConfirm);
        confirmModal.addEventListener('click', function (e) { if (e.target === confirmModal) closeConfirm(); });
        confirmYes.addEventListener('click', function () {
            if (!pendingAction) return;
            confirmYes.classList.add('is-loading');
            confirmYes.innerHTML = '<i class="fa-solid fa-circle-notch"></i> Deleting…';
            var action = pendingAction;
            pendingAction = null;
            action();
        });
    }

    function openConfirm(message, action) {
        if (!confirmModal) buildConfirm();
        confirmText.textContent = message || 'This cannot be undone.';
        confirmYes.classList.remove('is-loading');
        confirmYes.innerHTML = '<i class="fa-solid fa-trash"></i> Yes, delete';
        pendingAction = action;
        void confirmModal.offsetWidth;
        confirmModal.classList.add('show');
        document.documentElement.classList.add('lo-open');
        setTimeout(function () { confirmModal.querySelector('.lo-cancel').focus({ preventScroll: true }); }, 60);
    }

    function closeConfirm() {
        if (!confirmModal) return;
        confirmModal.classList.remove('show');
        document.documentElement.classList.remove('lo-open');
        pendingAction = null;
    }

    // Capture phase: runs before the older confirm() handler in main.js.
    window.addEventListener('click', function (e) {
        if (e.button !== 0) return;
        var el = e.target.closest ? e.target.closest('.confirm-delete') : null;
        if (!el || (confirmModal && confirmModal.contains(el))) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        var message = el.getAttribute('data-confirm') || 'This cannot be undone.';
        openConfirm(message, function () {
            var form = el.form || el.closest('form');
            if (form) form.submit();
            else if (el.href) location.href = el.href;
        });
    }, true);

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        if (confirmModal && confirmModal.classList.contains('show')) { closeConfirm(); return; }
        var open = document.querySelector('.modal-overlay.show');
        if (open) closeModal(open);
    });

    /* ---------- Flash messages ---------- */
    function initFlash(flash) {
        var hide = function () {
            flash.classList.add('is-hiding');
            setTimeout(function () { flash.remove(); }, 350);
        };
        var x = flash.querySelector('.admin-flash-x');
        if (x) x.addEventListener('click', hide);
        if (flash.classList.contains('alert-success')) setTimeout(hide, 5000);
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.modal-overlay').forEach(initModal);
        document.querySelectorAll('.img-picker').forEach(initImagePicker);
        document.querySelectorAll('.admin-flash').forEach(initFlash);
    });

    window.AdminUI = { openModal: openModal, closeModal: closeModal, setImagePicker: setImagePicker };
})();
