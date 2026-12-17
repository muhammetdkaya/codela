/* Mağazam: WordPress media picker for product images and the logo. */
(function () {
	if (!window.wp || !wp.media) { return; }
	document.querySelectorAll('[data-cdl-media]').forEach(function (box) {
		var input = box.querySelector('input[type="hidden"]');
		var thumbs = box.querySelector('.cdl-store__thumbs');
		var multiple = box.getAttribute('data-cdl-media') === 'multiple';
		var frame = null;
		box.querySelector('[data-cdl-media-pick]').addEventListener('click', function (event) {
			event.preventDefault();
			if (!frame) {
				frame = wp.media({ title: box.getAttribute('data-title'), library: { type: 'image' }, multiple: multiple, button: { text: box.getAttribute('data-button') } });
				frame.on('select', function () {
					var items = frame.state().get('selection').toJSON();
					input.value = items.map(function (item) { return item.id; }).join(',');
					thumbs.textContent = '';
					items.forEach(function (item) {
						var img = document.createElement('img');
						img.src = item.sizes && item.sizes.thumbnail ? item.sizes.thumbnail.url : item.url;
						img.alt = '';
						thumbs.appendChild(img);
					});
				});
			}
			frame.open();
		});
		box.querySelector('[data-cdl-media-clear]').addEventListener('click', function (event) {
			event.preventDefault();
			input.value = '';
			thumbs.textContent = '';
		});
	});
})();
