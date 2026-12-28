(() => {
	const settings = window.duskConnectLive;
	if (!settings) {
		return;
	}
	const params = new URLSearchParams({
		action: 'dusk_connect_live_refresh',
		_ajax_nonce: settings.nonce,
		id: settings.id,
	});
	const poll = async () => {
		try {
			if (!document.hidden) {
				const response = await fetch(settings.endpoint, {
					method: 'POST',
					body: params,
					mode: 'same-origin',
					credentials: 'same-origin',
					redirect: 'error',
					cache: 'no-store',
				});
				if (response.status === 401 || response.status === 403) {
					return;
				}
				const data = response.ok ? await response.json() : null;
				if (data?.success && data.data.revision !== settings.revision) {
					window.location.reload();
					return;
				}
			}
		} catch {
			// A temporary connection failure does not interrupt the page.
		}
		window.setTimeout(poll, 12000);
	};
	window.setTimeout(poll, 12000);
})();
