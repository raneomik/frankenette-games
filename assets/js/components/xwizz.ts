/**
 * <x-wizz>, appended by the nudged stream: the page shakes (.wizz, wizz.scss), the phone vibrates where it can
 */
class XWizz extends HTMLElement {
    connectedCallback(): void {
        navigator.vibrate?.([120, 60, 120]);
        if (initialUpgrade || matchMedia('(prefers-reduced-motion: reduce)').matches)
            return;

        const body = document.body;
        body.classList.remove('wizz');
        void body.offsetWidth; // restarts the animation for a second wizz in a row
        body.classList.add('wizz');
        body.addEventListener('animationend', () => body.classList.remove('wizz'), {once: true});
    }
}

// already in the initial HTML (page reload): an old wizz, no shake
let initialUpgrade = true;
customElements.define('x-wizz', XWizz);
initialUpgrade = false;
