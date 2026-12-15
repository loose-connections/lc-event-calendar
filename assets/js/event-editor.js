document.addEventListener('DOMContentLoaded', function () {
	// Tab switching for the unified "Event Details" meta box - same
	// data-lc-tab/data-lc-panel pattern as the Settings/Calendar Customizer
	// pages (class-admin-pages.php), scoped to .lc-event-editor so it can't
	// clash with anything else on the screen.
	var editor = document.querySelector('.lc-event-editor');

	if (editor) {
		var tabs = editor.querySelectorAll('.lc-customizer-tabs [data-lc-tab]');
		var panels = editor.querySelectorAll('[data-lc-panel]');

		function activate(tabId) {
			tabs.forEach(function (tab) {
				tab.classList.toggle('nav-tab-active', tab.getAttribute('data-lc-tab') === tabId);
			});
			panels.forEach(function (panel) {
				panel.hidden = panel.getAttribute('data-lc-panel') !== tabId;
			});
		}

		tabs.forEach(function (tab) {
			tab.addEventListener('click', function (e) {
				e.preventDefault();
				activate(tab.getAttribute('data-lc-tab'));
			});
		});

		if (tabs.length) {
			activate(tabs[0].getAttribute('data-lc-tab'));
		}
	}

	// Location tab: Online/Physical toggle - same show/hide pattern as the
	// Schedule tab's One-time/Recurring toggle. Online reveals its own
	// Meeting Link field (since 2.3.1), Physical its address/venue fields.
	var locationRadios = document.querySelectorAll('.lc-location-type-radio');
	var physicalFields = document.getElementById('lc-location-physical-fields');
	var onlineFields = document.getElementById('lc-location-online-fields');

	function updateLocationType() {
		var checked = document.querySelector('.lc-location-type-radio:checked');
		var isPhysical = !!checked && checked.value === 'physical';
		if (physicalFields) {
			physicalFields.hidden = !isPhysical;
		}
		if (onlineFields) {
			onlineFields.hidden = isPhysical;
		}
	}

	if (locationRadios.length) {
		updateLocationType();
		locationRadios.forEach(function (radio) {
			radio.addEventListener('change', updateLocationType);
		});
	}

	// Payment tab: Free/Pay Later/Online Payment. Free disables every
	// ticket type's Price input (so it can't be submitted non-zero -
	// class-tickets.php::zero_out_prices() is the server-side backstop for
	// this regardless), and Online Payment shows a warning if Stripe's
	// site-wide keys (Settings > Payment) aren't saved yet.
	var paymentModeRadios = document.querySelectorAll('.lc-payment-mode-radio');
	var onlineWarning = document.getElementById('lc-online-payment-warning');
	var ticketRowsContainer = document.querySelector('.lc-ticket-type-rows');

	function currentPaymentMode() {
		var checked = document.querySelector('.lc-payment-mode-radio:checked');
		return checked ? checked.value : 'pay_later';
	}

	function syncTicketPriceFields() {
		var isFree = 'free' === currentPaymentMode();
		document.querySelectorAll('input[name="lc_ticket_type_price[]"]').forEach(function (input) {
			if (isFree) {
				// Show 0.00 while disabled, not whatever was last typed, so an
				// old price can't sit there looking live - but remember it
				// first so switching back to Pay Later/Online restores it
				// rather than losing it.
				if (!input.hasAttribute('data-lc-original-price')) {
					input.setAttribute('data-lc-original-price', input.value);
				}
				input.value = '0.00';
			} else if (input.hasAttribute('data-lc-original-price')) {
				input.value = input.getAttribute('data-lc-original-price');
				input.removeAttribute('data-lc-original-price');
			}
			input.disabled = isFree;
		});
	}

	function updatePaymentMode() {
		syncTicketPriceFields();

		if (onlineWarning) {
			var isOnline = 'online' === currentPaymentMode();
			var stripeConfigured = '1' === onlineWarning.getAttribute('data-stripe-configured');
			onlineWarning.hidden = !(isOnline && !stripeConfigured);
		}
	}

	if (paymentModeRadios.length) {
		updatePaymentMode();
		paymentModeRadios.forEach(function (radio) {
			radio.addEventListener('change', updatePaymentMode);
		});
	}

	// A newly added ticket-type row (the "Add Ticket Type" button in
	// admin-meta-boxes.js) needs the same Free-disables-Price treatment as
	// the rows already on the page - a MutationObserver catches it
	// regardless of which script's click handler runs first.
	if (ticketRowsContainer && window.MutationObserver) {
		new MutationObserver(syncTicketPriceFields).observe(ticketRowsContainer, { childList: true });
	}

	// Gallery tab: images via the Media Library's own multi-select picker,
	// plus videos (since 2.3.1) added by pasting a YouTube link - both
	// simply appended in whichever order they're added (no reordering or
	// captions). lc-event-gallery-ids holds the whole gallery as a JSON
	// array of {type:'image', id} / {type:'video', url, video_id} items,
	// kept in sync with the thumbnail grid below it.
	var galleryAddButton = document.getElementById('lc-event-gallery-add');
	var galleryGrid = document.getElementById('lc-event-gallery-grid');
	var galleryIdsInput = document.getElementById('lc-event-gallery-ids');
	var galleryVideoUrlInput = document.getElementById('lc-event-gallery-video-url');
	var galleryAddVideoButton = document.getElementById('lc-event-gallery-add-video');

	function currentGalleryItems() {
		if (!galleryIdsInput || !galleryIdsInput.value) {
			return [];
		}
		try {
			var parsed = JSON.parse(galleryIdsInput.value);
			return Array.isArray(parsed) ? parsed : [];
		} catch (e) {
			return [];
		}
	}

	function setGalleryItems(items) {
		if (galleryIdsInput) {
			galleryIdsInput.value = JSON.stringify(items);
		}
	}

	function youtubeIdFromUrl(url) {
		var match = (url || '').match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{6,})/);
		return match ? match[1] : '';
	}

	function makeGalleryRemoveButton(label) {
		var remove = document.createElement('button');
		remove.type = 'button';
		remove.className = 'lc-event-gallery-remove';
		remove.setAttribute('aria-label', label);
		remove.innerHTML = '&times;';
		return remove;
	}

	function addGalleryImageItem(id, url) {
		if (!galleryGrid) {
			return;
		}
		var item = document.createElement('div');
		item.className = 'lc-event-gallery-item';
		item.setAttribute('data-type', 'image');
		item.setAttribute('data-id', id);

		var img = document.createElement('img');
		img.src = url;
		img.alt = '';
		item.appendChild(img);
		item.appendChild(makeGalleryRemoveButton('Remove image'));

		galleryGrid.appendChild(item);
	}

	function addGalleryVideoItem(url, videoId) {
		if (!galleryGrid) {
			return;
		}
		var item = document.createElement('div');
		item.className = 'lc-event-gallery-item lc-event-gallery-item--video';
		item.setAttribute('data-type', 'video');
		item.setAttribute('data-url', url);

		if (videoId) {
			var img = document.createElement('img');
			img.src = 'https://img.youtube.com/vi/' + videoId + '/mqdefault.jpg';
			img.alt = '';
			item.appendChild(img);
		}

		var play = document.createElement('span');
		play.className = 'lc-event-gallery-play';
		play.setAttribute('aria-hidden', 'true');
		play.textContent = '▶';
		item.appendChild(play);
		item.appendChild(makeGalleryRemoveButton('Remove video'));

		galleryGrid.appendChild(item);
	}

	if (galleryAddButton && galleryGrid && galleryIdsInput && window.wp && wp.media) {
		var frame = null;

		galleryAddButton.addEventListener('click', function (event) {
			event.preventDefault();

			if (!frame) {
				frame = wp.media({
					title: 'Add Images',
					button: { text: 'Add to Gallery' },
					multiple: true,
					library: { type: 'image' }
				});

				frame.on('select', function () {
					var selection = frame.state().get('selection');
					var items = currentGalleryItems();

					selection.each(function (attachment) {
						var data = attachment.toJSON();

						var alreadyAdded = items.some(function (existing) {
							return 'image' === existing.type && existing.id === data.id;
						});
						if (alreadyAdded) {
							return;
						}

						var thumbUrl = (data.sizes && data.sizes.thumbnail) ? data.sizes.thumbnail.url : data.url;

						items.push({ type: 'image', id: data.id });
						addGalleryImageItem(data.id, thumbUrl);
					});

					setGalleryItems(items);
				});
			}

			frame.open();
		});
	}

	if (galleryAddVideoButton && galleryVideoUrlInput && galleryGrid && galleryIdsInput) {
		galleryAddVideoButton.addEventListener('click', function (event) {
			event.preventDefault();

			var url = galleryVideoUrlInput.value.trim();
			if (!url) {
				return;
			}

			var videoId = youtubeIdFromUrl(url);
			var items = currentGalleryItems();
			items.push({ type: 'video', url: url, video_id: videoId });
			setGalleryItems(items);
			addGalleryVideoItem(url, videoId);
			galleryVideoUrlInput.value = '';
		});
	}

	if (galleryGrid && galleryIdsInput) {
		galleryGrid.addEventListener('click', function (event) {
			if (!event.target || !event.target.classList.contains('lc-event-gallery-remove')) {
				return;
			}

			var item = event.target.closest('.lc-event-gallery-item');
			if (!item) {
				return;
			}

			var items = currentGalleryItems();

			if ('video' === item.getAttribute('data-type')) {
				var removedUrl = item.getAttribute('data-url');
				items = items.filter(function (existing) {
					return !('video' === existing.type && existing.url === removedUrl);
				});
			} else {
				var removedId = parseInt(item.getAttribute('data-id'), 10);
				items = items.filter(function (existing) {
					return !('image' === existing.type && existing.id === removedId);
				});
			}

			setGalleryItems(items);
			item.remove();
		});
	}

	// Organizer tab: a single-image picker (since 2.3.1) - same wp.media()
	// approach as the Gallery tab above, but multiple:false and its own
	// hidden attachment-id field rather than a JSON list.
	var organizerImageButton = document.getElementById('lc-event-organizer-image-button');
	var organizerImageIdInput = document.getElementById('lc-event-organizer-image-id');
	var organizerImagePreview = document.getElementById('lc-event-organizer-image-preview');

	if (organizerImageButton && organizerImageIdInput && organizerImagePreview && window.wp && wp.media) {
		var organizerFrame = null;

		organizerImageButton.addEventListener('click', function (event) {
			event.preventDefault();

			if (!organizerFrame) {
				organizerFrame = wp.media({
					title: 'Choose Photo',
					button: { text: 'Use This Photo' },
					multiple: false,
					library: { type: 'image' }
				});

				organizerFrame.on('select', function () {
					var attachment = organizerFrame.state().get('selection').first().toJSON();
					var thumbUrl = (attachment.sizes && attachment.sizes.thumbnail) ? attachment.sizes.thumbnail.url : attachment.url;

					organizerImageIdInput.value = attachment.id;
					organizerImagePreview.innerHTML = '';

					var img = document.createElement('img');
					img.src = thumbUrl;
					img.alt = '';
					organizerImagePreview.appendChild(img);

					var remove = document.createElement('button');
					remove.type = 'button';
					remove.className = 'lc-event-organizer-image-remove';
					remove.setAttribute('aria-label', 'Remove photo');
					remove.innerHTML = '&times;';
					organizerImagePreview.appendChild(remove);

					organizerImagePreview.hidden = false;
				});
			}

			organizerFrame.open();
		});

		organizerImagePreview.addEventListener('click', function (event) {
			if (event.target && event.target.classList.contains('lc-event-organizer-image-remove')) {
				organizerImageIdInput.value = '';
				organizerImagePreview.innerHTML = '';
				organizerImagePreview.hidden = true;
			}
		});
	}
});
