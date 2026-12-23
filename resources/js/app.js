document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        const targetId = button.getAttribute('data-target');
        const input = targetId ? document.getElementById(targetId) : null;

        if (! input) {
            return;
        }

        button.addEventListener('click', () => {
            const shouldShow = input.type === 'password';
            input.type = shouldShow ? 'text' : 'password';
            const fieldLabel = button.getAttribute('data-label') || 'كلمة المرور';
            button.textContent = shouldShow ? 'إخفاء' : 'إظهار';
            button.setAttribute('aria-label', (shouldShow ? 'إخفاء ' : 'إظهار ') + fieldLabel);
        });
    });
});
