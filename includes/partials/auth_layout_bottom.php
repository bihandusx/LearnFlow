        </div>
    </main>
</div>
<script>
    // Theme toggle + password visibility for the public auth pages.
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var root = document.documentElement;
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem('lf-theme', next); } catch (e) {}
        });
    });
    document.querySelectorAll('[data-password-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = btn.parentElement.querySelector('input');
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.querySelector('i').className = show ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        });
    });
    document.querySelectorAll('[data-strength-for]').forEach(function (meter) {
        var input = document.getElementById(meter.getAttribute('data-strength-for'));
        if (!input) { return; }
        input.addEventListener('input', function () {
            var v = input.value, score = 0;
            if (v.length >= 8) { score++; }
            if (/[a-z]/.test(v) && /[A-Z]/.test(v)) { score++; }
            if (/\d/.test(v)) { score++; }
            if (/[^A-Za-z0-9]/.test(v) || v.length >= 12) { score++; }
            meter.setAttribute('data-score', v ? String(score) : '0');
        });
    });
</script>
<?php if (!empty($authExtraJs)): ?>
    <script src="<?= e(asset($authExtraJs)) ?>"></script>
<?php endif; ?>
</body>
</html>
