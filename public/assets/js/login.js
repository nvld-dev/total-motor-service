const form = document.querySelector('[data-login-form]');
const toggle = form.querySelector('[data-password-toggle]');
const { username, password } = form.elements;
const submit = form.querySelector('button[type="submit"]');

toggle.hidden = false;
toggle.addEventListener('click', () => {
    setPasswordVisibility(password.type === 'password');
});

function setPasswordVisibility(visible) {
    password.type = visible ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(visible));
    toggle.querySelector('[data-password-show]').hidden = visible;
    toggle.querySelector('[data-password-hide]').hidden = !visible;
}

function fieldError(input, message) {
    const error = document.getElementById(input.id + '-error');
    error.textContent = message;
    error.hidden = !message;
    if (message) {
        input.setAttribute('aria-invalid', 'true');
        input.setAttribute('aria-describedby', error.id);
    } else {
        input.removeAttribute('aria-invalid');
        input.removeAttribute('aria-describedby');
    }
}

function loading(active) {
    submit.disabled = active;
    submit.setAttribute('aria-busy', String(active));
    submit.querySelector('[data-button-label]').hidden = active;
    submit.querySelectorAll('[data-loading]').forEach((element) => { element.hidden = !active; });
}

form.addEventListener('input', (event) => {
    if (event.target === username || event.target === password) fieldError(event.target, '');
});
form.addEventListener('submit', (event) => {
    if (submit.disabled) {
        event.preventDefault();
        return;
    }
    const needsUsername = username.value.trim() === '';
    const needsPassword = password.value === '';
    fieldError(username, needsUsername ? 'Masukkan username.' : '');
    fieldError(password, needsPassword ? 'Masukkan kata sandi.' : '');
    if (needsUsername || needsPassword) {
        event.preventDefault();
        (needsUsername ? username : password).focus();
        return;
    }
    loading(true);
});
window.addEventListener('pagehide', () => {
    password.value = '';
    setPasswordVisibility(false);
});
window.addEventListener('pageshow', () => loading(false));
