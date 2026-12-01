/*
 * Seat map interactions: select seats, choose a tariff per seat, keep the total and the 10-ticket limit (FR-35).
 * Progressive enhancement over a plain form: the server re-checks everything (availability, tariffs, limits).
 */
const dataNode = document.getElementById('seat-map-data');
const form = document.querySelector('[data-booking-form]');

if (dataNode && form) {
    const { maxTickets, zones } = JSON.parse(dataNode.textContent);
    const zonesById = new Map(zones.map((zone) => [zone.id, zone]));
    const list = form.querySelector('[data-selection]');
    const empty = form.querySelector('[data-empty]');
    const totalNode = form.querySelector('[data-total]');
    const limitNode = form.querySelector('[data-limit]');
    const submit = form.querySelector('[data-submit]');
    const standingInputs = [...form.querySelectorAll('[data-standing]')];
    const money = new Intl.NumberFormat('fr-MA', { style: 'currency', currency: 'MAD' });

    /** @type {Map<string, {label: string, zone: object, item: HTMLElement, select: HTMLSelectElement}>} */
    const selected = new Map();

    const standingCount = () => standingInputs.reduce((sum, input) => sum + (parseInt(input.value, 10) || 0), 0);
    const ticketCount = () => selected.size + standingCount();

    function refresh() {
        let total = 0;
        selected.forEach(({ zone, select }) => {
            const price = zone.prices.find((p) => p.code === select.value);
            total += price ? price.amount : 0;
        });
        standingInputs.forEach((input) => { total += (parseInt(input.value, 10) || 0) * parseInt(input.dataset.price, 10); });

        const count = ticketCount();
        totalNode.textContent = money.format(total / 100);
        empty.hidden = selected.size > 0;
        limitNode.classList.toggle('form-error', count > maxTickets);
        submit.disabled = count === 0 || count > maxTickets;
        // Button wording comes from the page (public site: "Réserver ... (10 min pour payer)", box office: "Vendre").
        const { label = 'Réserver', suffix = '' } = submit.dataset;
        submit.textContent = count > 0 ? `${label} ${count} billet${count > 1 ? 's' : ''} ${suffix}`.trim() : `${label} ${suffix}`.trim();
    }

    function addSeat(button) {
        const id = button.dataset.seatId;
        const zone = zonesById.get(parseInt(button.dataset.zoneId, 10));
        const item = document.createElement('li');
        const label = document.createElement('label');
        const select = document.createElement('select');

        label.htmlFor = `tariff-${id}`;
        label.textContent = `Place ${button.dataset.label} · ${zone.name}`;
        select.id = `tariff-${id}`;
        select.name = `seats[${id}]`;
        zone.prices.forEach((price) => {
            select.add(new Option(`${price.label} · ${money.format(price.amount / 100)}`, price.code));
        });
        select.addEventListener('change', refresh);

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'link';
        remove.textContent = 'Retirer';
        remove.setAttribute('aria-label', `Retirer la place ${button.dataset.label}`);
        remove.addEventListener('click', () => toggle(button));

        item.append(label, select, remove);
        list.append(item);
        selected.set(id, { zone, item, select });
    }

    function toggle(button) {
        const id = button.dataset.seatId;
        if (selected.has(id)) {
            selected.get(id).item.remove();
            selected.delete(id);
            button.setAttribute('aria-pressed', 'false');
        } else {
            if (ticketCount() >= maxTickets) {
                limitNode.classList.add('form-error');
                return;
            }
            addSeat(button);
            button.setAttribute('aria-pressed', 'true');
        }
        refresh();
    }

    document.querySelectorAll('[data-seat-map] .seat:not([disabled])').forEach((button) => {
        button.addEventListener('click', () => toggle(button));
    });
    standingInputs.forEach((input) => input.addEventListener('input', refresh));
    refresh();
}
