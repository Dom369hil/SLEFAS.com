(function () {
    const root = document.documentElement;
    const themeToggle = document.getElementById('theme-toggle');
    const themeLabel = themeToggle.querySelector('.theme-label');
    const themeIcon = themeToggle.querySelector('.theme-icon');
    const savedTheme = window.localStorage.getItem('slefas-theme');
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    const initialTheme = savedTheme || (prefersDark ? 'dark' : 'light');

    function applyTheme(theme) {
        root.dataset.theme = theme;
        const isDark = theme === 'dark';
        themeToggle.setAttribute('aria-pressed', String(isDark));
        themeToggle.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
        themeLabel.textContent = isDark ? 'Light mode' : 'Dark mode';
        themeIcon.textContent = isDark ? '☀' : '☾';
        document.querySelector('meta[name="theme-color"]').content = isDark ? '#1F2024' : '#F8F7F4';
    }

    applyTheme(initialTheme);

    themeToggle.addEventListener('click', function () {
        const nextTheme = root.dataset.theme === 'dark' ? 'light' : 'dark';
        window.localStorage.setItem('slefas-theme', nextTheme);
        applyTheme(nextTheme);
    });

    const passwordInput = document.getElementById('password');
    const passwordToggle = document.getElementById('password-toggle');

    passwordToggle.addEventListener('click', function () {
        const isVisible = passwordInput.type === 'text';
        passwordInput.type = isVisible ? 'password' : 'text';
        passwordToggle.textContent = isVisible ? 'Show' : 'Hide';
        passwordToggle.setAttribute('aria-pressed', String(!isVisible));
        passwordToggle.setAttribute('aria-label', isVisible ? 'Show password' : 'Hide password');
    });

    document.getElementById('login-form').addEventListener('submit', function () {
        const submitButton = document.getElementById('submit-button');
        submitButton.disabled = true;
        submitButton.querySelector('span:first-child').textContent = 'Signing in...';
    });
})();
