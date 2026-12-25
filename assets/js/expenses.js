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

    document.querySelectorAll('.delete-form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm('Delete this expense? This action cannot be undone.')) {
                event.preventDefault();
                return;
            }
            const button = form.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = true;
                button.textContent = 'Deleting…';
            }
        });
    });

    const filterForm = document.getElementById('expense-filters');
    if (filterForm) {
        filterForm.addEventListener('submit', function () {
            const loading = document.getElementById('loading-indicator');
            const submit = document.getElementById('filter-submit');
            if (loading) {
                loading.hidden = false;
            }
            if (submit) {
                submit.disabled = true;
                submit.querySelector('span').textContent = 'Applying…';
            }
        });
    }

    const editModal = document.getElementById('edit-modal');
    const editButtons = document.querySelectorAll('.edit-expense');

    function setEditValues(values, expenseId) {
        document.getElementById('edit-expense-id').value = expenseId || '';
        document.getElementById('edit-item-name').value = values.item_name || '';
        document.getElementById('edit-category-id').value = values.category_id || '';
        document.getElementById('edit-expense-date').value = values.expense_date || '';
        document.getElementById('edit-quantity').value = values.quantity || '';
        document.getElementById('edit-unit-price').value = values.unit_price || '';
        document.getElementById('edit-unit-of-measure').value = values.unit_of_measure || '';
        document.getElementById('edit-description').value = values.description || '';
        updateTotalPreview('edit-quantity', 'edit-unit-price', 'edit-total-preview');
    }

    function openEditModal() {
        editModal.classList.add('is-open');
        editModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('modal-open');
        document.getElementById('edit-item-name').focus();
    }

    function closeEditModal() {
        editModal.classList.remove('is-open');
        editModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('modal-open');
    }

    function updateTotalPreview(quantityId, priceId, outputId) {
        const quantity = Number(document.getElementById(quantityId).value);
        const price = Number(document.getElementById(priceId).value);
        const total = Number.isFinite(quantity) && Number.isFinite(price)
            ? quantity * price
            : 0;
        document.getElementById(outputId).textContent = 'GH₵' + total.toLocaleString('en-GH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    editButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            setEditValues({
                item_name: button.dataset.itemName,
                category_id: button.dataset.categoryId,
                quantity: button.dataset.quantity,
                unit_price: button.dataset.unitPrice,
                unit_of_measure: button.dataset.unitOfMeasure,
                expense_date: button.dataset.expenseDate,
                description: button.dataset.description
            }, button.dataset.expenseId);
            openEditModal();
        });
    });

    if (editModal) {
        document.getElementById('close-edit-modal').addEventListener('click', closeEditModal);
        document.getElementById('cancel-edit-modal').addEventListener('click', closeEditModal);
        editModal.addEventListener('click', function (event) {
            if (event.target === editModal) {
                closeEditModal();
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && editModal.classList.contains('is-open')) {
                closeEditModal();
            }
        });

        const editStateElement = document.getElementById('edit-form-state');
        if (editStateElement) {
            const editState = JSON.parse(editStateElement.textContent);
            if (editState.open) {
                openEditModal();
            }
        }
    }

    [
        ['quantity', 'unit-price', 'add-total-preview'],
        ['edit-quantity', 'edit-unit-price', 'edit-total-preview']
    ].forEach(function (fields) {
        const quantity = document.getElementById(fields[0]);
        const price = document.getElementById(fields[1]);
        const output = document.getElementById(fields[2]);
        if (quantity && price && output) {
            [quantity, price].forEach(function (input) {
                input.addEventListener('input', function () {
                    updateTotalPreview(fields[0], fields[1], fields[2]);
                });
            });
            updateTotalPreview(fields[0], fields[1], fields[2]);
        }
    });

    document.querySelectorAll('#edit-expense-form, #add-expense-form').forEach(function (form) {
        form.addEventListener('submit', function () {
            const button = form.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = true;
                const label = button.querySelector('span');
                if (label) {
                    label.textContent = form.id === 'add-expense-form' ? 'Saving…' : 'Saving…';
                } else {
                    button.textContent = 'Saving…';
                }
            }
        });
    });
})();
