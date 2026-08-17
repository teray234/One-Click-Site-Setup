(function () {
	'use strict';

	var form = document.getElementById('ocss-setup-form');
	if (!form) {
		return;
	}

	form.addEventListener('submit', function (event) {
		var checkbox = document.getElementById('ocss-confirm');
		if (!checkbox || !checkbox.checked) {
			event.preventDefault();
			return;
		}

		var confirmed = window.confirm(
			'This permanently deletes all posts, pages, comments, and other plugins. Continue?'
		);

		if (!confirmed) {
			event.preventDefault();
			return;
		}

		var button = form.querySelector('button[type="submit"], input[type="submit"]');
		if (button) {
			button.disabled = true;
		}
	});
})();
