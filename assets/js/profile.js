(function () {
    const root = document.documentElement;
    const themeToggle = document.getElementById('theme-toggle');
    const sidebar = document.getElementById('sidebar');
    const menuToggle = document.getElementById('menu-toggle');
    const backdrop = document.getElementById('sidebar-backdrop');

    function setTheme(theme) {
        root.dataset.theme = theme;
        if (themeToggle) {
            themeToggle.setAttribute('aria-pressed', String(theme === 'dark'));
            themeToggle.setAttribute(
                'aria-label',
                theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'
            );
            const themeColor = document.querySelector('meta[name="theme-color"]');
            if (themeColor) {
                themeColor.content = theme === 'dark' ? '#1F2024' : '#F8F7F4';
            }
        }
    }

    const savedTheme = window.localStorage.getItem('slefas-theme');
    const preferredTheme = window.matchMedia('(prefers-color-scheme: dark)').matches
        ? 'dark'
        : 'light';
    setTheme(savedTheme || preferredTheme);

    if (themeToggle) {
        themeToggle.addEventListener('click', function () {
            const theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
            window.localStorage.setItem('slefas-theme', theme);
            setTheme(theme);
        });
    }

    function closeSidebar() {
        if (!sidebar || !menuToggle || !backdrop) {
            return;
        }
        sidebar.classList.remove('is-open');
        backdrop.classList.remove('is-visible');
        menuToggle.setAttribute('aria-expanded', 'false');
        menuToggle.setAttribute('aria-label', 'Open navigation menu');
        document.body.classList.remove('menu-open');
    }

    if (sidebar && menuToggle && backdrop) {
        menuToggle.addEventListener('click', function () {
            const isOpen = sidebar.classList.toggle('is-open');
            backdrop.classList.toggle('is-visible', isOpen);
            menuToggle.setAttribute('aria-expanded', String(isOpen));
            menuToggle.setAttribute(
                'aria-label',
                isOpen ? 'Close navigation menu' : 'Open navigation menu'
            );
            document.body.classList.toggle('menu-open', isOpen);
        });
        backdrop.addEventListener('click', closeSidebar);
        sidebar.querySelectorAll('a[href]').forEach(function (link) {
            link.addEventListener('click', closeSidebar);
        });
    }

    document.querySelectorAll('.password-visibility').forEach(function (button) {
        button.addEventListener('click', function () {
            const input = button.parentElement.querySelector('input');
            if (!input) {
                return;
            }
            const showPassword = input.type === 'password';
            input.type = showPassword ? 'text' : 'password';
            button.textContent = showPassword ? 'Hide' : 'Show';
            button.setAttribute('aria-pressed', String(showPassword));
            button.setAttribute(
                'aria-label',
                (showPassword ? 'Hide ' : 'Show ') + input.labels[0].textContent.toLowerCase()
            );
        });
    });

    const passwordForm = document.getElementById('password-form');
    const newPassword = document.getElementById('new-password');
    const confirmPassword = document.getElementById('confirm-password');
    const matchFeedback = document.getElementById('password-match-feedback');

    function updatePasswordMatch() {
        if (!newPassword || !confirmPassword || !matchFeedback) {
            return true;
        }
        matchFeedback.classList.remove('is-match', 'is-mismatch');
        confirmPassword.setCustomValidity('');

        if (!confirmPassword.value) {
            matchFeedback.textContent = '';
            return true;
        }
        if (newPassword.value === confirmPassword.value) {
            matchFeedback.textContent = 'Passwords match.';
            matchFeedback.classList.add('is-match');
            return true;
        }
        matchFeedback.textContent = 'Passwords do not match.';
        matchFeedback.classList.add('is-mismatch');
        confirmPassword.setCustomValidity('The new password and confirmation do not match.');
        return false;
    }

    if (newPassword && confirmPassword) {
        newPassword.addEventListener('input', updatePasswordMatch);
        confirmPassword.addEventListener('input', updatePasswordMatch);
    }

    function setFieldError(form, fieldName, message) {
        const errorElement = form.querySelector('[data-error-for="' + fieldName + '"]');
        const field = form.elements.namedItem(fieldName);
        if (errorElement) {
            errorElement.textContent = message;
        }
        if (field && field.setAttribute) {
            field.setAttribute('aria-invalid', message ? 'true' : 'false');
        }
    }

    function clearFieldErrors(form) {
        form.querySelectorAll('[data-error-for]').forEach(function (errorElement) {
            errorElement.textContent = '';
        });
        form.querySelectorAll('[aria-invalid="true"]').forEach(function (field) {
            field.removeAttribute('aria-invalid');
        });
    }

    function submitWithValidation(form, validator) {
        form.addEventListener('submit', function (event) {
            clearFieldErrors(form);
            const errors = validator();
            const firstInvalid = Object.keys(errors)[0];
            if (firstInvalid) {
                event.preventDefault();
                Object.keys(errors).forEach(function (fieldName) {
                    setFieldError(form, fieldName, errors[fieldName]);
                });
                const invalidField = form.elements.namedItem(firstInvalid);
                if (invalidField && invalidField.focus) {
                    invalidField.focus();
                }
                return;
            }
            const submitButton = form.querySelector('button[type="submit"]');
            if (submitButton) {
                submitButton.disabled = true;
                submitButton.setAttribute('aria-busy', 'true');
            }
        });
    }

    const profileForm = document.getElementById('profile-form');
    if (profileForm) {
        const fullName = profileForm.elements.namedItem('full_name');
        const username = profileForm.elements.namedItem('username');
        const email = profileForm.elements.namedItem('email');
        submitWithValidation(profileForm, function () {
            const errors = {};
            if (!fullName.value.trim() || fullName.value.trim().length > 100) {
                errors.full_name = 'Enter your full name using no more than 100 characters.';
            }
            if (!/^[A-Za-z0-9._-]{3,50}$/.test(username.value.trim())) {
                errors.username = 'Use 3–50 letters, numbers, periods, underscores, or hyphens.';
            }
            if (!email.value.trim() || !email.validity.valid || email.value.trim().length > 150) {
                errors.email = 'Enter a valid email address using no more than 150 characters.';
            }
            return errors;
        });
    }

    if (passwordForm) {
        submitWithValidation(passwordForm, function () {
            const errors = {};
            const currentPassword = passwordForm.elements.namedItem('current_password');
            if (!currentPassword.value) {
                errors.current_password = 'Enter your current password.';
            }
            if (!newPassword.value || newPassword.value.length < 8) {
                errors.new_password = 'Your new password must be at least 8 characters long.';
            }
            if (newPassword.value.length > 4096) {
                errors.new_password = 'Your new password is too long.';
            }
            if (!confirmPassword.value || newPassword.value !== confirmPassword.value) {
                errors.confirm_password = 'Enter the same new password in both fields.';
            }
            updatePasswordMatch();
            return errors;
        });
    }
})();
