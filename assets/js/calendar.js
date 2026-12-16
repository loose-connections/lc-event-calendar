document.addEventListener('DOMContentLoaded', function () {
	var calendarEl = document.getElementById('lc-calendar');
	if (!calendarEl) {
		return;
	}

	var settings = window.lcEventCalendar || {};
	var restUrl = settings.restUrl || '/wp-json/lc/v1/events';
	var accentColor = settings.accentColor || '#F97316';
	var showImage = settings.showImage !== false;
	var showHoverDate = settings.showHoverDate !== false;
	var excerptLines = settings.excerptLines || 3;
	var dateStyle = settings.dateStyle || 'd_month_y';
	var timeStyle = settings.timeStyle || '12h';

	function hexToRgba(hex, alpha) {
		var parsed = hex.replace('#', '');
		if (parsed.length === 3) {
			parsed = parsed.split('').map(function (c) { return c + c; }).join('');
		}
		var r = parseInt(parsed.substring(0, 2), 16);
		var g = parseInt(parsed.substring(2, 4), 16);
		var b = parseInt(parsed.substring(4, 6), 16);
		return 'rgba(' + r + ', ' + g + ', ' + b + ', ' + alpha + ')';
	}

	var WEEKDAY_LABELS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
	var MONTH_LABELS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

	function pad2(n) {
		return n < 10 ? '0' + n : '' + n;
	}

	function ordinalSuffix(day) {
		if (day % 10 === 1 && day !== 11) { return 'st'; }
		if (day % 10 === 2 && day !== 12) { return 'nd'; }
		if (day % 10 === 3 && day !== 13) { return 'rd'; }
		return 'th';
	}

	// Mirrors the date styles offered on the Calendar Customizer's Date &
	// Time tab (see class-calendar-customizer.php's DATE_STYLES) - month
	// stays abbreviated here to keep the tooltip compact, everything else
	// follows the site's chosen style, year included.
	function formatTooltipDate(date) {
		var weekday = WEEKDAY_LABELS[date.getDay()];
		var day = date.getDate();
		var month = MONTH_LABELS[date.getMonth()];
		var monthNum = pad2(date.getMonth() + 1);
		var dayNum = pad2(day);
		var year = date.getFullYear();

		switch (dateStyle) {
			case 'd_month_y_ord':
				return weekday + ' ' + day + ordinalSuffix(day) + ' ' + month + ' ' + year;
			case 'month_d_y':
				return weekday + ' ' + month + ' ' + day + ', ' + year;
			case 'dmy_slash':
				return weekday + ' ' + dayNum + '/' + monthNum + '/' + year;
			case 'mdy_slash':
				return weekday + ' ' + monthNum + '/' + dayNum + '/' + year;
			case 'ymd_dash':
				return weekday + ' ' + year + '-' + monthNum + '-' + dayNum;
			case 'short_month':
			case 'd_month_y':
			default:
				return weekday + ' ' + day + ' ' + month + ' ' + year;
		}
	}

	// Mirrors the time styles on the same tab (TIME_STYLES).
	function formatTooltipTime(date) {
		var hours = date.getHours();
		var minutes = date.getMinutes();
		var displayMinutes = pad2(minutes);

		if (timeStyle === '24h') {
			return pad2(hours) + ':' + displayMinutes;
		}

		var period = hours >= 12 ? 'PM' : 'AM';
		var displayHours = hours % 12;
		if (displayHours === 0) {
			displayHours = 12;
		}

		if (timeStyle === '12h_space') {
			return displayHours + ':' + displayMinutes + ' ' + period;
		}
		return displayHours + ':' + displayMinutes + period;
	}

	function formatTooltipDateTime(event) {
		if (!event.start) {
			return '';
		}
		if (event.extendedProps.showTime === false) {
			return formatTooltipDate(event.start);
		}
		var label = formatTooltipDate(event.start) + ', ' + formatTooltipTime(event.start);
		if (event.end) {
			label += ' - ' + formatTooltipTime(event.end);
		}
		return label;
	}

	// Small "View / Edit" choice popup, shown next to the click every
	// time an event is clicked, rather than navigating straight away.
	function closeChoicePopup() {
		var existing = document.querySelector('.lc-event-choice-popup');
		if (existing) {
			existing.remove();
		}
		document.removeEventListener('click', onDocClickCloseChoice, true);
		document.removeEventListener('keydown', onKeydownCloseChoice, true);
	}

	function onDocClickCloseChoice(e) {
		var popup = document.querySelector('.lc-event-choice-popup');
		if (popup && !popup.contains(e.target)) {
			closeChoicePopup();
		}
	}

	function onKeydownCloseChoice(e) {
		if (e.key === 'Escape') {
			closeChoicePopup();
		}
	}

	function showEventChoicePopup(event, jsEvent) {
		closeChoicePopup();

		var viewUrl = event.url;
		var editUrl = event.extendedProps.editUrl;

		if (!viewUrl && !editUrl) {
			return;
		}

		var popup = document.createElement('div');
		popup.className = 'lc-event-choice-popup';

		var titleEl = document.createElement('div');
		titleEl.className = 'lc-event-choice-title';
		titleEl.textContent = event.title;
		popup.appendChild(titleEl);

		if (viewUrl) {
			var viewBtn = document.createElement('a');
			viewBtn.href = viewUrl;
			viewBtn.className = 'lc-event-choice-btn';
			viewBtn.textContent = event.extendedProps.hasPage === false ? 'Find out more' : 'View event page';
			popup.appendChild(viewBtn);
		}

		if (editUrl) {
			var editBtn = document.createElement('a');
			editBtn.href = editUrl;
			editBtn.className = 'lc-event-choice-btn lc-event-choice-btn--edit';
			editBtn.textContent = 'Edit event';
			popup.appendChild(editBtn);
		}

		document.body.appendChild(popup);

		var top = jsEvent.pageY + 10;
		var left = jsEvent.pageX + 10;
		var maxLeft = window.scrollX + document.documentElement.clientWidth - popup.offsetWidth - 12;
		var maxTop = window.scrollY + document.documentElement.clientHeight - popup.offsetHeight - 12;

		if (left > maxLeft) {
			left = Math.max(maxLeft, window.scrollX + 12);
		}
		if (top > maxTop) {
			top = Math.max(maxTop, window.scrollY + 12);
		}

		popup.style.top = top + 'px';
		popup.style.left = left + 'px';

		// Deferred so the click that opened the popup doesn't immediately
		// close it again via the document listener below.
		setTimeout(function () {
			document.addEventListener('click', onDocClickCloseChoice, true);
			document.addEventListener('keydown', onKeydownCloseChoice, true);
		}, 0);
	}

	fetch(restUrl)
		.then(function (response) { return response.json(); })
		.then(function (events) {
			var coloured = events.map(function (e) {
				e.backgroundColor = e.color || accentColor;
				e.borderColor = e.backgroundColor;
				return e;
			});

			var calendar = new FullCalendar.Calendar(calendarEl, {
				initialView: 'dayGridMonth',
				firstDay: 1,
				height: 'auto',
				contentHeight: 'auto',
				events: coloured,
				displayEventTime: false,
				eventDisplay: 'block',
				headerToolbar: {
					left: 'prev,next today',
					center: 'title',
					right: 'dayGridMonth,listMonth'
				},
				buttonText: {
					today: 'Today',
					month: 'Calendar',
					list: 'List'
				},
				eventClick: function (info) {
					info.jsEvent.preventDefault();
					showEventChoicePopup(info.event, info.jsEvent);
				},
				eventDidMount: function (info) {
					var tooltip = null;

					info.el.addEventListener('mouseenter', function () {
						tooltip = document.createElement('div');
						tooltip.className = 'lc-event-tooltip';
						tooltip.style.background = hexToRgba(info.event.backgroundColor || accentColor, 0.85);

						var imageUrl = info.event.extendedProps.image;
						if (showImage && imageUrl) {
							var imgEl = document.createElement('img');
							imgEl.src = imageUrl;
							imgEl.alt = '';
							tooltip.appendChild(imgEl);
						}

						var titleEl = document.createElement('strong');
						titleEl.textContent = info.event.title;
						tooltip.appendChild(titleEl);

						if (showHoverDate) {
							var dateTimeLabel = formatTooltipDateTime(info.event);
							if (dateTimeLabel) {
								var dateTimeEl = document.createElement('span');
								dateTimeEl.className = 'lc-tooltip-datetime';
								dateTimeEl.textContent = dateTimeLabel;
								tooltip.appendChild(dateTimeEl);
							}
						}

						var desc = info.event.extendedProps.description;
						if (desc) {
							var descEl = document.createElement('p');
							descEl.style.webkitLineClamp = String(excerptLines);
							descEl.textContent = desc;
							tooltip.appendChild(descEl);
						}

						document.body.appendChild(tooltip);

						var rect = info.el.getBoundingClientRect();
						var top = rect.top + window.scrollY - tooltip.offsetHeight - 8;
						var left = rect.left + window.scrollX;

						if (top < window.scrollY + 4) {
							top = rect.bottom + window.scrollY + 8;
						}

						var maxLeft = window.scrollX + document.documentElement.clientWidth - tooltip.offsetWidth - 12;
						if (left > maxLeft) {
							left = maxLeft;
						}
						if (left < window.scrollX + 12) {
							left = window.scrollX + 12;
						}

						tooltip.style.top = top + 'px';
						tooltip.style.left = left + 'px';
					});

					info.el.addEventListener('mouseleave', function () {
						if (tooltip) {
							tooltip.remove();
							tooltip = null;
						}
					});
				}
			});

			calendar.render();
		});
});
