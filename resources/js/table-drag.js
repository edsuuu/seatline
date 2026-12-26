export default () => ({
    x: 0,
    y: 0,
    offset: null,

    init() {
        this.x = this.$wire.x;
        this.y = this.$wire.y;
    },

    get transform() {
        return `translate(${this.x} ${this.y})`;
    },

    grab(event) {
        const point = this.pointOf(event);
        this.offset = { x: point.x - this.x, y: point.y - this.y };
        event.currentTarget.setPointerCapture(event.pointerId);
    },

    drag(event) {
        if (this.offset === null) {
            return;
        }
        const point = this.pointOf(event);
        this.x = Math.round(point.x - this.offset.x);
        this.y = Math.round(point.y - this.offset.y);
    },

    drop() {
        if (this.offset === null) {
            return;
        }
        this.offset = null;
        this.save();
    },

    nudge(event) {
        const step = { ArrowLeft: [-10, 0], ArrowRight: [10, 0], ArrowUp: [0, -10], ArrowDown: [0, 10] }[event.key];
        if (step === undefined) {
            return;
        }
        event.preventDefault();
        this.x += step[0];
        this.y += step[1];
        this.save();
    },

    async save() {
        await this.$wire.move(this.x, this.y);
        this.x = this.$wire.x;
        this.y = this.$wire.y;
    },

    pointOf(event) {
        return new DOMPoint(event.clientX, event.clientY).matrixTransform(this.$root.getScreenCTM().inverse());
    },
});
