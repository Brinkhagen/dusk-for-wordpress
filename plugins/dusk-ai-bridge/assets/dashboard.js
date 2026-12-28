(() => {
	const button = document.querySelector('.dusk-dashboard .dusk-health');
	const status = document.getElementById('dusk-health-result');

	button?.addEventListener('click', async () => {
		button.disabled = true;
		try {
			const endpoint = new URL(button.dataset.url, window.location.href);
			if (endpoint.origin !== window.location.origin) {
				status.textContent = button.dataset.error;
				return;
			}
			const response = await fetch(endpoint, { mode: 'same-origin', credentials: 'same-origin', redirect: 'error', cache: 'no-store' });
			const result = response.ok ? await response.json() : null;
			status.textContent = result?.reachable
				? result.https && result.remote_enabled ? button.dataset.ready : button.dataset.paused
				: button.dataset.error;
		} catch {
			status.textContent = button.dataset.error;
		} finally {
			button.disabled = false;
		}
	});

	const copy = document.querySelector('.dusk-dashboard .dusk-copy');
	copy?.addEventListener('click', async () => {
		const endpoint = document.getElementById('dusk-endpoint');
		const copyStatus = document.querySelector('.dusk-copy-status');
		try {
			await navigator.clipboard.writeText(endpoint.value);
			copyStatus.textContent = wp.i18n.__('Endpoint copied.', 'dusk-ai-bridge');
		} catch {
			endpoint.select();
			copyStatus.textContent = wp.i18n.__('Select and copy the endpoint manually.', 'dusk-ai-bridge');
		}
	});

	const disconnect = document.querySelector('.dusk-dashboard .dusk-disconnect');
	disconnect?.addEventListener('click', (event) => {
		if (!window.confirm(disconnect.dataset.confirm)) {
			event.preventDefault();
		}
	});
})();
