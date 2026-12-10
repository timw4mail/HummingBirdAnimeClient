import _ from './anime-client.js';

// Click on hidden MAL checkbox so
// that MAL id is passed
_.on('main', 'change', '.big-check', (e) => {
	const id = e.target.id;
	const malEl = document.getElementById(`mal_${id}`);
	const anilistEl = document.getElementById(`anilist_${id}`);
	if (malEl !== null) {
		malEl.checked = true;
	}
	if (anilistEl !== null) {
		anilistEl.checked = true;
	}
});

/**
 * On search results with an existing library entry, this shows that fact, with an edit link for the existing
 * library entry
 *
 * @param {'anime'|'manga'} type
 * @param {Object} item
 * @param isCollection
 * @returns {String}
 */
function renderEditLink (type, item, isCollection = false) {
	if (isCollection || item.libraryEntry === null) {
		return '';
	}

	const safeType = _.escapeHtml(type);
	const safeEntryId = encodeURIComponent(String(item.libraryEntry.id ?? ''));
	const safeEntryStatus = encodeURIComponent(String(item.libraryEntry.status ?? ''));

	return `
		<div class="row">
			<span class="edit"><big>[ Already in List ]</big></span>
		</div>
		<div class="row">
			<span class="edit">
				<a class="bracketed" href="/${safeType}/edit/${safeEntryId}/${safeEntryStatus}">Edit</a>
			</span>
		</div>
		<div class="row"><span class="edit">&nbsp;</span></div>
	`;
}

/**
 * Show the search results for a media item
 *
 * @param {'anime'|'manga'} type
 * @param {Object} data
 * @param {boolean} isCollection
 * @returns {String}
 */
export function renderSearchResults (type, data, isCollection = false) {
	const safeType = _.escapeHtml(type);
	return data.map(item => {
		const titles = (Array.isArray(item.titles) ? item.titles : [])
			.map(t => _.escapeHtml(t))
			.join('<br />');
		let disabled = item.libraryEntry !== null ? 'disabled' : '';
		const editLink = renderEditLink(type, item, isCollection);

		if (isCollection) {
			disabled = '';
		}

		const safeSlug = _.escapeHtml(item.slug);
		const safeId = _.escapeHtml(item.id);
		const safeMalId = _.escapeHtml(item.mal_id ?? '');
		const safeAnilistId = _.escapeHtml(item.anilist_id ?? '');
		const safeCover = _.escapeHtml(item.coverImage);
		const safeTitle = _.escapeHtml(item.canonicalTitle);

		return `
			<article class="media search ${disabled}">
				<div class="name">
					<input type="radio" class="mal-check" id="anilist_${safeSlug}" name="anilist_id" value="${safeAnilistId}" ${disabled} />
					<input type="radio" class="mal-check" id="mal_${safeSlug}" name="mal_id" value="${safeMalId}" ${disabled} />
					<input type="radio" class="big-check" id="${safeSlug}" name="id" value="${safeId}" ${disabled} />
					<label for="${safeSlug}">
						<img src="${safeCover}" alt="" width="220" />
						<span class="name">
							${safeTitle}<br />
							<small>${titles}</small>
						</span>
					</label>
				</div>
				<div class="table">
					${editLink}
					<div class="row">
						<span class="edit">
							<a class="bracketed" href="/${safeType}/details/${encodeURIComponent(String(item.slug ?? ''))}">Info Page</a>
						</span>
					</div>
				</div>
			</article>
		`;
	}).join('');
}