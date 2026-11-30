const hint = document.querySelector('#redeem-limit');
const form = hint.closest('form');
const {client, gross, redeem} = form.elements;
let pending;
let timer;

function refreshLimit() {
    clearTimeout(timer);
    pending?.abort();
    redeem.max = '200000';
    if (!client.value || !gross.value || !client.validity.valid || !gross.validity.valid) {
        hint.textContent = 'Введите корректные номер счёта и сумму покупки.';
        return;
    }

    hint.textContent = 'Рассчитываем лимит…';
    const query = new URLSearchParams({client: client.value, gross: gross.value});
    const request = new AbortController();
    pending = request;
    timer = setTimeout(async () => {
        try {
            const response = await fetch('/operator/limit?' + query, {signal: request.signal});
            const data = await response.json();
            if (request.signal.aborted) return;
            if (!response.ok) {
                hint.textContent = data.error || 'Лимит недоступен.';
                return;
            }
            redeem.max = String(data.limit);
            hint.textContent = 'Можно списать до ' + data.limit + ' баллов.';
        } catch {
            if (!request.signal.aborted) hint.textContent = 'Не удалось загрузить лимит. Сервер проверит его при оформлении.';
        }
    }, 250);
}

client.addEventListener('input', refreshLimit);
gross.addEventListener('input', refreshLimit);
if (client.value && gross.value) refreshLimit();
