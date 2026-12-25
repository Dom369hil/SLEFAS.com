(function () {
    'use strict';

    const root = document.documentElement;
    const themeToggle = document.getElementById('theme-toggle');
    const themeLabel = themeToggle.querySelector('.theme-label');
    const themeIcon = themeToggle.querySelector('.theme-icon');
    const savedTheme = window.localStorage.getItem('slefas-theme');
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

    function applyTheme(theme) {
        root.dataset.theme = theme;
        const isDark = theme === 'dark';
        themeToggle.setAttribute('aria-pressed', String(isDark));
        themeToggle.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
        themeLabel.textContent = isDark ? 'Light mode' : 'Dark mode';
        themeIcon.textContent = isDark ? '☀' : '☾';

        const themeColor = document.querySelector('meta[name="theme-color"]');
        if (themeColor) {
            themeColor.content = isDark ? '#1F2024' : '#F8F7F4';
        }
    }

    applyTheme(savedTheme || (prefersDark ? 'dark' : 'light'));
    themeToggle.addEventListener('click', function () {
        const nextTheme = root.dataset.theme === 'dark' ? 'light' : 'dark';
        window.localStorage.setItem('slefas-theme', nextTheme);
        applyTheme(nextTheme);
    });

    document.querySelectorAll('[data-password-toggle]').forEach(function (toggle) {
        toggle.addEventListener('click', function () {
            const input = document.getElementById(toggle.dataset.passwordToggle);
            if (!input) {
                return;
            }

            const isVisible = input.type === 'text';
            input.type = isVisible ? 'password' : 'text';
            toggle.textContent = isVisible ? 'Show' : 'Hide';
            toggle.setAttribute('aria-pressed', String(!isVisible));
            toggle.setAttribute('aria-label', isVisible ? 'Show password' : 'Hide password');
        });
    });

    const resetToken = document.getElementById('reset-token');
    const resetForm = document.getElementById('reset-form');
    if (resetToken && resetForm) {
        const tokenMatch = /^#token=([a-f0-9]{64})$/i.exec(window.location.hash);
        if (tokenMatch) {
            resetToken.value = tokenMatch[1].toLowerCase();
        }

        if (window.location.hash && window.history && window.history.replaceState) {
            window.history.replaceState(null, document.title, window.location.pathname + window.location.search);
        }

        const tokenIsWellFormed = /^[a-f0-9]{64}$/.test(resetToken.value);
        const linkError = document.getElementById('reset-link-error');
        const resetSubmit = document.getElementById('reset-submit');
        if (!tokenIsWellFormed) {
            linkError.hidden = false;
            resetSubmit.disabled = true;
        }

        resetForm.addEventListener('submit', function () {
            resetSubmit.disabled = true;
            resetSubmit.querySelector('span:first-child').textContent = 'Resetting password...';
        });
    }

    const recoveryForm = document.getElementById('recovery-form');
    if (recoveryForm) {
        recoveryForm.addEventListener('submit', function () {
            const submitButton = document.getElementById('recovery-submit');
            submitButton.disabled = true;
            submitButton.querySelector('span:first-child').textContent = 'Sending request...';
        });
    }
})();
