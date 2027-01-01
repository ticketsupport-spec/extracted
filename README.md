# Membership Manager with QR Codes

A WordPress plugin for complete membership management with QR code check-ins.

## Member portal redirects and caching

Registration and the portal show links instead of automatically redirecting
members to login, the dashboard, or a corrected member-specific URL. Members
must click the link to continue. Redirects that prevent duplicate form
submissions remain in place.

Portal responses and requests carrying a member session request private,
no-store caching and set `DONOTCACHEPAGE`. Configure the web server, CDN, and
any page-cache plugin to bypass member portal pages and requests with the
`mmgr_session` cookie: a cache that serves a response before WordPress runs
cannot be controlled by the plugin. Purge any previously cached portal pages.
Server and other plugin redirects are outside this plugin's control.

## Admin unread messages

In **Memberships → Messages**, **SHOW ALL UNREAD** displays every unread incoming
admin message, including archived conversations, older messages and messages from
deleted members. Opening this list does not mark messages as read.
**MARK ALL READ** asks for confirmation, then marks all incoming admin messages
read for all administrators. It preserves existing read timestamps and does not
mark outgoing admin messages or member-to-member messages read.

## Paid event tickets

In **Memberships → Edit Member**, use **Event Tickets** to assign paid,
complimentary or reserved tickets, then save the member. Uncheck an event to
remove its paid or complimentary ticket. Upcoming active events with ticket sales enabled are available;
already-assigned tickets remain editable even if ticket sales are turned off.
Past and inactive event records are retained.

Members see **Your upcoming events** below the **Download** button in **Your
Digital Membership Card**, with ticket-style cards showing each prepaid event's
title, date, time, and **PAID** badge. Couples show **ADMIT TWO**; other account
types show **ADMIT ONE**. In **Memberships → Settings → Dashboard Ticket Artwork**,
upload or select separate top and bottom images, then click **Save Ticket Artwork**.
Images scale to the ticket width without cropping. Remove either image and save
to restore its default ticket edge. Ticket payment is independent of membership
payment. Marking an event ticket paid automatically adds the member to its
**Going** list without duplicating an existing RSVP. Existing paid tickets for
upcoming active events are also added when upgrading. Paid ticket holders see
**YOU ARE GOING** instead of **BUY TICKETS**, even after ticket sales close.
Removing a paid ticket does not remove the member's RSVP.

In **Upcoming Events & Advertising → Edit Event**, set **Ticket Limit (People)**.
Use `0` for unlimited availability. Each couple uses two places; other tickets
use one. Paid, complimentary and reserved tickets count, but Going RSVPs alone do not.
At the limit, **BUY TICKETS** becomes a non-clickable **SOLD OUT** on the member
dashboard and Events page. A couple also sees SOLD OUT when only one place is
left. Direct ticket-page links hide payment instructions when sold out. Admin
ticket assignments cannot exceed the limit; existing tickets remain valid if
the limit is lowered.

In **Memberships → Add / Edit Member**, enable **VIP Event Access** and save.
VIPs automatically receive **VIP COMP'D** tickets and Going RSVPs for all active
upcoming events, including events created later and events not selling tickets.
VIPs may exceed capacity, but their places count toward the limit for others.
Automatic grants are logged as zero-dollar COMPs, never sales. VIP status does
not pay or renew membership. Removing VIP revokes only automatic upcoming
tickets (including inactive events); purchased/manual COMP tickets, past
tickets, RSVPs and audit history are retained.

In **Upcoming Events & Advertising → Edit Event**, set **PAID TICKET HOLDER
NOTE** to share an address or other private details. The note appears only on
that event's paid card under **Your upcoming events**, not in advertisements,
the Events listing, or the Buy Tickets/payment page. Removing the member's paid
ticket hides the note, even if their membership is paid or they remain Going.
Leave the field blank to show no note.

### Cash-at-door reservations

In **Memberships → Edit Member**, check the event, select **Reserve — cash due
at door**, and save. The reservation holds a place and snapshots the current
ticket price; it is not recorded as revenue. The member's ticket shows the
amount due and the event's editable **RESERVED TICKET HOLDER NOTE**. New events
use the default cash-at-door and no-show message; existing events use it until
the note is changed.

Administrators see a red payment-due popup during member check-in, including
unpaid reservations for past events. An unpaid reservation cannot be admitted
using the event-ticket scanner until payment is recorded. After collecting cash,
open the member's account, check **Record cash payment**, and save. This records
the reserved amount as a sale, even after the event. An outstanding reservation
cannot be removed, and its event cannot be deleted, until it is settled.

### Admin sales and complimentary access

**Memberships → Add / Edit Member** records newly paid memberships (including
new accounts) and newly assigned paid event tickets in a separate account
transaction ledger. Paid tickets use the event's configured price for the
account's membership level; a couple price is charged once, not per person.
No historical sales are guessed or backfilled.

For a free membership, choose **COMP membership — 1 month free** or **12 months
free**, then save. This sets paid access, method `COMP`, amount `$0`, and dates
from today's WordPress-local date through the selected calendar term, clamped
to the last day of the destination month when needed. It replaces current dates
rather than extending an existing term. Ordinary saves retain COMP status.
For an event, check its ticket and select **COMP — free ticket** before saving.
It grants the same admission and Going RSVP as a paid ticket, without charging.
Existing paid/COMP tickets retain their status; revoke and reassign deliberately
if a different grant is required. Reserved tickets are settled as described above.

The member's **Account transaction log** and **Accounting**
(`admin.php?page=membership_logs`) clearly show **COMP'D TICKET** /
**COMP'D MEMBERSHIP**, dates, administrator ID, and zero amount. The logs page
includes account transaction pagination and a separate full-history CSV with
amounts, methods, event/member IDs and audit descriptions. Paid sales contribute
to today's/month's revenue; COMPs do not. Neither sales nor COMPs create visits
or inflate attendance. Deleting visits leaves account audit history intact.

Normal resaves do not create another sale. Correcting paid membership dates or
amounts does not record another payment or change the payment method. Use
**Record a new paid membership / renewal** to explicitly record another payment
(including converting a COMP to paid), using **Amount Paid** and the entered
dates. An unpaid-to-paid transition is recorded automatically. Membership and
ticket changes are committed together with their audit records or rolled back
on failure. Removing a ticket logs revocation, not a refund, and preserves RSVPs
and historical account transactions. These actions require administrator
permission and a valid form nonce.

Atomic grants require InnoDB storage. New ticket/RSVP tables explicitly use
InnoDB; older ticket/RSVP/event tables using another engine are converted before the
transaction starts. If engine verification or conversion fails, the account
save is refused rather than granting access without a durable audit record.
This ledger records the Add / Edit Member workflow; other pre-existing payment
collection handlers retain their existing logging behavior.

## Event check-in status

The attendee list separately shows event-specific ticket use and same-day
membership check-ins. Ticket use is recorded when staff admit a ticket for a
selected event. Same-day check-ins include accepted membership scans and
recorded visits on the event date in the WordPress site time zone, including
older records. These are not linked to individual events and may appear for
multiple events on the same day; they do not prove that a ticket was used.
Earlier scans without a recorded visit cannot be recovered if they were not
saved. Scanning does not record a payment or replace payment confirmation.

## Couples account upgrades

Single, male, and female members can use **Upgrade to a Couples Account** on
their portal **Profile** page. The partner's first name, last name, and date of
birth are required; partners must be at least 18. A configured **Couple** or
**Couples** membership level is required.

Paid accounts receive a visible admin note stating that **$20.00 is owed at the
next visit**, shown to administrators during QR check-in. Unpaid accounts receive
no upgrade debt or payment change. Existing payment records, membership dates,
and QR codes are preserved. Staff can hide the reminder in **Edit Member** after
collecting payment.

### Converting a couples account back to single

In **Memberships → Edit Member**, use **Convert to single** to keep either the
current primary member or the partner. Select a configured single membership
level (Single, Male, Female, Single Male or Single Female), check the retained
person's name, sex and date of birth in the form, then save. The selected person
becomes the primary member and all partner fields are cleared. No second account
is created.

The existing account ID, QR code, history, tickets and payment records stay with
the account; conversion alone does not charge or refund anything. Shared contact
details, login and profile content are unchanged. Review those details and reset
the password if the departing person should no longer have access.

## Bio update tracking

Open **Memberships → Bio Updates**, directly below **BIO Fields**, to review
member changes to community aliases, bios, profile photos, custom BIO fields
(including images), bio gallery photos and orientation selections. Each saved
change keeps dated before/after values. Unchanged saves do not create updates.
Tracking starts on installation; existing profiles are not backfilled.

The badge counts unviewed updates, shared across all administrators. Opening
the page marks only its displayed updates viewed; other pages and changes made
afterward remain unread. The badge disappears at zero and returns after a new
change, on the next admin page load. History remains available after viewing.
Profile changes and their history are saved together; a tracking failure is
reported rather than silently saving an untracked change.
This requires InnoDB membership storage; legacy BIO value, gallery and selection
tables are converted to InnoDB before saving.

Removing a gallery photo removes it from the member's profile but retains its
uploaded file for the administrator's before/after history. This history is
restricted to administrators with `manage_options`; uploaded images retain the
site's existing upload URL access rules. Passwords, private notes and chemistry
answers are not copied into this content-moderation history.

## Forum administration

Open **Memberships → Forum Posts**, directly below **Forum Topics**, to review
discussion posts, including hidden posts and photos. The menu badge counts posts
not yet viewed by an administrator. Opening the page marks only its displayed
posts as read for all administrators; posts on other pages or arriving afterward
remain unread. The badge disappears when no unread posts remain. Counts update
on the next admin page load. Existing posts initially count as unread.

Use **Edit** to update a message while preserving its edit history, **Delete** to
permanently remove a post and its associated comments, likes, photo references,
reports and edit history, or **Ban from forum** to prevent its author from
posting and commenting. A forum ban does not disable membership or private
messaging, and can be reversed with **Unban from forum**. These actions require
administrator permission and a valid form nonce.

## Plugin Files

### Plugin Root
- `membership-manager-qr/membership-manager-qr.php` – Main plugin file; defines constants, loads core includes, and registers activation hooks.
- `membership-manager-qr/phpqrcode.php` – Third-party QR code generation library.

### Includes (`membership-manager-qr/includes/`)
- `admin-menu.php` – Registers and renders the admin menu pages.
- `admin-messages.php` – Handles admin notice messages.
- `ajax-handlers.php` – AJAX action handlers for front-end and admin requests.
- `auth-functions.php` – Authentication and permission helper functions.
- `database.php` – Database table creation and upgrade logic.
- `email-functions.php` – Email notification functions.
- `member-portal-functions.php` – Core functions for the member portal.
- `member-portal-shortcodes.php` – Shortcodes used in the member-facing portal.
- `member-portal-styles.php` – Inline styles for the member portal.
- `messaging-functions.php` – Internal messaging system functions.
- `qr-generator.php` – Wrapper functions for generating member QR codes.
- `shortcodes.php` – General-purpose shortcodes.
- `styles.php` – Admin and front-end stylesheet enqueuing.
- `code_of_conduct.txt` – Code of conduct text displayed to members.

### Includes – Admin Pages (`membership-manager-qr/includes/admin/`)
- `add-edit-member.php` – Add and edit member form logic.
- `events-page.php` – Events management admin page.
- `forum-topics.php` – Forum topics admin page.
- `levels-page.php` – Membership levels admin page.
- `logs-page.php` – Activity logs admin page.
- `members-page.php` – Members list and management admin page.
- `messages-admin.php` – Messaging admin page.
- `pages-admin.php` – Plugin pages admin configuration.
- `pages-overview.php` – Overview of plugin-created pages.
- `settings-page.php` – Plugin settings admin page.
- `special-fees-page.php` – Special fees management admin page.
- `special-fees.php` – Special fees calculation functions.
- `visit-logs.php` – Visit/check-in logs admin page.
