=== LC Event Calendar ===
Contributors: looseconnections
Tags: events, workshops, calendar, fullcalendar
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 2.3.12
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A combined "What's On" calendar built around your own event types, each one-time or recurring, built by Loose Connections.

== Description ==

LC Event Calendar shows a single calendar (month grid + list view toggle) combining every event type you create - Event, Workshop, or whatever names suit the site. Clicking a date shows a hover tooltip with the title, a short description, the date/time and a featured image, and clicking navigates straight to that post.

Each individual post can also display its own dates on its own page (next date, full list of upcoming dates, or a plain-text recurrence rule), independently of the shared calendar.

From the LC Calendar admin menu, staff create their own event types with no code involved. Each type is either:

* One-time - a single start/end date pair.
* Recurring - one of three scheduling modes per post: Specific dates, Repeats weekly, or Repeats monthly.

Each event type also gets its own accent colour on the calendar, set from the Event Types page. General calendar colours and hover tooltip behaviour (image, date/time, description length) are set from the Calendar Customizer page.

No other plugins required. Event types and every post's details are entered entirely through native WordPress admin screens.

See README.md in the plugin folder for the full shortcode reference and a plain-English guide for non-technical staff adding dates.

== Installation ==

1. Upload the lc-event-calendar folder to /wp-content/plugins/, or upload the zip via Plugins -> Add New -> Upload Plugin.
2. Activate the plugin. This adds the LC Calendar admin menu.
3. Go to LC Calendar > Event Types and create at least one type (e.g. "Event", one-time, or "Workshop", recurring).
4. Add a page for your calendar and place the [lc_calendar] shortcode on it.
5. Add [lc_next_date], [lc_schedule_rule], [lc_upcoming_dates] and/or [lc_upcoming_events] to your single post template, in whichever layout you prefer.
6. Add posts under your event type(s), setting each recurring post's Schedule Type.

== Upgrade Notice ==

= 2.2.2 =
Event type slugs have changed from "lc_yourtype" to just "yourtype". Existing event types keep their original slug (and URLs) untouched - this only affects new event types created from now on.

= 2.2.0 =
Event and Workshop are no longer built-in post types - recreate them (or your own types) from LC Calendar > Event Types after updating. See README.md "Upgrading from 2.x" for details.

= 2.0.0 =
Removes the ACF Pro dependency. Single-value fields carry over automatically; workshop "Specific dates" session rows need re-entering after updating. See README.md "Upgrading from 1.x" for details.

== Changelog ==

= Unreleased =
* New: [lc_next_date only="date"] shows just the date and only="time" just the time; both work with show="start" / show="end".
* New: Calendar Customizer > Date & Time > "Date and time layout": the time under the date (default) or both on one line, e.g. "Thursday, 5 August 2027, 9:00AM". [lc_next_date layout="inline"] or layout="lines" overrides it for one shortcode.

= 2.3.12 =
* Settings > Updates: "Download Latest Version" is replaced by "Update now", which installs the newer release inside WordPress with no download (WordPress core's own Plugin_Upgrader, as when replacing a plugin by upload). The plugin stays active. Greyed out when already up to date.
* Settings > Updates: the version verdicts use a comma instead of a long dash.

= 2.3.11 =
* One short description field for every post: lc_event_short_description, for one-time and recurring posts alike (recurring posts used lc_workshop_short_description). Existing descriptions are copied across automatically the first time wp-admin loads after updating, so Elementor's Post Custom Field tag can always use lc_event_short_description.

= 2.3.10 =
* New: Calendar Customizer > Date & Time > "Date shortcode styling": keep the plugin's own style (default) or match the surrounding text everywhere.
* [lc_next_date] and [lc_schedule_rule] placed inside an Elementor widget's own text (an icon box title or description, a heading, an icon list item, a button), e.g. through the Shortcode dynamic tag, now take on that widget's colour and font instead of the plugin's own. Their wrapper is now a <span> shown as a block, so it also works inside paragraphs.

= 2.3.9 =
* New: [lc_location] shortcode, showing the event's Location tab (venue, address, venue website or meeting link) as plain text.
* Fix: the GitHub updater now includes 'version' in its answer, so WordPress's own update check records updates directly instead of relying on the fallback.

= 2.3.8 =
* New: Settings > Integrations tab (for sites moving off an older snippets-based build, generic for any site). Elementor date ordering by Query ID, "Upcoming" taxonomy auto-tagging (off by default; own taxonomy or an existing one), and a per-event-type calendar link override. See README.md "Site integrations".
* New: "Individual pages" switch per event type (LC Calendar > Event Types). Switched off, every address under that type's slug (each post's page, anything after it, and the archive) redirects to a chosen address, the type drops out of site search and sitemaps, and calendar entries link straight there.
* New: "Show times" checkbox on each post's Schedule tab. Unticked, that post's dates show without times in the date shortcodes and the calendar's hover tooltip.
* [lc_next_date] and [lc_upcoming_dates]: an event that ends on a later day now shows as a date range. New show="start" / show="end" on [lc_next_date] shows just the start or end date and time, to place them separately.
* With individual pages switched off, a type's listing (archive) page moves automatically to the plural address (e.g. /workshops/), stays reachable, shows every post, and is where everything else redirects.
* New developer filters: lc_event_calendar_order_query_ids, lc_event_calendar_event_status, lc_event_calendar_event_url.
* Settings page: saving a tab can now reopen that same tab (used by Integrations).
* Releases are now published automatically: pushing a new version number to main builds the zip and creates the GitHub Release (.github/workflows/release.yml), so sites with auto-updates switched on pick it up by themselves.

= 2.3.7 =
* Fix: corrected a bug in 2.3.6's Elementor Theme Builder integration - the new condition class was missing PHP return type declarations Elementor's own base class requires, which could fail silently (nothing visible on-screen, only in the PHP error log) and stop event types being registered at all. Registration is also now wrapped so a problem here can never affect anything else in wp-admin.

= 2.3.6 =
* Fix: event types now properly register with Elementor Pro's Theme Builder using Elementor's own documented method (a condition class, not a settings toggle) - each event type now appears as its own named category in "Where do you want to display your Template?", the same way Post and Page already do.

= 2.3.5 =
* Fix: event types are now visible in Elementor Pro's Theme Builder too - the 2.3.4 fix covered the plain "Edit with Elementor" button, but Theme Builder's own template picker and Display Conditions screens read from a separate list that manually-registered post types are otherwise left out of. Every event type is now added to that list automatically as well.

= 2.3.4 =
* Fix: event types are now visible to Elementor - "Edit with Elementor" and Theme Builder display conditions weren't picking them up because they were missing Elementor's own post type support flag, separate from WordPress's. This is now declared automatically for every event type, with no extra step needed in Elementor's own settings.

= 2.3.3 =
* Settings > Payment and Settings > Payment Requests are now one tab, Payment - Stripe keys and the bank transfer details together.
* Settings > Email now has three collapsible email templates - click one to open it: Payment Request (what "Send a payment request"/"Send again" sends), and two new ones, Booking Confirmation (sent the moment a booking is created already fully paid) and Payment Confirmation (sent any time a booking's payment actually goes through).
* Every email template is now a full rich-text (WYSIWYG) editor instead of a plain text box, with a row of clickable variables above it - event name, event date, ticket type, amount, full name, first name, last name, email, phone, venue name, venue address, online meeting link, organizer name, ticket code, site name, and (Payment Request only) the payment link/bank details - click one to insert it wherever your cursor last was.

= 2.3.2 =
* Settings > Email is now a Type select instead of a single "Use SMTP" checkbox: Default, Other SMTP, or a direct API connection (with just an API key, no SMTP details needed) to SendGrid, Mailgun, Brevo, Postmark or SMTP2GO. An existing SMTP setup from before this version keeps working unchanged - it's picked up automatically as Other SMTP.

= 2.3.1 =
* New: card payment is now live, in-plugin Stripe Checkout (not a placeholder) - an Online Payment event's "Pay Now with Card" button takes the visitor to Stripe's own hosted Checkout page and brings them back once they've paid. Set up in Settings > Payment (Publishable Key, Secret Key, and a new Webhook Signing Secret) plus a webhook endpoint added in your Stripe dashboard.
* New: SMTP email sending (Settings > Email) - send outgoing mail through a real mail provider instead of the server's own mail() function, with a Send Test Email button to check it's working.
* New: a payment-request email template (Settings > Payment Requests) - one template per site, with a merge tag that automatically becomes a live Stripe payment link for an Online Payment event, or your bank transfer details for a Pay Later event. Add Booking's "Send a payment request" now sends this email immediately, and the Sold Tickets report's "Send again" link (since 2.3.0) now actually sends it.
* Event Types admin list: each event type's own posts list now has six extra columns - Nearest Date, Schedule, Location, Organizer, Price, and Attendees - so staff can see an event's key details without opening it.
* Payment tab: switching an event to Free now shows every ticket type's Price as £0.00 (and zeroes it for real on save) rather than just disabling the field - and if you switch back to Pay Later/Online Payment before saving, whatever price was there before is restored, so toggling Free by accident no longer loses it.
* Location tab: choosing Online now reveals its own Meeting Link field for the Zoom/Teams/etc. URL, the same way Physical reveals its address fields.
* Gallery tab: as well as images, you can now add a video by pasting a YouTube link - shown with a play icon in the gallery grid alongside your images, in whichever order you add them.
* Organizer tab: organizers can now have a photo - a single-image field using the same Media Library picker as the Gallery tab.
* Description tab: Short Description now lives at the top of this tab, just above the full description - the separate Short Description tab has been removed. WordPress's own native Excerpt field has also been removed from the event edit screen entirely, since it duplicated this plugin's own Short Description field.

= 2.3.0 =
* Add Booking (staff manually adding a booking): for a Pay Later or Online Payment event, a new Payment choice - Send a payment request, Will pay later, or Already paid - records what's actually happened. A Free event skips this, since there's nothing to collect.
* Sold Tickets report: the Payment column now also shows "Payment Requested" alongside the existing Paid/Pending, matching the new Add Booking choice above.
* Event edit screen, Payment tab: while an event's Payment mode is set to Free, every ticket type's Price field is disabled (and forced to £0.00 on save, however it got submitted) - switch to Pay Later or Online Payment to set real prices again.
* Event edit screen, Payment tab: selecting Online Payment now warns you directly on the tab if Stripe's Publishable Key/Secret Key haven't been saved yet under Settings > Payment, with a link straight there.

= 2.2.9.9 =
* Removed the Gutenberg/block editor entirely from every event type's edit screen. It's replaced with a single, simple tabbed "Event Details" box right under the title: Payment, Schedule, Description, Short Description, Gallery, Organizer, Location.
* New: per-event Payment mode, on the Payment tab - Free, Pay Later, or Online Payment. This decides which single booking button visitors see on that event's own booking form, replacing the old behaviour of guessing it automatically from whether a ticket type happened to be priced.
* New: Description tab - the event's full description (what used to be typed into Gutenberg) now lives here instead, still saved the same way underneath so it displays exactly as before anywhere your theme shows it.
* New: Gallery tab - add images for an event from the Media Library; they show in the order you add them (no reordering or captions).
* New: Organizer tab - Name, Email, Phone, Website and Bio for whoever's running the event, all optional.
* New: Location tab - choose Online or Physical; Physical adds an optional Address, Venue Name and Venue Website.
* Sold Tickets report: the Event Date column is now hidden unless you've filtered down to one specific recurring event (a one-time event only ever has the one date, already shown via the event itself).
* Sold Tickets report: the "Booked from"/"Booked to" range and the Filter/Clear buttons are now disabled whenever a one-time event is selected in the search box, since they're only useful for a recurring event. They stay active with no event selected, or with a recurring event selected.

= 2.2.9.8 =
* Simplified LC Calendar > Settings > Updates: it's now just installed version, latest version on GitHub with its release date, a "Download Latest Version" button, "Check for updates now", and when it was last checked. The one-click "Update now" direct installer and the technical Troubleshooting panel have both been removed - to update, download the latest zip from the new button and install it the normal way via Plugins > Add New > Upload Plugin.

= 2.2.9.7 =
* Fixed a dropdown in Settings > Booking Form's live preview (and the same type of dropdown on the public booking form) that could show its arrow icon tiled repeatedly instead of once, on sites where another plugin or the theme styles select boxes site-wide. Every dropdown this plugin renders in these two places now draws its own arrow, so it can no longer be affected by that.
* New: Settings > Payment - enter your own site's Stripe Publishable Key and Secret Key here, ready for when card payments go live. Each site keeps its own keys; saving them here doesn't turn on card payments by itself yet (that's still to come) - once it is, a paid ticket type's "Pay Now with Card" button will start working automatically as soon as both keys are saved, with nothing else to switch on.

= 2.2.9.6 =
* New: a public front-end booking form. Add the [lc_ticket_booking] shortcode to a ticketed event's own page and visitors can book themselves - pick a ticket type (and, for a recurring event, which date), fill in their details, and submit. A free ticket type books straight away; a paid ticket type currently offers "Reserve now, pay later" only (card payment via Stripe is a later build) - the booking is recorded with a Pending payment status so staff can see it's awaiting payment.
* New: LC Calendar > Settings > Booking Form - a visual customizer for what the front-end booking form asks for. Name and Email are always collected; Phone, Date of Birth and Address can each be set to Off, Optional or Required, and you can add any number of your own custom fields (text, paragraph, checkbox or dropdown, each optional or required), with a live preview showing exactly what visitors will see as you change the settings.
* The Sold Tickets report now has a Payment column (Paid / Pending) so a front-end reservation awaiting payment is easy to spot alongside admin-entered bookings, which are always Paid.

= 2.2.9.5 =
* Any disabled or read-only field across the LC Calendar admin screens (the Slug field once a type's been created, the "Update now" button when already up to date, sold-out ticket types, and any others) now gets a subtle light grey background instead of staying white, so it's visually obvious it can't be changed.

= 2.2.9.4 =
* The main Sold Tickets page (the bookings list) now has the same type-to-search Event field as Add Booking, listing only events with ticket sales turned on. Picking a recurring event also reveals a Date filter listing that event's own real dates, so you can filter the list down to one specific date it's booked for; the existing "Booked from/to" range (when the booking was recorded) is still there alongside it.

= 2.2.9.3 =
* Add Booking now has a "Date" field for a recurring event, listing that event's own upcoming dates (the same dates its calendar entry and its own page already show) so staff pick which date the booking is for - it's the event's date, not the date the booking is being recorded. One-time events don't show this field at all, since they only ever have the one date; that date is now recorded against the booking automatically. The bookings report has a new "Event Date" column showing it.
* The "Event" field on Add Booking is now a type-to-search box instead of a dropdown, and only lists events that currently have ticket sales turned on.

= 2.2.9.2 =
* One-time vs recurring is now chosen per post, on that post's own Schedule box, instead of being fixed for a whole event type - the same event type (e.g. "Workshop") can now mix one-time posts and recurring posts side by side. The Event Types admin page no longer has a one-time/recurring setting. Nothing changes for existing posts until they're next saved (they keep working exactly as before); a brand new post always starts as one-time.
* The "Tickets" admin page nested under each event type (bookings report + Add Booking form) is now named "Sold Tickets".

= 2.2.9.1 =
* First build of the new ticketing system (this is an in-progress feature - see README.md "Tickets" for what works so far and what is still to come).
* Event types can now turn on ticket selling for individual posts (each post decides for itself, so one post in an event type can sell tickets while another doesn't). Turned on from a new "Tickets" meta box on the post edit screen.
* Ticket types are set up per post from that same meta box: a name, a price (leave blank or set to 0 for a free ticket), and an optional capacity (leave blank for unlimited). A post can mix free and paid ticket types, and any number of ticket types with different prices.
* Every event type with tickets turned on for at least one post gets its own "Tickets" admin page (nested under that event type's own menu, alongside its posts), with two views: a bookings report, filterable by date range and by post, and an "Add Booking" form for staff to record a booking by hand (name, email, phone, ticket type and quantity, taken against the remaining capacity).
* Not yet included, planned for later 2.2.9.x builds: a front-end booking section on the event's own page, card payment via Stripe, QR code confirmation emails and check-in scanning, group ticket types, and season/multi-visit passes for recurring events.

= 2.2.9 =
* The "Update now" button on LC Calendar > Settings > Updates now installs directly from GitHub, the same way uploading a plugin zip by hand does, instead of going via WordPress's own cached update list. This sidesteps the Advanced Custom Fields interaction fixed in 2.2.8 entirely, rather than just defending against it. The Plugins page's own separate "update available" notice still relies on WordPress's normal mechanism (with the 2.2.8 defence in place) as a fallback.

= 2.2.8 =
* Fixed "Update now" and the Plugins page never recognising a newer release, even when one genuinely exists on GitHub. Cause: Advanced Custom Fields' own updater rewrites WordPress's cached update list every time it's read, dropping this plugin's entry in the process. This plugin now re-checks its own entry immediately afterwards and puts it back if it's missing, so this works correctly alongside ACF regardless of what its updater does.

= 2.2.7.4 =
* Maintenance/diagnostic build, not published as a GitHub release.
* The Troubleshooting section on LC Calendar > Settings > Updates now also lists exactly which plugin or theme code (if any) is hooked into WordPress's own update-list filters, for cases where this plugin gets no entry at all in WordPress's cache immediately after checking - a common cause is a security or caching plugin filtering that list to hide update notices.

= 2.2.7.3 =
* Maintenance/diagnostic build, not published as a GitHub release.
* The Troubleshooting section on LC Calendar > Settings > Updates now also records exactly what WordPress's own update cache held for this plugin immediately after the last "Check for updates now" click, in that same request - so a report of "the cache has no entry" can be told apart from "it had one, but it disappeared before the next page load".

= 2.2.7.2 =
* Empty test build - version bump only, no other changes, to test the update flow with an incrementally newer version.

= 2.2.7.1 =
* Maintenance/diagnostic build, not published as a GitHub release.
* LC Calendar > Settings > Updates now has a "Troubleshooting" section that calls WordPress's own update-checking filter directly and shows what WordPress currently has cached for this plugin, separately from what the "Latest version on GitHub" row above shows - for cases where GitHub genuinely has a newer, correctly-packaged release, but "Update now" or the Plugins page still say everything is up to date.

= 2.2.7 =
* Removed the two explanatory paragraphs under the "Update now" and "Check for updates now" buttons on LC Calendar > Settings > Updates, for a shorter page. Nothing about how either button works has changed.

= 2.2.6 =
* LC Calendar > Settings > Updates now has its own "Update now" button, which installs a newer GitHub release directly from that page (the same installer WordPress uses on the Plugins page) instead of only being able to check for one. It only turns into the blue primary button once GitHub actually has something newer than what's installed; otherwise it stays greyed out and disabled.

= 2.2.5 =
* The "Updates" admin page is now "Settings", moved to the bottom of the LC Calendar menu, and built as tabs - Updates is the first (currently only) tab, so future settings can be added there without another reshuffle. Its content (version info, GitHub data, the "Check for updates now" button) is unchanged.
* Event Types is now the default LC Calendar page (what opens when you click the menu item itself), taking the slot Updates used to occupy.

= 2.2.4 =
* Maintenance/diagnostic build, not published as a GitHub release.
* The Updates page now shows exactly what GitHub returned the last time it was checked: the latest published version and its release date (both linked to the release itself), which repository is being checked, and - if nothing was found - why (no release published yet, wrong repo, or a network/API error), instead of only showing something once a genuinely newer version exists.
* "Check for updates now" still clears the cache and re-checks GitHub immediately; the page now always reflects that fresh result.

= 2.2.3 =
* The "Today highlight tint" setting is now a proper colour picker plus an opacity slider (with a live swatch preview), instead of typing raw rgba() text.
* Added several more date/time display styles on the Calendar Customizer's Date & Time tab (ordinal day, short month, DD/MM/YYYY, MM/DD/YYYY, YYYY-MM-DD, and a 12-hour style with a space before AM/PM), each shown with a live example using today's date and its underlying PHP date() format code.
* The Sizes tab now shows a live mock preview of the calendar next to the font-size options, which rescales instantly when you pick Small/Medium/Large - it's front-end only and doesn't resize anything in wp-admin itself.
* Added a new LC Calendar > Reference admin page, and an [lc_calendar_variables] shortcode, both listing every shortcode and its attributes, your current event types, the CSS custom properties a theme can hook into, and the post meta keys this plugin uses - a single place to look up "what can I use here".

= 2.2.2 =
* Fixed the calendar's weekday header text not showing (theme link colours were overriding it) - it now reliably shows light text on the dark header background, whatever theme is active.
* Deleting an event type with "also delete all posts" checked now also deletes every image attached to those posts (featured image and anything else uploaded to them), and the Posts count is now always read fresh from the database, so it can no longer show a stale number left over from before a deletion.
* Event type slugs no longer get an "lc_" prefix - they're now a plain, top-level name you choose yourself (e.g. a "workshops" type gives yoursite.com/workshops/event-name/), entered in a new Slug field alongside Display Name. Slugs are checked against WordPress's own reserved names and its 20-character limit. The Event Types table now shows Display Name and Slug as separate columns.
* Calendar Customizer is now organised into tabs: Colours, Hover Tooltip, and a new Sizes tab with small/medium/large font-size presets for the calendar.
* Added a Date & Time tab to the Calendar Customizer for choosing the date style (14 September 2026 / September 14, 2026) and time style (12-hour AM/PM / 24-hour) used across the calendar and the date shortcodes.
* The calendar now shows a colour-coded legend of your event types underneath it. Clicking an event now shows a small popup to choose between viewing its page or (if you're allowed to edit it) editing it, instead of navigating straight away.

= 2.2.1 =
* Fixed the GitHub repo the auto-updater checks: the default was still a placeholder ('your-org/lc-event-calendar'), which meant re-pushing this plugin's own code from a zip silently reverted any site-specific edit made directly on GitHub. Now defaults to the real repo ('loose-connections/lc-event-calendar') so this can't happen again.

= 2.2.0 =
* Event types are no longer hardcoded. Create your own from the new LC Calendar > Event Types admin page - each one becomes its own post type, set to one-time or recurring, with its own accent colour.
* Added the LC Calendar admin menu: Updates, Event Types, Calendar Customizer, and a live View Calendar preview.
* Calendar colours and hover tooltip behaviour (image, date/time, description length) now live on the Calendar Customizer admin page instead of a functions.php filter.
* Deleting an event type offers to also permanently delete every post of that type.
* See README.md "Upgrading from 2.x" for what this means for existing Event/Workshop content.

= 2.1.1 =
* Added a "Check for updates" link on the Plugins page (next to Deactivate) that forces an immediate GitHub check instead of waiting for the update cache to expire.

= 2.0.0 =
* Removed the Advanced Custom Fields Pro dependency entirely. Event and workshop fields are now native WordPress meta boxes (includes/class-meta-boxes.php), storing plain post meta.
* Workshops' "Specific dates" schedule now uses a custom repeater UI on the post edit screen instead of an ACF Repeater field.
* See README.md "Upgrading from 1.x" for what carries over automatically and what needs re-entering.

= 1.1.0 =
* Added self-hosted auto-updates via GitHub Releases (includes/class-updater.php), so sites can get "Update available" notices and one-click updates in wp-admin instead of manual zip re-uploads. See README.md "Auto-updates" for one-time setup.

= 1.0.1 =
* Calendar tooltip now shows the event/workshop date and time.
* Calendar tooltip description is clamped to 3 lines, however long the short description field is, so the tooltip stays compact.
* Fixed titles containing an apostrophe (or other punctuation WordPress converts to an HTML entity) showing as literal text like "&#8217;" in the tooltip instead of a proper apostrophe.

= 1.0.0 =
* Initial release.
