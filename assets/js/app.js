/**
 * LearnFlow shared UI behaviour (loaded on every portal page).
 *
 *  - Sidebar drawer for tablet/mobile + collapsible menu groups (state saved)
 *  - Light/dark theme toggle (saved in localStorage)
 *  - Dropdown menus (notifications, profile)
 *  - Confirm dialog for any element with data-confirm="message"
 *  - Adds the CSRF token to every POST form that does not have one yet
 *  - Auto-submit selects (data-auto-submit) and dismissible alerts
 */
(function () {
    'use strict';

    var shell = document.getElementById('appShell');
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    /* ---------- Sidebar drawer ---------- */
    function openSidebar() { if (shell) { shell.classList.add('sidebar-open'); } }
    function closeSidebar() { if (shell) { shell.classList.remove('sidebar-open'); } }

    document.querySelectorAll('[data-sidebar-open]').forEach(function (btn) {
        btn.addEventListener('click', openSidebar);
    });
    document.querySelectorAll('[data-sidebar-close]').forEach(function (el) {
        el.addEventListener('click', closeSidebar);
    });

    /* ---------- Collapsible nav groups ---------- */
    var STORE_KEY = 'lf-nav-open';
    var saved = {};
    try { saved = JSON.parse(localStorage.getItem(STORE_KEY) || '{}'); } catch (e) { saved = {}; }

    document.querySelectorAll('[data-nav-group]').forEach(function (group) {
        var id = group.getAttribute('data-nav-group');
        var toggle = group.querySelector('.nav-group-toggle');

        // The group with the current page is always open; others follow the saved state.
        if (!group.classList.contains('has-active') && saved[id] === true) {
            group.classList.add('open');
            toggle.setAttribute('aria-expanded', 'true');
        }

        toggle.addEventListener('click', function () {
            var isOpen = group.classList.toggle('open');
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            saved[id] = isOpen;
            try { localStorage.setItem(STORE_KEY, JSON.stringify(saved)); } catch (e) {}
        });
    });

    var activeLink = document.querySelector('.sidebar .menu-link.active');
    if (activeLink && activeLink.scrollIntoView) {
        activeLink.scrollIntoView({ block: 'nearest' });
    }

    /* ---------- Theme ---------- */
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var root = document.documentElement;
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem('lf-theme', next); } catch (e) {}
        });
    });

    /* ---------- Dropdowns ---------- */
    function closeDropdowns(except) {
        document.querySelectorAll('[data-dropdown].open').forEach(function (dd) {
            if (dd !== except) {
                dd.classList.remove('open');
                var t = dd.querySelector('[data-dropdown-toggle]');
                if (t) { t.setAttribute('aria-expanded', 'false'); }
            }
        });
    }

    document.querySelectorAll('[data-dropdown]').forEach(function (dd) {
        var toggle = dd.querySelector('[data-dropdown-toggle]');
        if (!toggle) { return; }
        toggle.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = !dd.classList.contains('open');
            closeDropdowns(dd);
            dd.classList.toggle('open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    document.addEventListener('click', function (e) {
        if (!e.target.closest('[data-dropdown]')) { closeDropdowns(null); }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeDropdowns(null);
            closeSidebar();
            hideConfirm();
        }
    });

    /* ---------- Confirm dialog ---------- */
    var modal = document.getElementById('confirmModal');
    var pendingAction = null;

    function showConfirm(message, onOk) {
        if (!modal) {
            if (window.confirm(message)) { onOk(); }
            return;
        }
        modal.querySelector('#confirmMessage').textContent = message || 'Are you sure?';
        pendingAction = onOk;
        modal.hidden = false;
        modal.querySelector('[data-confirm-ok]').focus();
    }

    function hideConfirm() {
        if (modal) { modal.hidden = true; }
        pendingAction = null;
    }

    if (modal) {
        modal.querySelector('[data-confirm-cancel]').addEventListener('click', hideConfirm);
        modal.querySelector('[data-confirm-ok]').addEventListener('click', function () {
            var action = pendingAction;
            hideConfirm();
            if (action) { action(); }
        });
        modal.addEventListener('click', function (e) { if (e.target === modal) { hideConfirm(); } });
    }

    // <form data-confirm="..."> or <button data-confirm="..."> inside a form
    document.addEventListener('submit', function (e) {
        var form = e.target;
        var submitter = e.submitter || document.activeElement;
        var message = (submitter && submitter.getAttribute && submitter.getAttribute('data-confirm')) || form.getAttribute('data-confirm');
        if (message && !form.dataset.confirmed) {
            e.preventDefault();
            showConfirm(message, function () {
                form.dataset.confirmed = '1';
                if (submitter && submitter.name) {
                    var hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = submitter.name;
                    hidden.value = submitter.value;
                    form.appendChild(hidden);
                }
                form.submit();
            });
        }
    }, true);

    // <a href="..." data-confirm="...">
    document.addEventListener('click', function (e) {
        var link = e.target.closest('a[data-confirm]');
        if (link) {
            e.preventDefault();
            showConfirm(link.getAttribute('data-confirm'), function () { window.location.href = link.href; });
        }
    });

    /* ---------- CSRF safety net for every POST form ---------- */
    function ensureCsrf(form) {
        if ((form.getAttribute('method') || '').toLowerCase() !== 'post' || !csrfToken) { return; }
        if (!form.querySelector('input[name="csrf_token"]')) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'csrf_token';
            input.value = csrfToken;
            form.appendChild(input);
        }
    }

    document.querySelectorAll('form').forEach(ensureCsrf);
    document.addEventListener('submit', function (e) { ensureCsrf(e.target); }, true);

    /* ---------- Misc ---------- */
    document.querySelectorAll('[data-auto-submit] select').forEach(function (select) {
        select.addEventListener('change', function () { select.form.submit(); });
    });

    document.querySelectorAll('[data-dismiss-alert]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var alert = btn.closest('.alert');
            if (alert) { alert.remove(); }
        });
    });

    // Simple client-side table filter: <input data-table-filter="#tableId">
    document.querySelectorAll('[data-table-filter]').forEach(function (input) {
        var table = document.querySelector(input.getAttribute('data-table-filter'));
        if (!table) { return; }
        input.addEventListener('input', function () {
            var q = input.value.trim().toLowerCase();
            table.querySelectorAll('tbody tr').forEach(function (row) {
                row.style.display = row.textContent.toLowerCase().indexOf(q) === -1 ? 'none' : '';
            });
        });
    });

    // <input type="file" data-file-name="labelId"> shows the chosen file name
    document.querySelectorAll('input[type="file"][data-file-name]').forEach(function (input) {
        input.addEventListener('change', function () {
            var label = document.getElementById(input.getAttribute('data-file-name'));
            if (label) { label.textContent = input.files.length ? input.files[0].name : 'No file selected'; }
        });
    });

    // <form data-validate> highlights empty required fields before submit
    document.querySelectorAll('form[data-validate]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            var firstInvalid = null;
            form.querySelectorAll('[required]').forEach(function (field) {
                var wrapper = field.closest('.form-field, .form-group');
                var empty = !String(field.value || '').trim();
                if (wrapper) { wrapper.classList.toggle('has-error', empty); }
                if (empty && !firstInvalid) { firstInvalid = field; }
            });
            if (firstInvalid) {
                e.preventDefault();
                e.stopImmediatePropagation();
                firstInvalid.focus();
            }
        });
    });

    // Close the drawer after choosing a page on small screens
    document.querySelectorAll('.sidebar .menu-link').forEach(function (link) {
        link.addEventListener('click', function () {
            if (window.innerWidth < 1024) { closeSidebar(); }
        });
    });

    // Legacy helper still referenced by some parent pages
    window.learnflowConfirmDelete = function (itemName) {
        return window.confirm('Delete this ' + itemName + '? This cannot be undone.');
    };

    // Expose for page scripts
    window.LearnFlow = { confirm: showConfirm, csrfToken: csrfToken };
})();
