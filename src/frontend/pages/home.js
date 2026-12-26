import { escapeHtml } from '../services/ui.js';
import { api } from '../services/api.js';
import { auth } from '../services/auth.js';
import { mountAi } from './ai.js';
import { mountDishSearch } from './dish-search.js';

export async function renderHome() {
    const role = auth.getRole();
    const user = auth.getUser();

    window.renderLayout({
        active: 'home',
        role,
        content: `<div class="loading">Загрузка...</div>`,
    });

    const content = document.querySelector('.content');
    try {
        const [stats, orders] = await Promise.all([
            api.getStats(),
            api.getOrders(),
        ]);

        if (!content.isConnected) return;
        const lastOrders = orders.slice(0, 5);

        content.innerHTML = `
            <div class="page-title">Добро пожаловать, ${escapeHtml(user.name)}!</div>

            <div class="stat-grid">
                <div class="stat">
                    <div class="stat-value">${stats.byStatus.cooking}</div>
                    <div class="stat-label">Готовится</div>
                </div>
                <div class="stat">
                    <div class="stat-value">${stats.byStatus.new}</div>
                    <div class="stat-label">Новые</div>
                </div>
                <div class="stat">
                    <div class="stat-value">${stats.byStatus.paid}</div>
                    <div class="stat-label">Оплачено</div>
                </div>
            </div>

            <div style="font-size:16px; font-weight:600; margin-bottom:12px;">
                Последние заказы
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>№</th><th>Клиент</th><th>Сумма</th><th>Статус</th><th>AI</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${lastOrders.map(o => `
                            <tr onclick="location.hash='#/orders/${o.id}'" style="cursor:pointer;">
                                <td>${o.id}</td>
                                <td>${escapeHtml(o.clientName)}</td>
                                <td>${o.total} ₽</td>
                                <td>${statusBadge(o.status)}</td><td><button class="btn" data-ai-summary="${o.id}">Резюме</button></td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            </div>
        `;
        const aiRoot = document.createElement('section');
        content.append(aiRoot);
        await mountAi(aiRoot, content);
        const searchRoot = document.createElement('section');
        content.append(searchRoot);
        await mountDishSearch(searchRoot);
    } catch (err) {
        if (content.isConnected) content.innerHTML =
            `<div class="loading">Ошибка: ${escapeHtml(err.message)}</div>`;
    }
}

function statusBadge(status) {
    const map = {
        new:       ['Принят',    'badge-light'],
        cooking:   ['Готовится', 'badge-dark'],
        ready:     ['Готов',     'badge-mid'],
        paid:      ['Оплачен',   'badge-mid'],
        cancelled: ['Отменён',   'badge-light'],
    };
    const [label, cls] = map[status] || [status, 'badge-light'];
    return `<span class="badge ${cls}">${escapeHtml(label)}</span>`;
}
