import _ from './anime-client.js';
import { renderSearchResults } from './template-helpers.js';
import { getNestedProperty, hasNestedProperty } from './fns';

/**
 * Bind a throttled live search input to an API search endpoint
 *
 * @param {string} existsSelector
 * @param {string} inputSelector
 * @param {string} endpoint
 * @param {'anime'|'manga'} mediaType
 * @param {boolean} isCollection
 */
export function bindMediaSearch(existsSelector, inputSelector, endpoint, mediaType, isCollection = false) {
	if (! _.hasElement(existsSelector)) {
		return;
	}

	let prevRequest = null;

	_.on(inputSelector, 'input', _.throttle(250, (e) => {
		const query = String(e.target.value || '').trim();
		if (query === '') {
			return;
		}

		if (prevRequest !== null) {
			prevRequest.abort();
		}

		_.show('.cssload-loader');

		prevRequest = _.get(
			_.url(endpoint),
			{ query },
			(rawResults) => {
				_.hide('.cssload-loader');

				try {
					const searchResults = JSON.parse(rawResults);
					const listEl = _.$('#series-list')[0];
					if (listEl !== undefined) {
						listEl.innerHTML = renderSearchResults(mediaType, searchResults, isCollection);
					}
				} catch (_) {
					_.showMessage('error', `Failed to parse ${mediaType} search results`);
				}
			},
			(status) => {
				_.hide('.cssload-loader');
				// status === 0 can be triggered by aborting a superseded request
				if (status !== 0) {
					_.showMessage('error', `Failed to search ${mediaType} (HTTP ${status})`);
				}
			}
		);
	}));
}

/**
 * Send an increment POST request for an anime or manga list item
 *
 * @param {object} opts
 * @param {string} opts.endpoint
 * @param {Element} opts.parentSel
 * @param {Element} opts.countEl
 * @param {number} opts.completed
 * @param {number} opts.total
 * @param {string} opts.title
 */
export function submitMediaIncrement({ endpoint, parentSel, countEl, completed, total, title }) {
	const nextProgress = completed + 1;
	const data = {
		id: parentSel.dataset.kitsuId,
		anilist_id: parentSel.dataset.anilistId,
		mal_id: parentSel.dataset.malId,
		data: {
			progress: nextProgress,
		},
	};

	const displayMessage = (type, message) => {
		_.hide('#loading-shadow');
		_.showMessage(type, `${message} ${title}`);
		_.scrollToTop();
	};

	const showError = () => displayMessage('error', 'Failed to update');

	if (isNaN(completed) || completed === 0) {
		data.data.status = 'CURRENT';
	}

	if (! isNaN(completed) && nextProgress === total) {
		data.data.status = 'COMPLETED';
	}

	_.show('#loading-shadow');

	_.ajax(_.url(endpoint), {
		data,
		dataType: 'json',
		type: 'POST',
		success: (res) => {
			try {
				const resData = JSON.parse(res);

				const updatedProgress = getNestedProperty(resData, 'data.libraryEntry.update.libraryEntry.progress');
				if (hasNestedProperty(resData, 'error') || hasNestedProperty(resData, 'errors') || updatedProgress !== nextProgress) {
					showError();
					return;
				}

				if (getNestedProperty(resData, 'data.libraryEntry.update.libraryEntry.status') === 'COMPLETED') {
					_.hide(parentSel);
					displayMessage('success', 'Completed');
					return;
				}

				countEl.textContent = String(nextProgress);
				displayMessage('success', 'Updated');
			} catch (_) {
				showError();
			}
		},
		error: showError,
	});
}
