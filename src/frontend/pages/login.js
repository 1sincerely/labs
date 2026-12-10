import { escapeHtml } from '../services/ui.js';
import { api } from '../services/api.js';
import { auth } from '../services/auth.js';

export function renderLogin() {
    const message = sessionStorage.getItem('authMessage') || '';
    sessionStorage.removeItem('authMessage');
    document.getElementById('app').innerHTML = `
        <div class="login-wrap">
            <form class="login-card" id="login-form">
                <div class="login-title">RESTAURANT</div>
                <div>
                    <label class="field-label">Email</label>
                    <input class="input" id="email" name="email" type="email" value="admin@example.test" required autofocus>
                    <div class="field-error" id="error-email"></div>
                </div>
                <div>
                    <label class="field-label">Пароль</label>
                    <input class="input" id="password" name="password" type="password" required>
                    <div class="field-error" id="error-password"></div>
                </div>
                <button class="btn btn-primary btn-block" type="submit" id="login-btn">
                    ВОЙТИ
                </button>
                <div style="text-align:center; font-size:13px; color:#666; margin-top:8px;">
                    Учебный пароль: 123456
                </div>
                <div class="field-error" id="login-error" role="alert">${escapeHtml(message)}</div>
            </form>
        </div>
    `;

    const form = document.getElementById('login-form');
    const btn = document.getElementById('login-btn');

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        btn.disabled = true;
        btn.textContent = 'Вход...';

        const email = form.elements.email.value.trim();
        const password = form.elements.password.value;
        document.querySelectorAll('.field-error').forEach(el => el.textContent = '');

        try {
            const { token, user } = await api.login(email, password);
            auth.save(token, user);
            window.showToast('Добро пожаловать, ' + user.name);
            location.hash = '#/';
        } catch (err) {
            for (const [key, value] of Object.entries(err.errors || {})) {
                const el = document.getElementById('error-' + key);
                if (el) el.textContent = value;
            }
            document.getElementById('login-error').textContent = err.message;
            btn.disabled = false;
            btn.textContent = 'ВОЙТИ';
        }
    });
}
