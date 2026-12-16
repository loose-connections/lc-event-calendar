# LC Event Calendar

A combined "What's On" calendar built around your own event types, built by Loose Connections as a reusable, installable WordPress plugin (not a set of code snippets or hardcoded post types). Originally developed for a client site as loose PHP snippets; rebuilt here as a proper plugin so it can be installed on any site.

## What this plugin does

Staff create their own **event types** (Event, Workshop, Carnival, Meeting, or whatever suits the site) from an admin page, no code involved. Each event type is:

- given a name, and
- given its own **accent colour** shown on the calendar.

Each individual **post** under a type then picks its own schedule - **one-time** (a single start/end date, e.g. a one-off event) or **recurring** (specific dates, weekly, or monthly, e.g. a regular workshop) - on that post's own Schedule box. This is a per-post choice, not a per-type one (since 2.2.9.2): a "Workshop" type can happily have some posts that run to a single date and others that repeat weekly, side by side.

A single "What's On" page shows a calendar (month grid + list view toggle) combining every event type's posts together, each coloured by its own type. Clicking a date shows a hover tooltip with the title, a short description, a date/time and a featured image; clicking navigates straight to that post. Each individual post can also display its own dates directly on its own page (next date, full list of upcoming dates, or a plain-text recurrence rule), independently of the shared calendar.

A recurring post picks one of three scheduling modes, so staff never have to manually re-date or republish it:

- **Specific dates** - one or more individually chosen date/time pairs (e.g. a term's worth of sessions).
- **Repeats weekly** - runs on one or more days of the week, indefinitely or until a set end date.
- **Repeats monthly** - runs on a pattern like "the first Saturday of every month".

A one-time post always just has a single start/end date pair.

## Requirements

- WordPress 6.0+, PHP 7.4+.
- No other plugins required. Event types and every post's details are entered entirely through native WordPress admin screens.
- Elementor, or any page builder/theme, for placing the shortcodes. Nothing here depends on Elementor specifically.

## What's different from a snippets-based build

This plugin is fully self-contained:

- Post types aren't hardcoded. Every event type staff create from the **LC Calendar > Event Types** admin page becomes a real WordPress post type, registered dynamically (`includes/class-event-types.php`) rather than fixed in PHP.
- Every field is native WordPress admin UI, storing plain post meta. Nothing to install, configure or import; the fields exist as soon as an event type is created. Since 2.2.9.9 they're brought together in a single tabbed "Event Details" box (`includes/class-event-editor.php`) rather than several separate boxes - see "The event edit screen" below.
- All field names are prefixed `lc_` to avoid clashing with anything else on a site.
- Calendar colours, and tooltip behaviour, are set from the **LC Calendar > Calendar Customizer** admin page rather than hardcoded or requiring a functions.php filter.
- CSS and JS live in real asset files (`assets/css/`, `assets/js/`) rather than being built as PHP strings, which also removes the "PHP interpolating JS as a variable" failure mode entirely (see Known gotchas below).

## The LC Calendar admin menu

Activating the plugin adds an **LC Calendar** menu in wp-admin. **Event Types** is the default page (what opens when you click the menu item itself); **Settings** sits at the bottom of the list:

- **Event Types** - create, edit and delete event types, each with its own Display Name and Slug (the slug becomes the type's web address, e.g. `workshops` gives `/workshops/event-name/`; it's checked against WordPress's reserved names and 20-character limit, and can't be changed once created). Deleting a type asks whether to also permanently delete every post of that type and any images attached to them, or just leave them in place (invisible in wp-admin until a type with the same slug exists again). One-time vs recurring is not set here - see below. Each type also has an **Individual pages** switch, see "Event types without their own pages" below.
- **Calendar Customizer** - organised into tabs: **Colours** (text, backgrounds, borders, button hover, today's-date accent), **Hover Tooltip** (show/hide the featured image, show/hide the date and time, how many lines the description is clamped to), **Sizes** (small/medium/large font-size preset for the calendar), and **Date & Time** (date style and 12/24-hour time style, used across the calendar and the date shortcodes).
- **View Calendar** - a live preview of the `[lc_calendar]` shortcode using the current event types and settings, without needing to visit the front end.
- **Reference** - every shortcode and its attributes, your current event types, the CSS custom properties a theme can hook into, and the post meta keys this plugin uses. The same content is available on the front end via `[lc_calendar_variables]`.
- **Settings** (since 2.2.5, formerly "Updates") - tabbed: **Updates** (installed version, latest GitHub release, "Check for updates now", see Auto-updates below), **Booking Form**, **Payment**, **Email**, and **Integrations** (see "Site integrations" below).

The calendar itself also shows a colour-coded legend of your event types underneath it, and clicking an event shows a small popup to choose between viewing its page or (if you're allowed to edit it) editing it.

## The event edit screen (tabbed, since 2.2.9.9)

Gutenberg/the block editor is switched off entirely for every event type (`use_block_editor_for_post_type`, and the post type simply doesn't declare `editor` support any more - see `class-event-types.php`). In its place, opening any event post shows a single **Event Details** box right under the title, split into tabs (`includes/class-event-editor.php`):

- **Payment** - the event's own Payment mode (see Tickets below) plus the existing Tickets box (turn tickets on, define ticket types).
- **Schedule** - unchanged from before; still the One-time/Recurring choice and its fields (`includes/class-meta-boxes.php`).
- **Description** - since 2.3.1, this tab shows the Short Description field first (`includes/class-meta-boxes.php::render_details_box()`, still used in the calendar hover tooltip), then the event's full/long description underneath it - what used to be typed into Gutenberg's own content area. The full description is still stored as ordinary `post_content`, so a theme's own `the_content()` call on a single event page displays it exactly as before; only where it's edited has changed. The separate Short Description tab from 2.2.9.9 is gone - both fields live here together now. WordPress's own native Excerpt meta box is also gone as of 2.3.1 (the event post types no longer declare `excerpt` support) - it was a redundant second "short text" field sitting alongside this plugin's own Short Description, so it's been removed rather than left to confuse staff. This is separate from the Calendar Customizer's `excerpt_lines` setting, which still controls how many lines the tooltip description clamps to.
- **Gallery** - add images from the Media Library, and, since 2.3.1, videos too - paste a YouTube link (`youtu.be/...`, `watch?v=...`, `embed/...` or `shorts/...` all work) and click Add Video. Everything's shown in whichever order you add it, images and videos mixed freely (`lc_event_gallery` post meta - since 2.3.1 a JSON list of typed items rather than a flat list of attachment IDs; see Known gotchas below for the backward-compatible read path). No reordering or per-item captions - keep it simple; remove an item and re-add it in a different order if you need to change the sequence.
- **Organizer** - Name, Email, Phone, Website and Bio for whoever's running the event, all still optional, plus, since 2.3.1, a single Photo field (`lc_event_organizer_image`, an attachment ID) - the same Media Library picker as the Gallery tab, but single-select.
- **Location** - choose **Online**, which since 2.3.1 reveals its own Meeting Link field (`lc_event_location_meeting_link`) for the Zoom/Teams/etc. URL, or **Physical**, which reveals Venue Name, an optional Address, and Venue Website.

None of this needs a new front-end template of its own to keep working - Description continues to flow through `the_content()` as before, and Gallery/Organizer/Location are stored as plain post meta (`lc_event_gallery`, `lc_event_organizer_*`, `lc_event_location_*` - see Reference in the admin menu, or the Known gotchas/meta keys list) ready for a theme or template to display wherever suits the site.

## Event Types admin list columns (since 2.3.1)

Each event type's own posts list (e.g. **Events**, **Workshops** in wp-admin) shows six extra columns alongside the usual Title/Date, so staff can see an event's key details without opening it (`class-event-types.php::add_admin_columns()`/`render_admin_column()`):

- **Nearest Date** - the next upcoming date the event runs on (via the same `get_upcoming_sessions()` logic the calendar and booking forms use), or a dash if nothing's upcoming.
- **Schedule** - One-time or Recurring, and for Recurring, which mode (Specific dates / Weekly / Monthly).
- **Location** - Online or Physical, matching the Location tab.
- **Organizer** - the organizer's name, if one's been entered.
- **Price** - Free, a single price, or a range (e.g. `£5.00 - £12.00`) across that event's ticket types, blank if tickets aren't turned on.
- **Attendees** - total tickets sold (bookings recorded) for that event, across every ticket type and date.

Every one of these bails out immediately for any post type this plugin didn't register, so a site with other custom post types isn't affected.

## Tickets (from 2.2.9.1)

Individual posts can sell tickets. This has been built out in phases since `2.2.9.1`; as of `2.3.1` (current) this includes live card payment via Stripe Checkout, SMTP email sending, and a payment-request email template - see below.

**Turning tickets on for a post:** open any event post and go to its **Payment** tab (see "The event edit screen" above). Tickets are off by default; tick "This event has tickets" to reveal the ticket types section. This is set per post, not per event type, so one post can sell tickets while another post of the same type doesn't.

**Payment mode (since 2.2.9.9):** also on the Payment tab, each event has its own Payment mode - **Free**, **Pay Later**, or **Online Payment** - which decides the single booking button shown on that event's own front-end booking form (see "Front-end booking" below). This replaced the earlier behaviour of guessing it automatically from whether a ticket type happened to be priced; any event with tickets already turned on before 2.2.9.9 defaults to Pay Later (the closest match to its old behaviour) until its Payment mode is set explicitly. Since 2.3.0: while **Free** is selected, every ticket type's Price field is shown as £0.00 and disabled - since 2.3.1 the field's real value is stashed first (`data-lc-original-price` in `event-editor.js`) and restored automatically if you switch back to Pay Later/Online Payment before saving, so toggling Free on by accident doesn't lose a price you'd already typed in; save while Free is still selected and it's genuinely zeroed, both in the field and (via `class-tickets.php::zero_out_prices()`) at the database level. Selecting **Online Payment** also warns you right there on the tab if Stripe's keys (Settings > Payment) haven't been saved yet, with a link straight there.

**Ticket types:** once tickets are turned on, add one or more ticket types, each with a Name, a Price (leave blank or `0` for a free ticket, or disabled entirely for a Free event - see above), and a Capacity (leave blank for unlimited). A single post can mix free and paid ticket types side by side, e.g. a "Standard" paid ticket alongside a free "Carer" ticket. Removing a ticket type from this list that already has bookings against it doesn't delete its booking history; it's just hidden from being offered again, keeping its existing bookings intact.

**Sold Tickets admin page:** any event type with tickets turned on for at least one of its posts gets its own **Sold Tickets** page (named "Tickets" up to 2.2.9.1), nested in wp-admin under that event type's own menu (next to its list of posts), with two views:

- The main view - every booking recorded so far. Filterable by type-to-searching for the event (only events with ticket sales turned on are listed - picking a recurring one also reveals a Date filter for that event's own real dates), and separately by "Booked from/to" (when the booking was recorded). Since 2.3.0, a booking showing "Payment Requested" has a **Send again ›** link right next to it (`class-tickets-admin.php::render_bookings_report()`) - since 2.3.1 this sends a brand new payment-request email immediately, with no confirmation step, using whatever the payment-request template currently says (see below).
- **Add Booking** - a manual entry form for staff (e.g. someone booking by phone or in person): type-to-search for the event (same restricted list as above), pick a Date if it's a recurring event, then the ticket type (the list updates to match whichever event is selected). For a Pay Later or Online Payment event, a **Payment** choice also appears (nothing to collect on a Free event, so it's skipped there) - **Send a payment request**, **Will pay later**, or **Already paid** - recording what's actually happened rather than assuming everything staff enter is already settled. Since 2.3.1, choosing **Send a payment request** emails the payment-request template straight away when the booking is saved (see "SMTP and the payment-request email" below); if the email fails to send, the booking still saves but a notice says so, and **Send again** on the report picks it up from there. Enter the attendee's details and it's checked against that ticket type's remaining capacity before saving.

**Event Date vs "Booked":** since 2.2.9.3, a booking records two different dates, and it matters which is which. "Booked" (or `created_at`) is when the booking itself was recorded/made. "Event Date" is which of the *event's own* dates the booking is for - for a recurring event, staff pick this from a dropdown of that event's actual upcoming dates (the same dates its calendar entry and its own page show), so it's never possible to book a date the event doesn't run on; a one-time event has only the one date, so there's nothing to pick - it's filled in automatically from the post's own Start Date. Since 2.2.9.9, the main view's **Event Date** column - and the "Booked from"/"Booked to" range with its Filter/Clear buttons - are only shown/enabled once you've filtered down to one specific *recurring* event (a one-time event only ever has the one date, already visible via the event itself); with no event selected, or a recurring event selected, everything works as before.

**Payment status:** since 2.2.9.6, every booking has a Payment status shown on the Sold Tickets report - **Paid** (nothing outstanding: every free ticket, and any Add Booking entry marked "Already paid"), **Pending** (a visitor's own front-end booking for a Pay Later/Online Payment event, or an Add Booking entry marked "Will pay later" - money's owed, nothing's been asked for yet), or, since 2.3.0, **Payment Requested** (an Add Booking entry marked "Send a payment request" - money's owed and has been asked for).

**Front-end booking (since 2.2.9.6):** place the `[lc_ticket_booking]` shortcode on a ticketed post's own page (it renders nothing at all for a post that doesn't sell tickets, so it's safe to put in a template used by every post of a type). A visitor picks a ticket type (and, for a recurring event, which of its real dates - the same restricted list Add Booking uses), fills in the fields the Booking Form settings below currently ask for, and submits. Since 2.2.9.9, which single action button they see is decided by the event's own Payment mode (see above), not by whichever ticket type they picked: **Free** shows "Book Now - Free" and books straight away, already marked Paid; **Pay Later** shows "Reserve Now - Pay Later", recorded as Pending so staff can see money's still owed; **Online Payment** shows a "Pay Now with Card" button - since 2.3.1, once Stripe's keys are saved (Settings > Payment), this is a real, working button: the booking is created as Pending, the visitor's taken straight to Stripe's own hosted Checkout page to pay by card, and is brought back afterwards (see "Stripe Checkout" below). Every front-end booking shares the exact same `create_booking()` logic as Add Booking, so capacity checks and event-date resolution behave identically either way.

**Booking Form settings (Settings > Booking Form):** a site-wide (not per-event) visual customizer for what the front-end booking form collects. Name and Email are always collected and aren't listed here; Phone, Date of Birth and Address can each be set to Off, Optional or Required; and any number of custom fields can be added on top (Text, Paragraph, Checkbox or Dropdown, each independently optional or required), with a live preview on the page showing exactly what the public form will look like as settings change. Renaming a custom field's label later doesn't lose previously collected answers - each one is keyed internally, not by its label.

**Payment settings (Settings > Payment, since 2.2.9.7):** each site running this plugin is its own client with its own Stripe account, so this is where that site's own Publishable Key and Secret Key are entered - nothing is bundled or shared between sites. Since 2.3.1 there's also a **Webhook Signing Secret** field, and the page shows the webhook URL to add in Stripe (see "Stripe Checkout" below). The Secret Key and the Webhook Signing Secret are never shown on screen again once saved (leave either blank when saving other changes to keep it as it is). As soon as both the Publishable Key and Secret Key are saved, a paid ticket type's "Pay Now with Card" button starts working automatically on every Online Payment event, with nothing else to switch on per event or ticket type. Since 2.3.3, this same tab also holds the **Bank Transfer details** (account name, sort code, account number, reference note) a Pay Later event's payment-request email falls back to - folded in from the old standalone "Payment Requests" tab, which no longer exists; the email template itself is edited from Settings > Email instead (see below).

**Stripe Checkout (since 2.3.1):** card payment is real, in-plugin Stripe Checkout - not a manual link staff paste in. `class-tickets.php` talks to Stripe's REST API directly (`https://api.stripe.com/v1`, no bundled SDK, the same approach `class-updater.php` uses for GitHub) to create a Checkout Session, sending the booking's own id in the session's `metadata` so it can be matched up again afterwards - no new database columns were needed for this. A booking is marked Paid in either of two ways, both checking with Stripe directly rather than trusting anything in a URL: when the visitor is redirected back to the site after paying (`class-tickets-frontend.php::maybe_handle_stripe_return()`, which re-verifies the session against Stripe's API before marking anything paid), or via a webhook - **add `https://yoursite.com/wp-json/lc/v1/stripe-webhook` as an endpoint in your Stripe dashboard**, listening for `checkout.session.completed`, and paste its signing secret into the Webhook Signing Secret field above. The webhook covers a visitor who pays but closes the tab before being redirected back; either path alone is enough to mark a booking Paid; both are handled the same way if they both fire. A fresh Checkout Session is created every time a payment link is needed (a visitor booking, or staff using "Send a payment request"/"Send again") rather than reusing an old one, since Stripe's own sessions expire after 24 hours anyway.

**Email sending and the payment-request email (since 2.3.1):** `includes/class-mailer.php` handles both of these together:

- **Settings > Email** - a **Type** select decides how this site's emails actually get sent: **Default** (the server's own local `mail()` function, unchanged), **Other SMTP** (enter your mail provider's Host, Port, Encryption, Username and Password - hooks WordPress's `phpmailer_init`, the standard dependency-free way to do this, no bundled mailer library), or, since 2.3.2, a direct API connection to one of a handful of transactional email providers - **SendGrid**, **Mailgun**, **Brevo**, **Postmark**, or **SMTP2GO** - each talking straight to that provider's own REST API with an API key (`wp_remote_post()`, again no bundled SDK), rather than an SMTP connection. Only the fields for whichever Type is currently selected are shown. A shared **From Name**/**From Email** applies whichever Type is chosen. Every password and API key field is never shown on screen again once saved - leave it blank when saving other changes to keep it as it is. A **Send Test Email** button sends a quick test to your own account's email address, so you can confirm it's working before relying on it. An existing site already using "Use SMTP" before 2.3.2 carries on working unchanged - it's read as Type = Other SMTP automatically, nothing needs re-entering.

  Since 2.3.3, this same tab also holds **three collapsible email templates**, each closed until you click its heading to open it: **Payment Request** (what "Send a payment request"/"Send again" sends), **Booking Confirmation** (sent the moment a booking is created already fully paid - a Free booking, or an Add Booking entry marked "Already paid" - never for one still Pending or Payment Requested), and **Payment Confirmation** (sent any time a booking's payment actually goes through - a successful Stripe payment, or staff marking one "Already paid"; for a booking that was already paid the moment it was created, this fires alongside Booking Confirmation, not instead of it - two distinct emails, even at the same moment). Each has its own Subject field and a full WYSIWYG body editor (`wp_editor()`, the same rich-text box used elsewhere in this plugin), with a row of clickable variable buttons above it - event name, event date, ticket type, amount, full name, first name, last name, email, phone, venue name, venue address, online meeting link, organizer name, ticket code, site name, and (Payment Request only) the payment link/bank details block - clicking one inserts it wherever your cursor last was, in the Subject field or the body. Every email this plugin sends is HTML from this version on.



This email is what "Send a payment request" on Add Booking, and "Send again" on the Sold Tickets report, both send.

**Not yet built:** QR code confirmation emails with admin check-in scanning, group ticket types covering several people in one purchase, and season passes/multi-visit passes for recurring events.

## Installation

1. Install the plugin (upload the zip via Plugins -> Add New -> Upload Plugin, or unzip into `/wp-content/plugins/`).
2. Activate **LC Event Calendar**.
3. Go to **LC Calendar > Event Types** and create at least one type - for example "Event" or "Workshop" - with whichever colour suits it. Nothing shows on the calendar until at least one type exists.
4. Test the REST endpoint by visiting `/wp-json/lc/v1/events` directly in a browser; it should return a JSON array (empty until you add some posts).
5. Add a page for your calendar and place `[lc_calendar]` on it.
6. On the single post template for that event type, add whichever of `[lc_next_date]`, `[lc_schedule_rule]`, `[lc_upcoming_dates]` or `[lc_upcoming_events]` you want, in whatever layout suits the site.
7. Add posts under your new event type(s). Each post's own Schedule box picks One-time (set Start Date/End Date) or Recurring (set Schedule Type and fill in the fields that appear - see the team guide below).
8. Make sure every post has a Featured Image set, since it's used in the calendar hover tooltip (unless turned off in Calendar Customizer).
9. Test one of each schedule type in use on both the calendar and the single-post shortcodes.
10. Optionally, visit **LC Calendar > Calendar Customizer** to adjust colours and tooltip behaviour to suit the site.

## Upgrading from 1.x (ACF removed in 2.0.0)

Version 2.0.0 removed the ACF Pro dependency entirely and replaced it with native WordPress meta boxes on the post edit screen. If you're updating a site that was running 1.x with ACF Pro active, single-value fields carried over automatically (same post meta keys either way); only the "Specific dates" session list needed re-entering, since ACF's Repeater stored each session differently.

## Upgrading from 2.x (Event Types replace the fixed Event/Workshop post types in 2.2.0)

Version 2.2.0 is a bigger change: the plugin no longer ships two fixed post types (`event`, `workshop`). Instead, **you create your own event types** from the new Event Types admin page, each becoming its own post type. This means:

- After updating, go to **LC Calendar > Event Types** and recreate whichever types you need (an "Event" type and/or a "Workshop" type, or your own names).
- Any posts that existed under the old hardcoded `event`/`workshop` post types are **not** automatically migrated to a new type. They stay in the database but are inaccessible in wp-admin unless a type with a matching post type slug is recreated. If you need to keep old content, recreate the type(s) before deleting anything, and check whether your old posts reappear under it.
- The old `lc_event_calendar_colors` filter and `lc_event_calendar_skip_post_type_registration` filter no longer do anything; use the Calendar Customizer and Event Types admin pages instead.

**2.2.2 note:** event type slugs no longer get an `lc_` prefix - a new type's slug is now whatever you type into the Slug field (e.g. `workshops`, not `lc_workshops`). Types created before 2.2.2 keep their existing `lc_`-prefixed slug and URLs untouched; this only changes what a *new* type's slug looks like.

**2.2.9.2 note:** one-time vs recurring moved from the event type to each individual post (Event Types no longer has this setting at all). Nothing changes for existing content when you update: every existing post keeps behaving exactly as its type used to say, automatically, until you next save that post - at which point its Schedule box's own choice (which defaults to matching what the type used to say) is what's saved from then on. New posts start as One-time by default; switch to Recurring on the post itself if needed.

## Auto-updates

**Releasing a new version (since 2.3.8):** change the version number in `lc-event-calendar.php` (both the `Version:` header and `LC_EVENT_CALENDAR_VERSION`, which must match), add a `= x.y.z =` section to the `readme.txt` changelog, and push to `main`. The GitHub Action in `.github/workflows/release.yml` then builds `lc-event-calendar-x.y.z.zip` and publishes it as a Release tagged `x.y.z` (no "v"), with that changelog section as the notes. Pushing without changing the version publishes nothing, and a version that's already released is skipped. Sites see the update within about 12 hours (or straight away via Settings > Updates > Check for updates now), and install it by themselves if **Enable auto-updates** is switched on for LC Event Calendar on the Plugins page. Version numbers must always go up, or sites won't see the update.


This plugin isn't on WordPress.org, so without any extra setup, updating it on a live site means deactivating, deleting and re-uploading a new zip every time, and losing update notices entirely. `includes/class-updater.php` fixes that using WordPress's own "Update URI" plugin header (built into core since WP 5.8), pointed at a GitHub repo's Releases. No bundled third-party library, and nothing calls out to anywhere except GitHub's API.

Once it's set up, a site with this plugin installed shows a normal "Update available" notice on the Plugins page, with a one-click update, exactly like a WordPress.org plugin. You can also check **LC Calendar > Settings > Updates** at any time to see what's on GitHub and download it directly - see below.

New releases can take up to 12 hours to appear on a site, since the GitHub response is cached to avoid hitting the API on every admin page load. To check immediately instead of waiting, use the **Check for updates now** button on **LC Calendar > Settings > Updates**, or the **Check for updates** link on this plugin's row on the Plugins page (next to Deactivate) - either clears the cache and asks GitHub right away.

**LC Calendar > Settings > Updates** (the Updates tab, formerly its own "Updates" page - since 2.2.4 for the diagnostic data, moved into Settings in 2.2.5, simplified in 2.2.9.8) shows the installed version; the latest published version on GitHub and its release date, both linked straight to the release, with a plain-English newer/up-to-date/ahead verdict; when it was last checked; and, if nothing was found, why (no release published yet for that repo, a wrong repo slug, or a network/API error). A **Update now** button links straight to that release's zip - download it and install the normal way, via Plugins > Add New > Upload Plugin. (Versions 2.2.6 through 2.2.9.7 had a one-click "Update now" button that installed directly, plus a technical Troubleshooting panel for diagnosing WordPress's own update-cache mechanism; both were removed in 2.2.9.8 to keep this page simple - the underlying `get_latest_release_info()`/`get_latest_download_url()` methods in `class-updater.php` are still there if a one-click installer is ever wanted back.)

**Update now:** installs the newer GitHub release inside WordPress, with nothing to download: it uses WordPress core's own `Plugin_Upgrader`, the same code as uploading a zip over an installed plugin, and reactivates the plugin if it was active. Greyed out when the site is already up to date. The Plugins page's own update link and WordPress auto-updates work too.

**The Plugins page's own separate "update available" notice** still relies on WordPress's own cached update list (filled in by its native "Update URI" mechanism), since that's WordPress's own UI, not this plugin's. As of 2.2.8, this plugin defends that cache against the most common cause of it dropping this plugin's entry found in practice - Advanced Custom Fields' own updater rewrites the whole cached list every time it's read. This plugin re-checks and reinserts its own entry immediately after, at the latest possible filter priority, so it survives regardless of what else touches that cache.

**One-time setup:**

1. Create a GitHub repository for this plugin (public is simplest; see "Private repos" below if it needs to stay private).
2. Push this plugin's code to it (`git init`, `git add .`, `git commit`, add the GitHub remote, `git push`).
3. Install this build on each client site once, the normal way (upload the zip, activate). From here on, updates are automatic.

`includes/class-updater.php`'s `repo_slug()` already defaults to `'loose-connections/lc-event-calendar'`, so step 3 above is normally all that's needed. Only edit that default if this exact plugin is ever pushed to a different GitHub repo entirely - a single client site can point at a different repo without touching this file at all, via the `lc_event_calendar_github_repo` filter shown under "Private repos" below.

**Shipping a new version, from then on:**

1. Bump the `Version` header in `lc-event-calendar.php` (and `LC_EVENT_CALENDAR_VERSION`), commit, push.
2. Build the zip the same way as always (zip the `lc-event-calendar` folder).
3. On GitHub, create a **Release** with a tag matching the version (`1.0.2`, or `v1.0.2` - both work), and **attach the built zip to the release as an asset**. This last step matters: the updater specifically looks for an attached `.zip` file, because its internal folder is already named `lc-event-calendar` and installs cleanly. A release with no attached zip is ignored (sites simply won't see an update for it), rather than risking a broken auto-generated archive.
4. Sites pick up the new version within the cache window (up to 12 hours), or immediately via either "Check for updates" button/link described above.

**Private repos:** if the repo can't be public, generate a fine-grained GitHub personal access token with read-only access to that repo's contents, and set it per site via the `lc_event_calendar_github_token` filter (in a small site-specific snippet or mu-plugin, never committed into this plugin's own repo):

```php
add_filter( 'lc_event_calendar_github_token', function () {
    return 'github_pat_xxxxxxxxxxxx';
} );
```

## Site integrations (Settings > Integrations)

Useful for a site moving off an older snippets-based "What's On" build, but every option is generic, blank or off by default, and changes nothing on a site until someone fills it in. Everything here can also be done in code with a filter; a value saved on the page is applied through the same filter at priority 5, so a developer's own filter at the default priority 10 still runs afterwards and has the final say.

- **Elementor date ordering.** Elementor's "Date" order on a Loop Grid/Carousel only ever means the publish date. List a Query ID (one per line or comma-separated, e.g. `start-date-order`), then type the same text into that widget's Query > Query ID field (not the CSS ID field under Advanced). The widget is then sorted by `lc_event_start_date`, earliest first. Recurring posts have no single start date; they stay in the widget and sort after the dated ones rather than disappearing. A leading `#` is stripped automatically. Filter: `lc_event_calendar_order_query_ids` (array of IDs).
- **"Upcoming" tag.** Off by default. When on, every post of every event type carries an "upcoming" term while it still has a date to come: a one-time post until the end of its end date (or start date if it has no end date), a recurring post while it has any future session. Use it to filter a Loop Grid/Carousel to upcoming or past events. Either let the plugin register its own taxonomy (`lc_event_status`, term `upcoming`, attached to every event type), or point it at a taxonomy and term the site already has (for example `event-status` / `upcoming`), in which case nothing new is registered. Re-checked on every save, by a daily cron, and for the whole site whenever these settings are saved. Filter: `lc_event_calendar_event_status` (array with `enabled`, `register`, `taxonomy`, `term`).
- **Calendar links.** Clicking a calendar entry opens that post's own page. A URL entered against an event type sends every entry of that type there instead (e.g. all Workshops to one shared Workshops page). Filter: `lc_event_calendar_event_url` (`$url, $post_id, $post_type`).

### Moving a site over from an older ACF build

Since 2.0.0 this plugin keeps every date in its own `lc_*` post meta and edits it through its own tabbed edit screen, so an older ACF build's data is copied across once, not read in place (ACF stores repeaters and checkboxes in different shapes, and the edit screen saves in the plugin's own format). The plugin itself has no import tool; each site gets a small one-off snippet written for its own field names, run once and then deleted. These snippets are kept with each client's own handover, not in this repository.

1. If the old post types are registered by ACF (ACF > Post Types), a theme or another plugin, switch that registration off first. Event Types refuses a slug another plugin already uses. Removing an ACF post type definition does not delete its posts.
2. Under **LC Calendar > Event Types**, create one event type per old post type with exactly the same slug. The existing posts appear under it straight away.
3. Run the site's import snippet. It should set `lc_schedule_mode` (`one_time` / `recurring`) on every post, plus the matching `lc_*` keys listed on **LC Calendar > Reference**; leave the original ACF values untouched so the old setup keeps working until it's removed.
4. Check a few posts, then delete the snippet and the old ACF setup.

## Event types without their own pages

Some sites only ever list a type's posts together, on one shared page, with no page for each post (for example, Workshops that all live on `/workshops`). On **LC Calendar > Event Types**, edit the type, untick **Individual pages** and enter a **Redirect to** address. Then:

- Every front-end address under that type's slug redirects there with a permanent (301) redirect: each post's own page, anything after it (`/workshop/name/anything/`), the address of an old or deleted post, the type's archive (`/workshop/`), and the plain `?workshop=name` form.
- The type is left out of the site's own search and the WordPress, Yoast and Rank Math XML sitemaps.
- Calendar entries link to the redirect address, and their click popup reads "Find out more" instead of "View event page". A Calendar links address on Settings > Integrations still takes priority for the calendar, if one is set.
- Staff who can edit posts still see previews and Elementor's editor normally; a visitor can't get past the redirect by adding `?preview=true`.

**The listing page moves automatically.** Every type has a listing page (WordPress's "archive" for the post type, which an Elementor Theme Builder template set to "[Type] archive" designs), normally at the type's slug (`/workshop/`). When individual pages are switched off, it moves to the plural (`/workshops/`) with nothing to set up, which is usually where an ACF post type's archive already lived, so an existing archive template keeps showing at the same address. That listing is left alone (everything else under the slug, including `/workshop/`, redirects there), shows every post with no paging, and is where visitors and calendar entries are sent unless **Redirect to** says otherwise. A slug already ending in "s" keeps its listing where it is. If an ordinary page already uses the plural address, the listing takes its place.

**Redirect to** is optional; leave it blank to use the listing page. Ticking the box again restores normal pages straight away.

## Showing dates without times

Each post's Schedule tab has a **Show times** checkbox, ticked by default. Untick it for an event whose times don't matter to visitors: `[lc_next_date]`, `[lc_upcoming_dates]` / `[lc_upcoming_events]` and `[lc_schedule_rule]` then show dates only, and the calendar's hover tooltip leaves the time out. The times stay saved and still decide the order. Stored as `lc_show_time` (`0` hides; missing or `1` shows, so posts saved before this option keep their times).

## Shortcodes reference

| Shortcode | Where to use | What it shows |
|---|---|---|
| `[lc_calendar]` | Once, on the main What's On page | Full FullCalendar month grid + list view toggle, showing every event type |
| `[lc_schedule_rule]` | On a single post page | Plain-text recurrence pattern (e.g. "Every Tuesday" / "2:00PM - 4:00PM" / date range). Only outputs anything for a Recurring post set to Repeats weekly / Repeats monthly |
| `[lc_next_date]` | On a single post page | Just the single next upcoming date, plain text (no box), same styling as `lc_schedule_rule`. An event that ends on a later day shows as a range ("Tuesday, 1 June 2027 - Thursday, 3 June 2027"). `only="date"` shows just the date and `only="time"` just the time (nothing if the post's Show times is unticked), combined with `show` as needed. `layout="inline"` puts date and time on one line ("Thursday, 5 August 2027, 9:00AM") and `layout="lines"` puts the time underneath; without it, Calendar Customizer > Date & Time > "Date and time layout" decides. `show="start"` or `show="end"` gives only the start or only the end date and time, so they can be placed and styled separately (extra classes `lc-next-date-block--start` / `--end`); `show="end"` outputs nothing if there's no end date |
| `[lc_upcoming_dates limit="6"]` | On a single post page | Full boxed list of every upcoming date, one by one. Works for one-time and any recurring schedule type; an event ending on a later day shows as a date range |
| `[lc_upcoming_events limit="6"]` | On a single post page | Functionally identical to `lc_upcoming_dates`, just a separate tag name so it can be used independently |
| `[lc_location]` | On a single post page | The post's Location tab as plain text, so it takes on the styling of whatever it sits in (e.g. an Elementor icon box title, via the Shortcode dynamic tag). Venue then address by default; `show="venue"`, `show="address"`, `show="website"` (venue website link) or `show="link"` (an online event's meeting link; optional `text="..."` for the link wording). Online events show "Online". Outputs nothing when that part is empty |
| `[lc_calendar_variables]` | Anywhere (usually a private/staff-only page) | A reference table of every shortcode, your current event types, the CSS custom properties, and the post meta keys this plugin uses - the same content as **LC Calendar > Reference** in wp-admin |

The four per-post shortcodes accept an optional `post_id` attribute; without it they default to whichever post the shortcode sits on (works correctly inside a shared single template applied across every event type).

A typical single-post layout: `[lc_next_date]` near the top as a highlight, `[lc_schedule_rule]` beneath it if it's a recurring post, then `[lc_upcoming_dates]` or `[lc_upcoming_events limit="10"]` further down for the full list.

## Day-of-week numbering convention

This build deliberately uses **Monday = 1 ... Sunday = 7** everywhere (matching PHP's native `DateTime::format('N')`), not the JavaScript default of Sunday = 0 ... Saturday = 6. This applies to both the "Days of the Week" checkbox and "Which Day" select on a post's Schedule box when set to Recurring. The only place a conversion to the JS/FullCalendar Sunday = 0 convention happens is inside the REST endpoint when building the `daysOfWeek` array for FullCalendar (via `% 7`) - don't change this convention without also updating that line.

The Schedule Type field stores plain lowercase text, never numbers: exactly one of `dates`, `recurring_weekly`, or `recurring_monthly`.

## Team quick-reference (for whoever adds dates day to day)

A plain-English guide for non-technical staff adding/updating posts, no code involved.

Every post's **Schedule** box starts with a One-time/Recurring choice (this is set on the post itself, not the event type - a new post always starts as One-time, whichever type it's under).

**One-time:** just set Start Date and, optionally, End Date. Add a Short Description in the **Details** box above it for the tooltip.

**Recurring**, which Schedule Type to pick:
- **Specific dates** - for hand-picked individual dates (a term's worth of sessions, a one-off run, anything irregular). Safe default if unsure.
- **Repeats weekly** - runs the same day(s) every week, indefinitely or until a known end date.
- **Repeats monthly** - runs on a pattern like "the first Saturday of every month".

**Specific dates:** Set Schedule Type, then under Session Dates click "Add Date" and fill in Start/End for each session. Add more rows any time, including for future terms, on the same post - no need to create a new post.

**Repeats weekly:** Set Schedule Type, tick every day it runs on, set Start Time/End Time, set Recurring From, leave Recurring Until blank unless there's a known end date. It then keeps appearing automatically, nothing further to do.

**Repeats monthly:** Same as weekly, but set Which Week (First/Second/Third/Fourth/Last) and Which Day instead of ticking days.

**General notes:** Switching a post between One-time and Recurring, or changing Schedule Type, just switches which fields are shown; it doesn't delete data in the other sections, so it's safe to try a different option and switch back. If a post stops running, unpublish/trash it as normal, no other cleanup needed.

## Known gotchas (do not reintroduce)

- **JS-in-PHP-string interpolation:** the original snippets-based build kept the calendar's JavaScript inside a PHP double-quoted string via `wp_add_inline_script()`, where a literal `$` followed by `{` or a variable-looking name would silently break the snippet through PHP variable interpolation. This plugin avoids that failure mode entirely by keeping the JS as a real static file (`assets/js/calendar.js`) with no PHP inside it at all; per-site values (the REST URL, colours) are passed in via `wp_localize_script()` instead. If this file is ever edited, there's simply no PHP-interpolation risk to worry about - but don't reintroduce inline `wp_add_inline_script()` PHP-string JS without the same caution.
- **Old ACF data is copied once, never remapped at read time:** every read site in this plugin uses its own `lc_*` meta keys and formats. Don't reintroduce a per-site field-name remapping layer (an earlier, never-released patch built against 1.1.0 had one); ACF stores repeaters as a row count plus `{repeater}_{i}_{sub_field}` rows and checkboxes as strings, so a remap would need format conversion at every read and the edit screen would still save in the plugin's own shape. Copy once with a site-specific snippet instead (see "Moving a site over from an older ACF build").
- **Elementor date ordering keeps recurring posts:** a plain `meta_key` + `orderby => meta_value` makes WP_Query require that key, silently dropping every recurring post (no `lc_event_start_date`). `class-elementor-order.php` uses a named EXISTS / NOT EXISTS clause and a `posts_orderby` tweak so undated posts sort last instead.
- **FullCalendar v6 button spacing:** use `margin-inline-start`, not `margin-left`, when spacing toolbar buttons - FullCalendar v6 uses the logical CSS property for RTL support.
- **Toggle button "jump" on click:** always give every button state (active and inactive) the same border width (`1px solid transparent` as baseline) so nothing shifts by a couple of pixels on click.
- **Tooltip image not full width:** WordPress's theme-level `img { max-width:100%; height:auto; }` reset overrides custom tooltip image sizing unless `!important` is added to `width`, `max-width` and `height` on `.lc-event-tooltip img`.
- **Post type slugs are capped at 20 characters:** WordPress post type names are limited to 20 characters in the database. `class-event-types.php`'s `validate_slug()` checks a staff-entered slug against this limit, WordPress's reserved query-var names, and any slug already in use, before it's ever passed to `register_post_type()`. Don't bypass this when creating types programmatically.
- **A type's slug never changes once created:** the Slug field is read-only when editing an existing type, so existing posts and URLs are never silently broken by an edit. Only the Display Name can be changed afterwards. To use a different slug, delete and recreate the type (losing its posts unless recreated with matching content).
- **Deleting a type's posts also deletes their images:** `delete_type( $post_type, true )` removes each post's featured image and any media uploaded directly to it (via `wp_delete_attachment()`) before deleting the post itself - `wp_delete_post()` alone leaves attachments behind. `count_posts()` queries the database directly rather than `wp_count_posts()`'s cache, so a type's Posts count on the Event Types page is always current, even for a new type that happens to reuse an old slug.
- **A post's Schedule mode has a read-only fallback for old content:** `LC_Event_Calendar_Event_Types::get_schedule_mode( $post_id )` is the only correct way to ask whether a post is One-time or Recurring. It reads the post's own `lc_schedule_mode` meta first; only if that's never been saved (a post created before 2.2.9.2, not yet re-saved) does it fall back to the post's event type's old type-wide setting, and only a brand new `auto-draft` post defaults to One-time outright. Don't read the event type's `mode` field directly to decide a post's schedule - it's kept only for that fallback and is no longer authoritative for anything.
- **A booking's "Event Date" is never freehand:** `LC_Event_Calendar_Shortcodes::get_upcoming_sessions( $post_id, $limit )` (public since 2.2.9.3) is the one place that computes a post's actual dates, for the calendar, a post's own page, and the Add Booking form's Date dropdown alike - don't let a booking's event_date be set to anything that didn't come from this list (or, for a one-time post, the post's own Start Date), or the report's Event Date column can end up showing a date the event never actually ran on.
- **The Description tab saves into `post_content` via `wp_update_post()`, not a meta key:** `class-event-editor.php`'s `save_description()` calls `wp_update_post()` from inside its own `save_post` handler, which would otherwise trigger that same handler again (a `save_post` recursion loop) - it un-hooks its own callback immediately before that call and re-hooks it straight after. If this method is ever changed, keep that remove/add pair around the `wp_update_post()` call, or use the `wp_insert_post_data` filter instead, which doesn't have this problem at all.
- **No `editor` support, and no post type ever gets it back:** since 2.2.9.9, event types don't declare `editor` support (`class-event-types.php`) and `use_block_editor_for_post_type` is also explicitly filtered to `false` for every one of them, so WordPress renders no content editor box of its own, block or classic - the Description tab is the only way to edit that content now. Don't add `editor` back to `supports` without also revisiting that filter, or a native (and redundant) content box will reappear alongside the Description tab.
- **A ticket's Payment mode decides its button, not its price:** since 2.2.9.9, `LC_Event_Calendar_Tickets::get_payment_mode( $post_id )` (Free/Pay Later/Online Payment, set on the event's own Payment tab) is what decides which single action button `[lc_ticket_booking]` shows and what `payment_status` a booking gets - a ticket type's own Price field no longer has any effect on that. `get_payment_mode()` defaults anything never explicitly set to Pay Later (the closest match to the pre-2.2.9.9 automatic behaviour), so don't change that default without checking it doesn't silently start marking existing paid events as Free.
- **A Free event's ticket-type Price fields are disabled, not just hidden - and that's what zeroes them:** since 2.3.0, `event-editor.js` disables every `lc_ticket_type_price[]` input while Payment mode = Free. Disabled fields are never submitted, so `class-tickets-admin.php::save_meta_box()`'s existing `$prices[$index] ?? 0` fallback already saves every row as £0.00 without any change to that method - but `class-tickets.php::zero_out_prices( $post_id )` (called from `class-event-editor.php::save()` whenever Payment mode resolves to Free, always after ticket types are saved thanks to its priority-20 hook) forces it at the database level too, so a stale non-zero price can never survive JS being disabled or a tampered submission. If ticket type saving is ever reworked, keep both halves - the disabled input and the server-side zero-out - since neither alone is reliable on its own.
- **`'pending'` vs `'requested'` payment_status - don't collapse them:** `'pending'` ("will pay later") is set automatically by a front-end Pay Later/Online booking, and is also one of the three choices staff can pick in Add Booking. `'requested'` ("Send a payment request", since 2.3.0) only ever comes from Add Booking - it means staff have already asked for the money, `'pending'` means nobody has yet. Both show as money outstanding, just with different Sold Tickets labels ("Pending" vs "Payment Requested") - don't merge them into one status or that distinction is lost.
- **Stripe booking IDs live in Checkout Session `metadata`, not a database column (since 2.3.1):** rather than add new columns to track which Stripe session belongs to which booking, `create_stripe_checkout_session()` sends the booking's own id as `metadata.lc_booking_id` on the session itself, and both the return-URL handler and the webhook read it back from there. This is why `DB_VERSION` didn't need bumping for Stripe. A fresh session is created every time a payment link is needed rather than storing/reusing one - don't add a "last session id" column as a shortcut, since Stripe's own sessions expire after 24 hours anyway and would need regenerating regardless.
- **Never trust the redirect back from Stripe on its own:** `maybe_handle_stripe_return()` (`class-tickets-frontend.php`) re-fetches the Checkout Session from Stripe's own API (`retrieve_stripe_checkout_session()`) and checks its `payment_status` before marking a booking Paid - it never marks a booking paid just because `lc_stripe=success` is present in the URL, since that query string is easy to fabricate. The webhook handler is the same: it verifies `Stripe-Signature` (`verify_stripe_signature()` in `class-rest-api.php`, hand-rolled HMAC-SHA256 over `{timestamp}.{raw body}` compared with `hash_equals()`) before trusting anything in the payload.
- **Gallery items are typed, and legacy galleries are read, not migrated:** since 2.3.1, `lc_event_gallery` post meta is a JSON array of `{type:'image', id}` / `{type:'video', url, video_id}` items rather than a flat list of attachment IDs. `class-event-editor.php::get_gallery_items()` is the only place that should read this meta - it transparently treats a bare legacy integer as an image item, so a gallery saved before 2.3.1 keeps displaying correctly with no migration script, and is only rewritten into the new format the next time that post's Gallery tab is saved. Don't read `lc_event_gallery` directly anywhere new without going through this normalizer.
- **API-provider email bypasses SMTP/PHPMailer entirely - don't expect `phpmailer_init` to fire for it:** since 2.3.2, `class-mailer.php::maybe_send_via_api()` hooks WordPress core's `pre_wp_mail` filter (5.7+), which - when an API provider Type is selected - short-circuits `wp_mail()` before it ever builds a PHPMailer instance or fires `phpmailer_init`. This is why the shared From Name/Email is applied two different ways depending on the Type: `wp_mail_from`/`wp_mail_from_name` filters for Default/SMTP (which do reach PHPMailer), but read directly from settings inside each `send_via_*()` method for the API providers (which never do). If a new provider or feature is ever added here, keep that split in mind - a filter hooked only on `phpmailer_init`/`wp_mail_from` simply won't run for an API-provider send.
- **The Email Type select replaced a boolean "Use SMTP" checkbox - old installs are migrated on read, not on save:** `class-tickets.php::get_email_settings()` translates a pre-2.3.2 `smtp_enabled` flag into `type = 'smtp'` (or `'default'`) every time it's read, rather than running a one-off migration that rewrites the stored option. Don't remove that fallback thinking it's dead code just because new saves always write a `type` value directly - a site that hasn't touched this tab since before 2.3.2 is still relying on it.
- **Booking Confirmation and Payment Confirmation can both fire for the same booking, on purpose:** since 2.3.3, a booking created already Paid (a Free event, or Add Booking's "Already paid") triggers both `LC_Event_Calendar_Mailer::send_booking_confirmation()` and `send_payment_confirmation()` one after another, at the same moment - this was a deliberate choice (confirmed via AskUserQuestion) rather than an oversight: they're two conceptually distinct emails ("your booking exists" and "we've been paid"), and it was judged better to let them overlap for an already-paid booking than to add extra logic suppressing one of them. If a site finds this two-email moment surprising, the fix is a wording/off-switch decision for whoever configures the templates, not a bug to silently work around here.
- **Every email this plugin sends is HTML now, and that has to reach both send paths:** since 2.3.3, all three templates are edited as WYSIWYG (`wp_editor()`) and sent via `LC_Event_Calendar_Mailer::send_html_email()`, which passes an explicit `Content-Type: text/html` header to `wp_mail()`. For the Default/SMTP path this is all that's needed - WordPress reads that header itself. For the API-provider path (SendGrid/Mailgun/Brevo/Postmark/SMTP2GO), `maybe_send_via_api()` never sees that header directly on the PHPMailer object (there isn't one), so `headers_are_html()` inspects the raw `$atts['headers']` wp_mail() was called with and passes the result down to each `send_via_*()` method, which picks the HTML field/content-type instead of the plain-text one. Adding a fourth template, or any other `wp_mail()` call this plugin should send as HTML, needs to go through `send_html_email()` (or pass the same header itself) or it will render as one long unformatted line through an API provider.
- **The Description tab's `wp_editor()` and Short Description share one panel (since 2.3.1):** `class-event-editor.php` now renders `class-meta-boxes.php::render_details_box()` (Short Description's own field, plus its own `wp_nonce_field()`) directly inside the Description tab's panel, above the `wp_editor()` call, rather than as a separate tab. This works fine - a nonce field only needs to be present in `$_POST` on save, not independently visible - but if the Description tab is ever restructured, keep that render call (and its nonce) somewhere in the saved form, or Short Description will silently stop saving.
- **Elementor needs its own `'elementor'` support flag - WordPress's `show_in_rest`/`public` aren't enough on their own:** since 2.3.4, `class-event-types.php::build_post_type_args()` includes `'elementor'` in the `supports` array passed to `register_post_type()`. This is Elementor's own documented mechanism (separate from anything WordPress core checks) for a post type to appear under "Edit with Elementor" and in Theme Builder display conditions, without a site admin having to manually tick it on Elementor > Settings > General > Post Types for every event type staff create. Removing this flag doesn't break anything visibly until someone tries to use Elementor on an event - don't drop it while simplifying the `supports` array.
- **Elementor Pro's Theme Builder has its own, separate post type list - the `'elementor'` supports flag above doesn't reach it:** the 2.3.4 fix only made event types work with the plain "Edit with Elementor" link on an individual post. Elementor Pro's Theme Builder - the "Add New Template" post-type picker and every "Single"/"Archive" Display Conditions screen ("Where do you want to display your Template?") - needs its own separate integration. Two attempts are in the codebase: `class-event-types.php::add_to_elementor_pro_post_types()` (2.3.5) hooks an `elementor_pro/utils/get_public_post_types` filter reported in user forum threads, kept because it's a harmless no-op on any Elementor Pro version that doesn't read it, but it isn't part of Elementor's own developer documentation and didn't reliably work in practice. `register_elementor_conditions()` (2.3.6) is the fix that actually matters, confirmed against Elementor's own developer docs (`developers.elementor.com/docs/theme-conditions/`) rather than a forum guess: it hooks `elementor/theme/register_conditions` and, for every stored event type, registers a proper condition class (`includes/class-elementor-condition.php`, `LC_Event_Calendar_Elementor_Condition`, extending Elementor Pro's own `Condition_Base`) under Elementor's built-in `'singular'` condition group - the same mechanism Elementor uses internally for its own Post/Page/Media entries. **`class-elementor-condition.php` is deliberately never `require_once`'d from the main plugin file the way every other `includes/*.php` file is** - its `extends` clause references a class that only exists when Elementor Pro is active, so loading it unconditionally would be a fatal "class not found" error on every page of a site without Elementor Pro. It's only ever `require_once`'d from inside `register_elementor_conditions()`, which itself only ever runs because Elementor Pro fired the action that calls it. Don't move that file into the main plugin file's require list, however tempting it looks next to the others. **Every method `LC_Event_Calendar_Elementor_Condition` overrides needs the exact return type Elementor's own base class declares (since 2.3.7, fixing a bug in 2.3.6's first version):** `get_type(): string`, `get_name(): string`, `get_label(): string`, `check( $args ): bool` - matching Elementor's own "Simple Example" developer doc exactly. `Condition_Base` declares these as abstract methods with those return types, so an override missing one fails with a PHP fatal error ("Declaration ... must be compatible with ...") the moment Elementor tries to use it - which, on a site with `display_errors` off (most production sites), shows nothing on screen at all, just a silent gap in the PHP error log and Event never appearing in the condition list. `register_elementor_conditions()` also wraps its own body in try/catch (`\Throwable`, not just `\Exception` - a signature mismatch is a PHP `Error`, not an `Exception`) and logs via `error_log()` rather than letting a future Elementor Pro contract change take down Theme Builder, or wp-admin more broadly, for every other post type too. If event types still don't appear after installing a version with this fix, the PHP error log (not necessarily anything visible on screen) is the first place to check.

## File structure

```
lc-event-calendar/
├── lc-event-calendar.php              Main plugin file (header, bootstrap, activation hooks)
├── includes/
│   ├── class-event-types.php          Event type storage + dynamic post type registration; switches off Gutenberg for every event type; since 2.3.1 also the Event Types admin list's extra columns (Nearest Date, Schedule, Location, Organizer, Price, Attendees); since 2.3.4/2.3.5/2.3.6 also every Elementor integration point (the 'elementor' supports flag, both Theme Builder attempts)
│   ├── class-elementor-condition.php  (since 2.3.6) One Theme Builder "singular" display condition per event type - lazily loaded only from class-event-types.php::register_elementor_conditions(), never from the main plugin file, since it extends a class that only exists when Elementor Pro is active
│   ├── class-meta-boxes.php           Schedule + Short Description fields/save logic (rendered from class-event-editor.php's Description tab since 2.3.1, not its own tab)
│   ├── class-event-editor.php         The unified tabbed "Event Details" box (since 2.2.9.9) - Payment mode, Description (+ Short Description since 2.3.1), Gallery (images + video since 2.3.1), Organizer (+ photo since 2.3.1), Location (+ online Meeting Link since 2.3.1), and pulls in the Schedule/Tickets tabs above
│   ├── class-rest-api.php             GET /wp-json/lc/v1/events; since 2.3.1 also POST /wp-json/lc/v1/stripe-webhook
│   ├── class-calendar-customizer.php  Calendar Customizer settings storage
│   ├── class-calendar.php             FullCalendar enqueue, [lc_calendar]
│   ├── class-shortcodes.php           The four per-post shortcodes
│   ├── class-updater.php              Self-hosted auto-updates via GitHub Releases
│   ├── class-admin-pages.php          The LC Calendar admin menu (Event Types, Customizer, View Calendar, Reference, Settings - Payment (Stripe + bank transfer details, since 2.3.3) and Email (Type select + three collapsible WYSIWYG templates, since 2.3.3) tabs included)
│   ├── class-tickets.php              Ticketing data layer - database tables, ticket type storage, booking creation, capacity tracking, per-event Payment mode, Stripe settings + Checkout Session creation/retrieval (since 2.3.1), email delivery settings (since 2.3.1) and the three email templates (Payment Request/Booking Confirmation/Payment Confirmation, since 2.3.3)
│   ├── class-tickets-admin.php        Ticketing admin UI - the Tickets fields (rendered from the Payment tab since 2.2.9.9), each event type's Sold Tickets admin page, and (since 2.3.1) the "Send again" resend handler
│   ├── class-integrations.php         Settings > Integrations storage, applied through the lc_event_calendar_order_query_ids / _event_status / _event_url filters
│   ├── class-elementor-order.php      Sorts chosen Elementor Loop Grid/Carousel Query IDs by event start date
│   ├── class-event-status.php         "Upcoming" taxonomy auto-tagging (own taxonomy or an existing one), save hook + daily cron
│   ├── class-single-pages.php         Per-type "Individual pages" switch: redirects, search/sitemap exclusion, calendar link
│   ├── class-tickets-frontend.php     [lc_ticket_booking] - the public front-end booking form and its submission handling; since 2.3.1 also the Stripe "Pay Now with Card" redirect and the customer's return from Stripe
│   └── class-mailer.php               (New in 2.3.1) Email delivery - Default/SMTP via phpmailer_init, plus direct API sending (SendGrid/Mailgun/Brevo/Postmark/SMTP2GO, since 2.3.2) via pre_wp_mail - and all three email templates (since 2.3.3): Payment Request (Stripe link or bank transfer details, decided automatically per event), Booking Confirmation and Payment Confirmation, all sent as HTML
├── assets/
│   ├── css/
│   │   ├── calendar.css               Calendar grid/list styling + tooltip
│   │   ├── shortcodes.css             Per-post shortcode styling
│   │   ├── admin-meta-boxes.css       Schedule/Short Description field styling (session repeater, disabled-field grey background, etc.)
│   │   ├── event-editor.css           The tabbed "Event Details" box's own styling (tabs, Gallery grid + video items since 2.3.1, Organizer photo picker since 2.3.1)
│   │   └── tickets-frontend.css       [lc_ticket_booking] front-end form styling
│   └── js/
│       ├── calendar.js                FullCalendar init, fetch, tooltip, click-through
│       ├── admin-meta-boxes.js        Schedule/Short Description/Tickets field show/hide, session + ticket-type repeaters
│       ├── event-editor.js            Tab switching, Location Online/Physical toggle (+ Meeting Link since 2.3.1), Payment tab (Free stashes/zeroes ticket Price fields, Online Payment Stripe warning), Gallery media picker (+ video URLs since 2.3.1), Organizer photo picker (since 2.3.1)
│       └── tickets-frontend.js        Reserved for [lc_ticket_booking] front-end JS (currently unused - its one action button is decided server-side by Payment mode)
├── readme.txt                         Standard WordPress plugin readme
└── README.md                          This file
```

## Default calendar colours

| Setting | Default | Used for |
|---|---|---|
| Text colour | `#111827` | Body/heading text, weekday header background |
| Light background | `#F3F4F6` | Card/list-item backgrounds |
| Border colour | `#E5E7EB` | Grid borders |
| Button hover colour | `#1D4ED8` | Toolbar button hover state |
| Accent colour | `#F97316` | Today's date, active Calendar/List toggle |
| Today highlight tint | `rgba(249, 115, 22, 0.08)` | Today's cell background wash - set via a colour picker + opacity slider, not typed rgba() text |
| Font size | Medium | Small/Medium/Large preset scaling the calendar's text, previewed live on the Sizes tab |
| Date style | `14 September 2026` (`j F Y`) | Six more styles available (ordinal day, short month, slash and dash formats) - each shown with a live example on the Date & Time tab |
| Time style | 12-hour (`2:00PM`) | Also available: 12-hour with a space (`2:00 PM`), and 24-hour (`14:00`) |

Change any of these from **LC Calendar > Calendar Customizer**. Each event type's own accent colour (used for its events on the calendar itself) is set separately on **LC Calendar > Event Types**.
