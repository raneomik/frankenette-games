/**
 * The game boards carry form URLs relative to <base href> (GamePresenter::appLink): one Mercure broadcast reaches
 * players of both addresses (own domain, /games/ of the host site), each page resolves them on its side.
 * Naja reads the raw action/formaction attribute and resolves it against the page URL, ignoring <base>: pin them,
 * before Naja's own submit listener (capture phase), to the value the DOM resolved (the properties honour <base>).
 */
window.addEventListener('submit', (event: SubmitEvent) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    if (form.hasAttribute('action')) {
        form.setAttribute('action', form.action);
    }

    const {submitter} = event;
    if ((submitter instanceof HTMLButtonElement || submitter instanceof HTMLInputElement) && submitter.hasAttribute('formaction')) {
        submitter.setAttribute('formaction', submitter.formAction);
    }
}, {capture: true});
