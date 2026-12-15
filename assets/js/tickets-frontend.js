document.addEventListener('DOMContentLoaded', function () {
	// As of 2.2.9.9, [lc_ticket_booking] shows a single, fixed action button
	// decided server-side by the event's own Payment mode (Free/Pay Later/
	// Online Payment - see class-tickets-frontend.php), not by whichever
	// ticket type happens to be selected, so there's nothing left for this
	// file to toggle. Kept as an empty file (rather than removed) so the
	// enqueued handle in class-tickets-frontend.php doesn't need touching.
});
