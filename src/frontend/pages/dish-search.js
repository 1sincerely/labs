import { api } from '../services/api.js';
import { escapeHtml } from '../services/ui.js';

function highlighted(text, fragment) {
    const result = document.createDocumentFragment();
    if (!fragment) {
        result.append(document.createTextNode(text || ''));
        return result;
    }
    const parsed = new DOMParser().parseFromString(fragment, 'text/html');
    const copy = (node, parent) => {
        if (node.nodeType === Node.TEXT_NODE) parent.append(document.createTextNode(node.textContent));
        else if (node.nodeType === Node.ELEMENT_NODE) {
            const target = node.tagName === 'MARK' ? document.createElement('mark') : parent;
            if (target !== parent) parent.append(target);
            for (const child of node.childNodes) copy(child, target);
        }
    };
    for (const child of parsed.body.childNodes) copy(child, result);
    return result;
}

export async function mountDishSearch(root) {
    root.innerHTML = `
        <div class="page-title" style="margin-top:24px">Поиск по меню</div>
        <form class="dish-search-form">
            <input class="input" name="q" placeholder="Название, состав или категория" maxlength="200" required aria-label="Поисковый запрос">
            <select class="input" name="category_id" aria-label="Категория"><option value="">Все категории</option></select>
            <select class="input" name="available" aria-label="Доступность">
                <option value="">Любая доступность</option><option value="true">В меню</option><option value="false">Недоступно</option>
            </select>
            <button class="btn" type="submit">Найти</button>
        </form>
        <p class="search-summary" aria-live="polite"></p>
        <div class="search-results"></div>
        <div class="search-pagination" hidden><button class="btn" data-page="prev">Назад</button> <button class="btn" data-page="next">Далее</button></div>
    `;
    const form = root.querySelector('form');
    const summary = root.querySelector('.search-summary');
    const results = root.querySelector('.search-results');
    const pages = root.querySelector('.search-pagination');
    let offset = 0;
    let latest = 0;
    try {
        const categories = await api.getCategories();
        if (!root.isConnected) return;
        form.elements.category_id.innerHTML += categories.map(c => `<option value="${Number(c.id)}">${escapeHtml(c.name)}</option>`).join('');
    } catch (error) {
        if (root.isConnected) summary.textContent = error.message;
    }
    const search = async () => {
        const id = ++latest;
        const params = new URLSearchParams(new FormData(form));
        for (const [key, value] of [...params]) if (value === '') params.delete(key);
        params.set('offset', offset);
        params.set('limit', 10);
        form.querySelector('button').disabled = true;
        summary.textContent = 'Поиск…';
        try {
            const data = await api.searchMenu(params);
            if (id !== latest || !root.isConnected) return;
            summary.textContent = `Найдено: ${data.total}. ${data.engine === 'postgres' ? 'Упрощённый поиск: только по названию.' : 'Полнотекстовый поиск.'}`;
            results.replaceChildren();
            if (!data.results.length) results.textContent = data.message || 'Ничего не найдено';
            for (const item of data.results) {
                const card = document.createElement('article');
                card.className = 'search-result';
                card.innerHTML = `<strong class="search-title"></strong><span>${Number(item.price)} ₽</span><p class="search-description"></p><small class="search-category"></small>`;
                card.querySelector('.search-title').append(highlighted(item.title, item.highlight?.title?.[0]));
                card.querySelector('.search-description').append(highlighted(item.description, item.highlight?.description?.[0]));
                card.querySelector('.search-category').append(highlighted(item.category_title, item.highlight?.category_title?.[0]));
                results.append(card);
            }
            pages.hidden = data.total === 0;
            pages.querySelector('[data-page="prev"]').disabled = offset === 0;
            pages.querySelector('[data-page="next"]').disabled = offset + 10 >= data.total || offset + 20 > 10000;
        } catch (error) {
            if (id === latest && root.isConnected) {
                summary.textContent = error.message;
                results.replaceChildren();
                pages.hidden = true;
            }
        } finally {
            if (id === latest && root.isConnected) form.querySelector('button').disabled = false;
        }
    };
    form.addEventListener('submit', event => { event.preventDefault(); offset = 0; search(); });
    pages.addEventListener('click', event => {
        const direction = event.target.dataset.page;
        if (!direction) return;
        offset = Math.max(0, offset + (direction === 'next' ? 10 : -10));
        search();
    });
}
