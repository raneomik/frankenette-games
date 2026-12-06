
document.addEventListener('DOMContentLoaded', () => {

	const mercureUrlHolder = document.querySelector('[data-mercure-url]') as null|HTMLElement;
	let mercureUrl = '';


	if (!mercureUrlHolder) {
		console.warn("Mercure URL not found in data-mercure-url attribute.");
		return;
	}

	mercureUrl = mercureUrlHolder.dataset.mercureUrl as string;

	const placeholders = document.querySelectorAll("[data-mercure]");
	let eventSource: EventSource | null = null;

	const open = () => {
		eventSource = new EventSource(mercureUrl, {
			withCredentials: true
		});

		eventSource.onmessage = event => {
			for (const placeholder of placeholders) {
				placeholder.innerHTML = event.data;
			}
		}

		eventSource.onerror = event => {
			console.warn("Mercure connection lost, reconnecting:", event); // EventSource retries by itself
		}
	};

	open();

	// an open stream keeps the page out of the back/forward cache: closed on the way out, reopened on the way back
	window.addEventListener('pagehide', () => eventSource?.close());
	window.addEventListener('pageshow', event => {
		if (event.persisted) {
			open();
		}
	});
});
