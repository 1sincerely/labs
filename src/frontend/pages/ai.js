import { api } from '../services/api.js';

export async function mountAi(root, content) {
    root.innerHTML = `<div class="page-title" style="margin-top:24px">AI-помощник</div>
        <p class="ai-mode"></p><p class="ai-output" role="status" style="white-space:pre-wrap"></p>
        <form class="ai-ask"><input class="input" name="question" maxlength="500" required placeholder="Например: борщ" aria-label="Вопрос помощнику"><button class="btn">Спросить</button></form>
        <ul class="ai-sources"></ul><form class="ai-category"><select class="input" name="category" aria-label="Категория для резюме"></select><button class="btn">Резюме категории</button></form>`;
    const output = root.querySelector('.ai-output');
    const summaryOutput = document.createElement('p');
    summaryOutput.className = 'ai-summary-output';
    summaryOutput.style.whiteSpace = 'pre-wrap';
    summaryOutput.setAttribute('role', 'status');
    content.querySelector('.table-wrap').before(summaryOutput);
    const sources = root.querySelector('.ai-sources');
    const show = (data, target = output) => {
        if (!root.isConnected) return;
        target.textContent = `${data.mode === 'mock' ? 'Учебный ответ mock. ' : ''}${data.text}`;
        if (target !== output) return;
        sources.replaceChildren();
        for (const item of data.sources || []) {
            const li = document.createElement('li');
            li.textContent = `[dish:${item.id}] ${item.title}: ${item.description || ''}`;
            sources.append(li);
        }
    };
    const act = async (button, fn, target = output) => {
        button.disabled = true;
        target.textContent = 'Получение ответа…';
        if (target === output) sources.replaceChildren();
        try { show(await fn(), target); }
        catch (error) { if (root.isConnected) target.textContent = error.message; }
        finally { if (button.isConnected) button.disabled = false; }
    };
    content.querySelectorAll('[data-ai-summary]').forEach(button => button.addEventListener('click', event => {
        event.stopPropagation();
        act(button, () => api.aiSummary(button.dataset.aiSummary), summaryOutput);
    }));
    const ask = root.querySelector('.ai-ask');
    ask.addEventListener('submit', event => {
        event.preventDefault();
        act(ask.querySelector('button'), () => api.aiAsk(ask.elements.question.value.trim()));
    });
    const category = root.querySelector('.ai-category');
    category.addEventListener('submit', event => {
        event.preventDefault();
        act(category.querySelector('button'), async () => {
            const job = await api.aiCategory(category.elements.category.value);
            for (let i = 0; i < 60 && root.isConnected; i++) {
                const state = await api.aiJob(job.id);
                if (state.status === 'done') return state.result;
                if (state.status === 'failed') throw new Error(state.error || 'Не удалось получить резюме');
                output.textContent = `AI-задача №${job.id}: ${state.status}. Ожидание воркера…`;
                await new Promise(resolve => setTimeout(resolve, 1000));
            }
            throw new Error('Время ожидания истекло. Проверьте работу воркера.');
        });
    });
    try {
        const [status, categories] = await Promise.all([api.aiStatus(), api.getCategories()]);
        if (!root.isConnected) return;
        root.querySelector('.ai-mode').textContent = `Режим: ${status.mode}. Ответ требует проверки.`;
        for (const item of categories) {
            const option = document.createElement('option');
            option.value = item.id; option.textContent = item.name; category.elements.category.append(option);
        }
    } catch (error) { if (root.isConnected) output.textContent = error.message; }
}
