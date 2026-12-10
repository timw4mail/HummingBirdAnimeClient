import _ from './anime-client.js';
import { bindMediaSearch, submitMediaIncrement } from './media-list.js';

bindMediaSearch('.manga #search', '#search', '/manga/search', 'manga', false);

/**
 * Javascript for editing manga, if logged in
 */
_.on('.manga.list', 'click', '.edit-buttons button', (e) => {
	const thisSel = e.target;
	const parentSel = _.closestParent(thisSel, 'article');
	if (parentSel === null) {
		return;
	}

	const type = thisSel.classList.contains('plus-one-chapter') ? 'chapter' : 'volume';
	const countEl = _.$(`.${type}s_read`, parentSel)[0];
	const totalEl = _.$(`.${type}_count`, parentSel)[0];
	const titleEl = _.$('.name', parentSel)[0];
	if (countEl === undefined || totalEl === undefined || titleEl === undefined) {
		return;
	}

	submitMediaIncrement({
		endpoint: '/manga/increment',
		parentSel,
		countEl,
		completed: parseInt(countEl.textContent, 10) || 0,
		total: parseInt(totalEl.textContent, 10),
		title: titleEl.textContent,
	});
});
