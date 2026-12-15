/**
 * <x-farkle-keep data-points="[…]" data-turn="400"> around the farkle dice: as dice are ticked, shows the turn total
 * ([data-total]), or [data-invalid] when a ticked die does not score, and enables the submit buttons only for a scoring
 * selection; Bank also needs data-min-bank (FarkleEngine::OpeningPoints until the score is opened), else [data-not-opened]. The points come from the server (one per selection, by bit mask): the rules are not duplicated here.
 * On my turn, each change is also POSTed to data-select-url: the others see the dice ticked live.
 * Rendered by Naja snippets and Mercure streams alike: connectedCallback runs for each new board.
 */
class XFarkleKeep extends HTMLElement {
    connectedCallback(): void {
        this.addEventListener('change', this.changed);
        this.update();
    }

    disconnectedCallback(): void {
        this.removeEventListener('change', this.changed);
    }

    private changed = (): void => {
        this.update();
        this.share();
    };

    /**
     * data-select-url (my turn only): the others see the dice I tick; fire and forget, the roll or the bank is what counts
     */
    private share(): void {
        const form = this.querySelector('form');
        if (this.dataset.selectUrl && form)
            fetch(this.dataset.selectUrl, {method: 'POST', body: new FormData(form)}).catch(() => {});
    }

    private update = (): void => {
        const points = JSON.parse(this.dataset.points ?? '[]') as (number | null)[];
        if (points.length === 0) // no dice on the table (first roll of a turn) or not my turn
            return;

        let mask = 0;
        this.querySelectorAll<HTMLInputElement>('input[name="keep[]"]:checked')
            .forEach((box) => mask |= 1 << Number(box.value));

        const kept = points[mask] ?? null;
        const total = Number(this.dataset.turn ?? 0) + (kept ?? 0);
        const bankable = mask !== 0 && kept !== null && total >= Number(this.dataset.minBank ?? 0);
        this.querySelectorAll('[data-total]').forEach((element) => element.textContent = String(total));
        this.querySelectorAll<HTMLElement>('[data-counter]').forEach((element) => element.hidden = kept === null);
        this.querySelectorAll<HTMLElement>('[data-invalid]').forEach((element) => element.hidden = kept !== null);
        this.querySelectorAll<HTMLElement>('[data-not-opened]').forEach((element) => element.hidden = kept === null || total >= Number(this.dataset.minBank ?? 0));
        this.querySelectorAll<HTMLButtonElement>('button[type="submit"]')
            .forEach((button) => button.disabled = mask === 0 || kept === null || (button.hasAttribute('formaction') && !bankable));
    };
}

customElements.define('x-farkle-keep', XFarkleKeep);
