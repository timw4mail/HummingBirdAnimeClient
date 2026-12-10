import _ from './anime-client.js';

(() => {
	let hidden = null;
	let visibilityChange = null;

	if (typeof document.hidden !== "undefined") {
		hidden = "hidden";
		visibilityChange = "visibilitychange";
	} else if (typeof document.msHidden !== "undefined") {
		hidden = "msHidden";
		visibilityChange = "msvisibilitychange";
	} else if (typeof document.webkitHidden !== "undefined") {
		hidden = "webkitHidden";
		visibilityChange = "webkitvisibilitychange";
	}

	let wasAuthenticated = null;

	function handleVisibilityChange() {
		// Check the user's session to see if they are currently logged-in
		// when the page becomes visible
		if ( ! document[hidden]) {
			_.get('/heartbeat', (beat) => {
				try {
					const status = JSON.parse(beat);

					if (wasAuthenticated === null) {
						wasAuthenticated = status.hasAuth === true;
						return;
					}

					// Only reload if an authenticated session expired
					if (wasAuthenticated && status.hasAuth !== true) {
						document.removeEventListener(visibilityChange, handleVisibilityChange, false);
						location.reload();
					}
				} catch (_) {
					// Ignore malformed heartbeat responses
				}
			});
		}
	}

	if (hidden === null) {
		console.info('Page visibility API not supported, JS session check will not work');
	} else {
		document.addEventListener(visibilityChange, handleVisibilityChange, false);
	}
})();