const SLOT_SECONDS = 900;
const STEPS_PER_HOUR = 6;

const DIRECTIONS = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };

const centerOf = (element) => {
    const box = element.getBoundingClientRect();

    return [box.x + box.width / 2, box.y + box.height / 2];
};

// O servidor desenha o salão de agora. Em outra hora do relógio, a planta é repintada aqui, com os quartos que vieram
// em data-holds; cada atualização da tela traz o agora de volta, e a hora escolhida é pintada de novo por cima.
export default () => ({
    minutes: null,

    init() {
        window.Livewire.hook('morphed', ({ component }) => {
            if (component.id === this.$wire.$id) {
                this.paint();
            }
        });
    },

    slide() {
        const clock = this.$refs.clock;
        this.minutes = clock.dataset.isOpen === 'yes' && clock.value === clock.dataset.now ? null : Number(clock.value);
        this.paint();
    },

    settle() {
        const plan = this.$refs.plan;
        if (plan === undefined) {
            return;
        }
        plan.setAttribute('data-settling', '');
        setTimeout(() => plan.removeAttribute('data-settling'), 120);
    },

    turn(event) {
        const steps = { PageUp: STEPS_PER_HOUR, PageDown: -STEPS_PER_HOUR }[event.key];
        if (steps === undefined) {
            return;
        }
        event.preventDefault();
        steps > 0 ? this.$refs.clock.stepUp(steps) : this.$refs.clock.stepDown(-steps);
        this.slide();
        this.settle();
    },

    returnToNow() {
        this.minutes = null;
        this.paint();
        this.settle();
        this.$refs.clock.focus();
    },

    paint() {
        const { clock, clockLabel, clockReturn } = this.$refs;
        if (clock === undefined) {
            return;
        }

        const isLive = this.minutes === null;
        const [label, words] = isLive ? [clockLabel.dataset.live, clockLabel.dataset.live] : JSON.parse(clock.dataset.steps)[this.minutes / Number(clock.step)];
        clock.value = isLive ? clock.dataset.now : this.minutes;
        clock.setAttribute('aria-valuetext', words);
        clockLabel.textContent = label;
        clockReturn.hidden = isLive;

        const slot = Math.floor((Number(clock.dataset.opens) + (this.minutes ?? 0) * 60) / SLOT_SECONDS);
        const shown = {};
        for (const table of this.$root.querySelectorAll('[data-holds]')) {
            const view = isLive ? this.liveView(table) : this.viewAt(table, slot);
            shown[table.dataset.tableId] = view.reservationId;
            table.dataset.state = view.state;
            table.setAttribute('aria-label', `${table.dataset.name}, ${view.words}`);
            table.querySelector('.sign').textContent = view.sign;
            table.querySelector('.sign-icon').setAttribute('href', `#sign-${view.state}`);
        }

        for (const join of this.$root.querySelectorAll('.join')) {
            const { reservationId, from, to, live } = join.dataset;
            const isVisible = isLive ? live === 'yes' : shown[from] === Number(reservationId) && shown[to] === Number(reservationId);
            join.toggleAttribute('data-hidden', !isVisible);
        }
    },

    liveView(table) {
        return { state: table.dataset.liveState, sign: table.dataset.liveSign, words: table.dataset.liveWords, reservationId: null };
    },

    // A mesma regra de ShiftBoardService::board() para um quarto que não é o de agora.
    viewAt(table, slot) {
        const holds = JSON.parse(table.dataset.holds);
        const current = holds.find(([from, until]) => from <= slot && slot < until);
        if (current !== undefined) {
            return { state: 'seated', sign: 'ocupada', words: `ocupada, reserva das ${current[4]}, ${table.dataset.seats}`, reservationId: current[2] };
        }
        if (table.dataset.outOfUse === 'yes') {
            return { state: 'out_of_use', sign: 'fora', words: `fora de uso, ${table.dataset.seats}`, reservationId: null };
        }
        const next = holds.find(([from, , , isAhead]) => from > slot && isAhead);

        return next === undefined
            ? { state: 'free', sign: 'livre', words: `livre, ${table.dataset.seats}`, reservationId: null }
            : { state: 'reserved', sign: next[4], words: `${next[4]}, reservada, ${table.dataset.seats}`, reservationId: next[2] };
    },

    async open(event) {
        const table = event.target.closest('[data-table-id]');
        if (table === null) {
            return;
        }
        await this.$wire.select(Number(table.dataset.tableId));
        document.getElementById('table-card')?.focus();
    },

    async close() {
        // O botão que chama sai da página com a ficha, e com ele o $root: a referência é guardada antes.
        const tableId = this.$wire.tableId;
        const root = this.$root;
        await this.$wire.close();
        root.querySelector(`[data-table-id="${tableId}"]`)?.focus();
    },

    walk(event) {
        const table = event.target.closest('[data-table-id]');
        if (table === null) {
            return;
        }
        if (['Enter', ' '].includes(event.key)) {
            event.preventDefault();
            this.open(event);

            return;
        }

        const direction = DIRECTIONS[event.key];
        if (direction === undefined) {
            return;
        }
        event.preventDefault();
        this.nearest(table, direction)?.focus();
    },

    // A mesa mais perto naquela direção; desvio para o lado pesa o dobro.
    nearest(table, [x, y]) {
        const [fromX, fromY] = centerOf(table);
        let best = null;
        let shortest = Infinity;
        for (const other of this.$root.querySelectorAll('[data-table-id]')) {
            const [toX, toY] = centerOf(other);
            const ahead = (toX - fromX) * x + (toY - fromY) * y;
            const aside = Math.abs((toX - fromX) * y) + Math.abs((toY - fromY) * x);
            if (ahead > 1 && ahead + 2 * aside < shortest) {
                shortest = ahead + 2 * aside;
                best = other;
            }
        }

        return best;
    },

    pan(event) {
        const { x, y } = event.currentTarget.dataset;
        const area = this.$root.querySelector('[data-plan-scroll]');
        area.scrollBy({ left: Number(x) * area.clientWidth * 0.6, top: Number(y) * area.clientHeight * 0.6, behavior: 'smooth' });
    },
});
