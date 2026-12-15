import confetti from 'canvas-confetti';

const fire = confetti.create(undefined, {resize: true, useWorker: false});

class XConfetti extends HTMLElement {
    connectedCallback(): void {
        if (initialUpgrade || matchMedia('(prefers-reduced-motion: reduce)').matches)
            return;

        const emoji = this.getAttribute('emoji');
        const shapes = emoji ? [confetti.shapeFromText({text: emoji, scalar: 2})] : undefined;

        fire({
            particleCount: Number(this.getAttribute('count') ?? 60),
            spread: Number(this.getAttribute('spread') ?? 80),
            origin: {y: 0.6},
            scalar: 2,
            ...(shapes && {shapes}),
        });
    }
}

// <x-confetti> already in the initial HTML (page reload) are upgraded during define(): ignore them,
// only those inserted later (Naja snippet, Mercure stream) celebrate a round that just ended
let initialUpgrade = true;
customElements.define('x-confetti', XConfetti);
initialUpgrade = false;

// December: a light, endless snowfall on every page, one flake at a time, fading as it falls
if (new Date().getMonth() === 11 && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const flake = confetti.shapeFromText({text: '❄️', scalar: 1});
    // hidden tab: the animation is paused, the flakes would pile up and fall all at once on return
    setInterval(() => document.hidden || fire({
        particleCount: 1,
        startVelocity: 0,
        ticks: 400,
        gravity: 0.4 + Math.random() * 0.2,
        drift: Math.random() * 0.8 - 0.4,
        origin: {x: Math.random(), y: -0.05},
        shapes: [flake],
        scalar: 0.6 + Math.random() * 0.6,
        flat: true,
    }), 500);
}
