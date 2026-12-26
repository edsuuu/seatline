import floorEditor from './floor-editor.js';
import nightClock from './night-clock.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('floorEditor', floorEditor);
    window.Alpine.data('nightClock', nightClock);
    window.Alpine.data('poster', () => ({ print: () => window.print() }));
});
