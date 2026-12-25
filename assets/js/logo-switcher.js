(function () {
    const root = document.documentElement;
    const logos = document.querySelectorAll('img[data-logo-light][data-logo-dark]');
    const faviconLinks = document.querySelectorAll('link[data-favicon-light][data-favicon-dark]');

    function currentTheme() {
        if (root.dataset.theme === 'dark' || root.dataset.theme === 'light') {
            return root.dataset.theme;
        }

        const savedTheme = window.localStorage.getItem('slefas-theme');
        if (savedTheme === 'dark' || savedTheme === 'light') {
            return savedTheme;
        }

        return window.matchMedia('(prefers-color-scheme: dark)').matches
            ? 'dark'
            : 'light';
    }

    function applyLogoTheme() {
        const theme = currentTheme();

        logos.forEach(function (logo) {
            const fixedTheme = logo.dataset.logoFixed;
            const useDarkLogo = fixedTheme === 'dark'
                || (fixedTheme !== 'light' && theme === 'dark');
            const nextSource = useDarkLogo
                ? logo.dataset.logoDark
                : logo.dataset.logoLight;

            if (nextSource && logo.getAttribute('src') !== nextSource) {
                logo.setAttribute('src', nextSource);
            }
        });

        faviconLinks.forEach(function (link) {
            const nextSource = theme === 'dark'
                ? link.dataset.faviconDark
                : link.dataset.faviconLight;

            if (nextSource && link.getAttribute('href') !== nextSource) {
                link.setAttribute('href', nextSource);
            }
        });
    }

    applyLogoTheme();

    const observer = new MutationObserver(function (mutations) {
        const themeChanged = mutations.some(function (mutation) {
            return mutation.attributeName === 'data-theme';
        });

        if (themeChanged) {
            applyLogoTheme();
        }
    });

    observer.observe(root, {
        attributes: true,
        attributeFilter: ['data-theme'],
    });
})();
