async function request(method, path, body, meta = false) {
    const headers = { 'Content-Type': 'application/json' };

    const token = localStorage.getItem('token');
    if (token) headers['Authorization'] = 'Bearer ' + token;

    const options = { method, headers };
    if (body) options.body = JSON.stringify(body);

    let result;
    try {
        result = await fetch(path, options);
    } catch {
        throw new ApiError('Нет связи с сервером. Проверьте подключение.', 0);
    }

    if (result.status === 401 && path !== '/api/auth/login') {
        localStorage.removeItem('token');
        localStorage.removeItem('user');
        sessionStorage.setItem('authMessage', 'Сессия истекла. Войдите снова.');
        location.hash = '#/login';

    }

    let data = null;
    if (result.status !== 204) {
        try {
            data = await result.json();
        } catch {
            throw new ApiError('Сервер вернул некорректный ответ.', result.status);
        }
    }

    if (!result.ok) throw new ApiError(data?.error || 'Ошибка: ' + result.status, result.status, data?.errors);

    return meta ? { items: data, total: Number(result.headers.get('X-Total-Count') || 0) } : data;
}

export class ApiError extends Error {
    constructor(message, status, errors = {}) {
        super(message);
        this.status = status;
        this.errors = errors;
    }
}

export const api = {
    getMenuPage(filters) { return request('GET', '/api/dishes?' + new URLSearchParams(filters), null, true); },
    aiSummary(id) { return request('POST', '/api/orders/' + id + '/ai/summary', {}); },
    aiAsk(question) { return request('POST', '/api/ai/ask', { question }); },
    aiStatus() { return request('GET', '/api/ai/status'); },
    aiCategory(id) { return request('POST', '/api/categories/' + id + '/ai/summary', {}); },
    aiJob(id) { return request('GET', '/api/ai/jobs/' + id); },
    getCategories() {
        return request('GET', '/api/categories');
    },
    searchMenu(params) {
        return request('GET', '/api/search?' + params.toString());
    },
    me() {
        return request('GET', '/api/auth/me');
    },

    logout() {
        return request('POST', '/api/auth/logout');
    },

    login(email, password) {
        return request('POST', '/api/auth/login', { email, password });
    },

    getStats() {
        return request('GET', '/api/stats');
    },

    getOrders(filters) {
        let base = '/api/orders';
        const searchParams = filters ? new URLSearchParams({ sort: '-id', ...filters }).toString() : '';
        if (searchParams) base += '?' + searchParams;
        return request('GET', base);
    },

    getOrder(id) {
        return request('GET', '/api/orders/' + id);
    },

    createOrder(data) {
        return request('POST', '/api/orders', data);
    },

    updateOrderStatus(id, status) {
        return request('PATCH', '/api/orders/' + id, { status });
    },

    deleteOrder(id) {
        return request('DELETE', '/api/orders/' + id);
    },

    getMenu() {
        return request('GET', '/api/dishes');
    },

    getClients() {
        return request('GET', '/api/clients');
    },
};
