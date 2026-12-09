# Amara Bookings

A booking website for **Amara Beauty Lounge**, a hair, makeup and nails salon in Wuse 2, Abuja. Customers pick a service, choose a date and book one of the free time slots. Prices are in naira (₦).

It is built on **WordPress + Elementor (free)** with the lightweight **Hello Elementor** theme. All booking logic lives in a custom plugin, `amara-bookings`, written from scratch in PHP. No third-party booking plugins are used.

**▶ Live site:** https://amara-beauty-lounge.onrender.com (free Render instance: the first visit after it has been idle takes about a minute)

**▶ Try it as admin:** [Open in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/bazibaziaghan/amara-bookings/main/site/blueprint.json)

[![Deploy to Render](https://render.com/images/deploy-to-render-button.svg)](https://render.com/deploy?repo=https://github.com/bazibaziaghan/amara-bookings)
WordPress Playground runs the real PHP site in your browser. It takes about 30 seconds to start, you are signed in as admin, and each visit starts from a fresh copy.

---

## Screenshots

| Home | Services & Prices |
|---|---|
| ![Home page](docs/screenshots/home.jpg) | ![Services and prices](docs/screenshots/services.jpg) |

| Booking (mobile) | Confirmation (mobile) |
|---|---|
| ![Booking form on a phone](docs/screenshots/booking-mobile.jpg) | ![Booking confirmation with WhatsApp button](docs/screenshots/confirmation-mobile.jpg) |

| Gallery | Admin: bookings |
|---|---|
| ![Gallery](docs/screenshots/gallery.jpg) | ![Admin bookings screen](docs/screenshots/admin-bookings.jpg) |

---

## Features

**The site (Elementor + Hello Elementor)**
- **Pages:** Home, Services & Prices, Gallery, Book an Appointment, Contact. They are built mobile first, because most visitors are on phones.
- **Home:** a hero section with a "Book now" button, 3 featured services, client reviews, opening hours and the location.
- **Services & Prices:** grouped by Hair, Makeup and Nails, each service with its duration and price. The list comes from the plugin, so prices are edited in one place.
- **Light pages:** the plugin only loads its CSS and JS on pages that use it, the script loads with `defer`, and gallery images are lazy-loaded with responsive sizes (`srcset`).

**The plugin (`amara-bookings/`)**
1. **Services:** a custom post type `amara_service` with duration and price meta fields, plus a Hair / Makeup / Nails category taxonomy.
2. **Bookings table:** created on activation with `dbDelta()`, with a schema version so the table upgrades when the plugin is updated.
3. **Settings page:** its own admin menu with opening hours per weekday, slot interval, the salon's WhatsApp number, the notification email and the booking page.
4. **Booking form:** the `[amara_booking_form]` shortcode. The customer picks a service, then a date, then sees only the free time slots.
5. **REST API:**
   - `GET /wp-json/amara/v1/availability?service_id=&date=` returns the free slots.
   - `POST /wp-json/amara/v1/bookings` creates a booking.
6. **No double bookings:** this is enforced on the server, even when two people submit at the same moment.
7. **After booking:**
   - a confirmation screen with a **"Send to the salon on WhatsApp"** button (a `wa.me` link with the details pre-filled);
   - emails to the salon and to the customer, sent with `wp_mail()`.
8. **Admin bookings screen:** built on `WP_List_Table`.
   - Today's bookings are listed first.
   - Filter by date and status.
   - Mark bookings confirmed, completed or cancelled, one at a time or in bulk.
9. **Elementor widget "Amara Book Now Card":** shows a service's price and duration with a book button. In the Elementor editor you pick the service and set the button text, colours and title typography.
10. **Clean uninstall:** `uninstall.php` drops both tables and deletes the options.

---

## How the availability logic works

The logic is in `includes/class-amara-availability.php`, method `get_free_slots( $service_id, $date )`:

1. **Validate.** The service must be published. The date must be a real `Y-m-d` date, not in the past, and at most 90 days ahead.
2. **Opening hours.** Look up the weekday's hours in the settings. If the salon is closed that day, there are no slots.
3. **Walk the day.** Start at opening time and step forward by the slot interval (for example 30 minutes). A start time is offered only if all four checks pass:
   - the whole service fits before closing time (`start + duration <= close`);
   - it is not in the past (today: at least 30 minutes from now);
   - it does not overlap any pending, confirmed or completed booking that day. Two ranges overlap when `start < other_end && end > other_start`;
   - cancelled bookings don't count, so cancelling frees the slot.

Times are handled as minutes since midnight (`09:30` → `570`), which keeps the arithmetic simple. The salon is treated as one chair, so one appointment at a time.

### Stopping double bookings

The browser is never trusted. When a booking is submitted:

1. `find_free_slot()` **recalculates** the free slots on the server and checks that the requested start time is one of them. This also blocks past dates, closed days and times outside opening hours.
2. `Amara_Booking_Repository::create_if_free()` takes a **per-date lock** by inserting a row into the `wp_amara_locks` table. The lock key is that table's `PRIMARY KEY`, so if two requests insert the same key at once, the database lets exactly one succeed. The other waits and retries.
3. While holding the lock, it **checks again** for overlapping bookings, inserts the new one, then releases the lock in a `finally` block.
4. The second customer's request then sees the first booking and gets `409 Conflict`. The form shows a message and reloads the free times.

Tested by sending 3 identical requests at the same time: **one `201 Created`, two `409 Conflict`.** The lock works on MySQL/MariaDB and on SQLite (which WordPress Playground uses).

---

## Security measures

| Area | What the plugin does |
|---|---|
| **Nonces** | The service meta box uses `wp_nonce_field()` and `wp_verify_nonce()`. Settings use `settings_fields()` through `options.php`. Admin status links use `wp_nonce_url()` and `check_admin_referer()`. Bulk actions use `bulk-bookings`. The public booking endpoint requires a `wp_rest` nonce in the `X-WP-Nonce` header. |
| **Capabilities** | Every admin page and action checks `current_user_can( 'manage_options' )`. Saving service meta checks `edit_post` for that specific post. |
| **Sanitising input** | Input is cleaned with `absint`, `sanitize_text_field`, `sanitize_email`, `sanitize_textarea_field` and `sanitize_key`, plus custom time and phone checks. Meta and settings are registered with sanitize callbacks, so WordPress cleans them on every write. |
| **Escaping output** | All output goes through `esc_html`, `esc_attr` or `esc_url` (and their `_e` / `__` variants). The JavaScript only writes server data with `textContent`, never `innerHTML`. |
| **SQL** | Every query uses `$wpdb->prepare()`, with `%i` for table names (WordPress 6.2+), or the `$wpdb->insert()` / `update()` / `delete()` helpers. |
| **REST API** | Typed argument schemas (`type`, `pattern`, `required`) and a real `permission_callback` on the write route. |
| **Spam** | A hidden honeypot field. |
| **Direct access** | Every PHP file starts with `defined( 'ABSPATH' ) \|\| exit;`. |

The code follows the WordPress Coding Standards: tabs, Yoda conditions, `amara_` prefixes, one class per file named `class-*.php`, and docblocks on every function.

---

## Project structure

```
amara-bookings/                     ← the plugin (copy this into wp-content/plugins)
├── amara-bookings.php              plugin header, constants, boot, activation hooks
├── uninstall.php                   drops tables + options
├── includes/                       core logic, no HTML
│   ├── class-amara-plugin.php          singleton that loads and wires every class
│   ├── class-amara-activator.php       dbDelta tables, default settings, upgrades
│   ├── class-amara-settings.php        settings defaults, getters, sanitising
│   ├── class-amara-service-cpt.php     "service" post type, taxonomy, meta box
│   ├── class-amara-booking-repository.php  all booking SQL + the per-date lock
│   ├── class-amara-availability.php    free-slot algorithm
│   ├── class-amara-rest-controller.php REST routes
│   └── class-amara-notifier.php        emails + WhatsApp link
├── admin/
│   ├── class-amara-bookings-admin.php      menu + status actions
│   ├── class-amara-bookings-list-table.php WP_List_Table
│   └── class-amara-settings-page.php       Settings API page
├── public/
│   ├── class-amara-booking-form.php    [amara_booking_form]
│   ├── class-amara-shortcodes.php      [amara_services_menu], [amara_opening_hours]
│   ├── js/amara-booking-form.js        vanilla JS, no jQuery
│   └── css/amara-public.css            mobile-first styles
└── elementor/
    ├── class-amara-elementor.php       registers category + widget
    └── widgets/class-amara-book-now-card-widget.php

site/
├── setup.php               builds the demo site: services, Elementor pages, menu, photos, sample bookings
├── build-blueprint.mjs     packs the plugin + setup.php into a Playground blueprint
├── blueprint.json          generated; the live demo loads this
└── serve.mjs               tiny local launcher used for testing
Dockerfile                  Apache + PHP 8.3 + WordPress image (used by Render)
render.yaml                 Render Blueprint: one free Docker web service
deploy/                     start script, .htaccess and php.ini for the image
docs/
├── INTERVIEW-QUESTIONS.md  likely interview questions with answer notes
└── screenshots/
```

---

## Run it locally with LocalWP

1. Install [LocalWP](https://localwp.com/) and click **+ → Create a new site** (PHP 8.x, the preferred environment is fine).
2. Click **Go to site folder** and copy the `amara-bookings` folder into `app/public/wp-content/plugins/`.
3. Click **WP Admin**, then:
   - go to **Appearance → Themes → Add New**, then install and activate **Hello Elementor**;
   - go to **Plugins → Add New**, then install and activate **Elementor**;
   - activate **Amara Bookings**. Activation creates the tables.
4. Go to **Settings → Permalinks**, choose **Post name** and save.
5. **Optional, to build the whole demo site in one step:** in LocalWP, click **Open site shell** and run:
   ```bash
   wp eval-file /path/to/site/setup.php
   ```
   This creates the services, the 5 Elementor pages, the menu, the gallery photos and a few sample bookings.
6. **Or set it up by hand:**
   - add services under **Services**;
   - set the hours under **Amara Bookings → Settings**;
   - put `[amara_booking_form]` on a page and choose that page as the **Booking page** in the settings.

**Email:** LocalWP catches outgoing email. Open **Tools → Mailpit** in LocalWP to see the salon and customer emails.

**Rebuilding the live demo:** run `node site/build-blueprint.mjs`, then commit `site/blueprint.json`.

---

## Hosting it on a real PHP server (Render)

The repo includes a `Dockerfile` that runs the site the way WordPress normally runs: Apache + PHP 8.3 serving WordPress. The database is SQLite (WordPress's official [SQLite integration](https://wordpress.org/plugins/sqlite-database-integration/)), so no separate MySQL server is needed.

- **When the image is built,** it installs WordPress, Hello Elementor, Elementor and `amara-bookings`, then runs `site/setup.php`. That builds the pages, services, gallery photos and sample bookings.
- **When the container starts,** `deploy/start.sh` puts in the public web address and sets the admin password from the `ADMIN_PASSWORD` environment variable.
- **Every push is tested** by `.github/workflows/docker.yml` on GitHub Actions. It builds the image, loads every page, books a slot (expects `201`), then books the same slot again (expects `409`).

**To deploy:** click **Deploy to Render** above, sign in with GitHub and click **Apply**. Render reads `render.yaml` and creates a free web service.
- The admin password is generated for you. Find it under the service's **Environment** tab, then sign in at `/wp-admin` as `admin`.
- On the free plan the site sleeps after 15 minutes without visitors; the next visit takes about a minute to wake it.
- Each restart or deploy starts again from the built-in demo data. For a real salon, use a paid instance with a persistent disk, or MySQL.

---

## Credits

- Gallery photos are free-licence stock photos from [Unsplash](https://unsplash.com/), credited under each image on the Gallery page. The real salon would replace them with its own work.
- The reviews and contact details are sample content.

## License

GPL-2.0-or-later, the same licence as WordPress.
