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
