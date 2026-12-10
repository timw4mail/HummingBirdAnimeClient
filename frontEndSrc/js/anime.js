import _ from './anime-client.js';
import { bindMediaSearch, submitMediaIncrement } from './media-list.js';

// Anime list search
bindMediaSearch('.anime #search', '#search', '/anime/search', 'anime', false);

// Anime collection search
bindMediaSearch('#search-anime-collection', '#search-anime-collection', '/anime-collection/search', 'anime', true);

// Action to increment episode count
_.on('body.anime.list', 'click', '.plus-one', (e) => {
	const parentSel = _.closestParent(e.target, 'article');
	if (parentSel === null) {
		return;
	}

	const countEl = _.$('.completed_number', parentSel)[0];
	const totalEl = _.$('.total_number', parentSel)[0];
	const titleEl = _.$('.name a', parentSel)[0];
	if (countEl === undefined || totalEl === undefined || titleEl === undefined) {
		return;
	}

	submitMediaIncrement({
		endpoint: '/anime/increment',
		parentSel,
		countEl,
		completed: parseInt(countEl.textContent, 10) || 0,
		total: parseInt(totalEl.textContent, 10),
		title: titleEl.textContent,
	});
});
