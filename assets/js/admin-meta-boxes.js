document.addEventListener('DOMContentLoaded', function () {
	// Schedule meta box: One-time/Recurring is now a per-post choice (see
	// class-meta-boxes.php) - both sections always exist in the form, only
	// one is shown at a time.
	var scheduleModeRadios = document.querySelectorAll('.lc-schedule-mode-radio');
	var oneTimeSection = document.getElementById('lc-one-time-section');
	var recurringSection = document.getElementById('lc-recurring-section');

	function updateScheduleMode() {
		var checked = document.querySelector('.lc-schedule-mode-radio:checked');
		var isRecurring = !!checked && checked.value === 'recurring';
		if (oneTimeSection) {
			oneTimeSection.hidden = isRecurring;
		}
		if (recurringSection) {
			recurringSection.hidden = !isRecurring;
		}
	}

	if (scheduleModeRadios.length) {
		updateScheduleMode();
		scheduleModeRadios.forEach(function (radio) {
			radio.addEventListener('change', updateScheduleMode);
		});
	}

	var scheduleSelect = document.getElementById('lc_schedule_type');
	var sections = document.querySelectorAll('.lc-schedule-section');

	function updateSections() {
		if (!scheduleSelect) {
			return;
		}
		var current = scheduleSelect.value;
		sections.forEach(function (section) {
			var shows = (section.getAttribute('data-schedule') || '').split(' ');
			section.style.display = shows.indexOf(current) !== -1 ? '' : 'none';
		});
	}

	if (scheduleSelect) {
		updateSections();
		scheduleSelect.addEventListener('change', updateSections);
	}

	var rowsContainer = document.querySelector('.lc-session-rows');
	var addButton = document.querySelector('.lc-add-session-row');
	var template = document.getElementById('lc-session-row-template');

	if (addButton && rowsContainer && template) {
		addButton.addEventListener('click', function () {
			var clone = template.content ? template.content.cloneNode(true) : null;
			if (clone) {
				rowsContainer.appendChild(clone);
			}
		});
	}

	if (rowsContainer) {
		rowsContainer.addEventListener('click', function (event) {
			if (event.target && event.target.classList.contains('lc-remove-row')) {
				var row = event.target.closest('.lc-session-row');
				if (row) {
					row.remove();
				}
			}
		});
	}

	// Tickets meta box: show/hide the ticket types section, and the same
	// add/remove-row pattern as the session-dates repeater above.
	var ticketsEnabled = document.getElementById('lc-tickets-enabled');
	var ticketsSection = document.getElementById('lc-tickets-section');

	if (ticketsEnabled && ticketsSection) {
		ticketsEnabled.addEventListener('change', function () {
			ticketsSection.hidden = !ticketsEnabled.checked;
		});
	}

	var ticketRowsContainer = document.querySelector('.lc-ticket-type-rows');
	var addTicketTypeButton = document.querySelector('.lc-add-ticket-type-row');
	var ticketTypeTemplate = document.getElementById('lc-ticket-type-row-template');

	if (addTicketTypeButton && ticketRowsContainer && ticketTypeTemplate) {
		addTicketTypeButton.addEventListener('click', function () {
			var clone = ticketTypeTemplate.content ? ticketTypeTemplate.content.cloneNode(true) : null;
			if (clone) {
				ticketRowsContainer.appendChild(clone);
			}
		});
	}

	if (ticketRowsContainer) {
		ticketRowsContainer.addEventListener('click', function (event) {
			if (event.target && event.target.classList.contains('lc-remove-row')) {
				var row = event.target.closest('.lc-ticket-type-row');
				if (row) {
					row.remove();
				}
			}
		});
	}
});
