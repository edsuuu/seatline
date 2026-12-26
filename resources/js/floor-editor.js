const STEP = 10;
const SAVE_DELAY = 300;

const DIRECTIONS = { ArrowLeft: [-STEP, 0], ArrowRight: [STEP, 0], ArrowUp: [0, -STEP], ArrowDown: [0, STEP] };

const placeOf = (piece) => piece.getAttribute('transform').match(/-?[\d.]+/g).map(Number);

// Arrasta mesas e elementos com mouse, dedo ou setas. Aqui só muda o atributo transform; quem grava, arredonda e
// limita a posição é o servidor.
export default () => ({
    held: null,
    timers: new Map(),

    // O Safari pode ignorar touch-action dentro do SVG; sem isto, o dedo rolaria a planta em vez de levar a peça.
    hold(event) {
        if (event.target.closest('.movable') !== null) {
            event.preventDefault();
        }
    },

    grab(event) {
        const piece = event.target.closest('.movable');
        if (piece === null || event.button > 0) {
            return;
        }
        const point = this.pointOf(event);
        const [x, y] = placeOf(piece);
        this.held = { piece, x: point.x - x, y: point.y - y, startX: event.clientX, startY: event.clientY, isMoving: false };
        piece.setPointerCapture(event.pointerId);
    },

    drag(event) {
        if (this.held === null) {
            return;
        }
        if (Math.hypot(event.clientX - this.held.startX, event.clientY - this.held.startY) > 4) {
            this.held.isMoving = true;
        }
        if (this.held.isMoving) {
            const point = this.pointOf(event);
            this.place(this.held.piece, point.x - this.held.x, point.y - this.held.y);
        }
    },

    drop() {
        if (this.held === null) {
            return;
        }
        const { piece, isMoving } = this.held;
        this.held = null;
        isMoving ? this.save(piece) : this.choose(piece);
    },

    press(event) {
        const piece = event.target.closest('.movable');
        if (piece === null) {
            return;
        }
        if (['Enter', ' '].includes(event.key)) {
            event.preventDefault();
            this.choose(piece);

            return;
        }

        const direction = DIRECTIONS[event.key];
        if (direction === undefined) {
            return;
        }
        event.preventDefault();
        const [x, y] = placeOf(piece);
        this.place(piece, x + direction[0], y + direction[1]);
        clearTimeout(this.timers.get(piece));
        this.timers.set(piece, setTimeout(() => this.save(piece), SAVE_DELAY));
    },

    place(piece, x, y) {
        const snap = (value) => Math.max(0, Math.round(value / STEP) * STEP);
        piece.setAttribute('transform', `translate(${snap(x)} ${snap(y)})`);
    },

    choose(piece) {
        const { tableId, fixtureIndex } = piece.dataset;

        return tableId === undefined ? this.$wire.selectFixture(Number(fixtureIndex)) : this.$wire.select(Number(tableId));
    },

    save(piece) {
        const { tableId, fixtureIndex } = piece.dataset;
        const [x, y] = placeOf(piece);

        return tableId === undefined ? this.$wire.moveFixture(Number(fixtureIndex), x, y) : this.$wire.moveTable(Number(tableId), x, y);
    },

    pointOf(event) {
        return new DOMPoint(event.clientX, event.clientY).matrixTransform(this.$refs.plan.getScreenCTM().inverse());
    },
});
