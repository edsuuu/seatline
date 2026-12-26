const STEPS_PER_HOUR = 6;

const STATES = {
    seated: ['ocupada', 'ocupadas'],
    overdue: ['passou do previsto', 'passaram do previsto'],
    called: ['chamada', 'chamadas'],
    late: ['atrasada', 'atrasadas'],
    reserved: ['reservada', 'reservadas'],
    free: ['livre', 'livres'],
};

const clock = document.getElementById('night-clock');
const plan = document.querySelector('.stage .plan');
const door = document.querySelector('.door');
const queue = document.querySelector('[data-queue]');
const place = document.getElementById('place');
let steps = [];

const summaryOf = (tables) => {
    const parts = [];
    for (const [state, [one, many]] of Object.entries(STATES)) {
        const count = Object.values(tables).filter(([other]) => other === state).length;
        if (count > 0) {
            parts.push(`${count} ${count === 1 ? one : many}`);
        }
    }

    return `${parts.join(', ')}.`;
};

const wordsOf = (time) => {
    const [hours, minutes] = time.split(':').map(Number);

    return `${hours} horas${minutes === 0 ? '' : ` e ${minutes} minutos`}`;
};

const placeOf = ({ position, name, party, waited, detail, isCalled }) => {
    const item = place.content.cloneNode(true).firstElementChild;
    item.toggleAttribute('data-called', isCalled);
    item.querySelector('.position').textContent = position;
    item.querySelector('strong').textContent = name;
    item.querySelector('.soft').textContent = `${party}, há ${waited} min`;
    item.querySelector('.detail').textContent = detail;

    return item;
};

const paint = () => {
    const { time, tables, joins, queue: groups } = steps[clock.value];
    clock.setAttribute('aria-valuetext', wordsOf(time));
    document.querySelector('[data-clock-label]').textContent = time;
    document.getElementById('floor-summary').textContent = summaryOf(tables);

    for (const table of plan.querySelectorAll('[data-table]')) {
        const [state, sign] = tables[table.dataset.table];
        table.dataset.state = state;
        table.querySelector('.sign').textContent = sign;
        table.querySelector('.sign-icon').setAttribute('href', `#sign-${state}`);
    }
    for (const join of plan.querySelectorAll('[data-join]')) {
        join.toggleAttribute('data-hidden', !joins.includes(join.dataset.join));
    }

    document.querySelector('[data-queue-count]').textContent = groups.length === 0 ? 'ninguém na fila' : `${groups.length} na fila`;
    queue.replaceChildren(...groups.map(placeOf));
};

const settle = () => {
    plan.setAttribute('data-settling', '');
    setTimeout(() => plan.removeAttribute('data-settling'), 120);
};

clock.addEventListener('input', paint);
clock.addEventListener('change', settle);
clock.addEventListener('keydown', (event) => {
    const jump = { PageUp: STEPS_PER_HOUR, PageDown: -STEPS_PER_HOUR }[event.key];
    if (jump === undefined) {
        return;
    }
    event.preventDefault();
    clock.value = Number(clock.value) + jump;
    paint();
    settle();
});

const area = document.querySelector('.plan-scroll');
document.querySelector('.pan').addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (button !== null) {
        area.scrollBy({ left: button.dataset.x * area.clientWidth * 0.6, top: button.dataset.y * area.clientHeight * 0.6, behavior: 'smooth' });
    }
});
document.querySelector('.pan').hidden = false;

// No computador a porta é uma coluna sempre aberta; no celular, uma gaveta que começa fechada.
const isWide = matchMedia('(min-width: 1024px)');
const fitDoor = () => { door.open = isWide.matches; };
isWide.addEventListener('change', fitDoor);
fitDoor();

// Até a gravação chegar, a página mostra a planta das 21:10, que já veio no HTML.
steps = (await (await fetch('media/night.json')).json()).steps;
clock.hidden = false;
paint();
