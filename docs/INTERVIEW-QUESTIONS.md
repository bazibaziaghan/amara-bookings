# Likely interview questions

These are the 5 questions an interviewer is most likely to ask about this code. Each has notes for your answer and the file to point to. Practise saying each answer out loud in about a minute.

---

### 1. How do you stop two customers booking the same slot at the same time?

- **The problem:** checking "is it free?" and then inserting are two separate steps. If two requests both check before either one inserts, both pass the check, and you get a double booking. This is called a race condition.
- **The fix, in `Amara_Booking_Repository::create_if_free()`:**
  - take a **lock per date** by inserting into `wp_amara_locks`, where the lock key is the `PRIMARY KEY`;
  - the database guarantees only one insert of the same key succeeds, so only one request can hold the lock;
  - while holding the lock, check for overlaps again, insert the booking, then release the lock in `finally`.
- **Defence in depth:** before that, `find_free_slot()` recalculates the free slots on the server, so a tampered request (past date, closed day, odd time) is rejected anyway.
- **Proof:** firing 3 identical requests at once gave one `201 Created` and two `409 Conflict`.
- **If asked about alternatives:**
  - MySQL `GET_LOCK()`, or `SELECT … FOR UPDATE` inside a transaction. Both are MySQL-specific; the lock table also works on SQLite (WordPress Playground).
  - A unique index on `(booking_date, start_time)`. That only catches identical start times, not overlapping ranges.

### 2. Walk me through how the free time slots are calculated.

- **File:** `Amara_Availability::get_free_slots()`.
- **Steps:**
  1. validate the service and the date;
  2. read that weekday's opening hours;
  3. step from opening time by the slot interval;
  4. offer a start time only if the service ends by closing time, the time isn't in the past, and it doesn't overlap a booking.
- **Overlap test:** `start < other_end && end > other_start`.
- **Times are minutes since midnight**, which makes the maths easy.
- **Cancelled bookings don't block slots.**
- **The REST endpoint** `GET /amara/v1/availability` just calls this method. The form calls it with `fetch()` whenever the service or date changes.

### 3. How did you secure the plugin?

Go layer by layer:
- **Nonces** against CSRF, on every form and admin action. For the REST endpoint, a `wp_rest` nonce in the `X-WP-Nonce` header.
- **Capabilities:** `manage_options` for admin screens, and `edit_post` when saving service meta.
- **Sanitise input:** `absint`, `sanitize_text_field`, `sanitize_email`, plus registered meta and settings with sanitize callbacks.
- **Escape output** at the last moment: `esc_html`, `esc_attr`, `esc_url`. The JS uses `textContent`, never `innerHTML`.
- **SQL:** every query uses `$wpdb->prepare()`, with `%i` for table names.
- **Extras:** a honeypot against spam, and an `ABSPATH` check at the top of every file.
- **Key phrase:** "sanitise on input, escape on output, verify intent with nonces, verify permission with capabilities."

### 4. Why a custom database table instead of storing bookings as posts with meta?

- **Bookings are structured, relational data.** We query them by date, time range and status all the time.
- **With post meta,** every condition is another `JOIN` on `wp_postmeta`, times are stored as strings, and you can't index `(booking_date, status)`.
- **A custom table** has real `DATE` and `TIME` columns, an index on `(booking_date, status)`, and simple, fast SQL for the overlap check.
- **Services are the opposite:** they are content the salon edits (title, description, image), so a custom post type gives the editor, revisions, the REST API and Elementor support for free. Use the right tool for each.
- **Why `dbDelta()`:** it compares the SQL with the live table and adds missing columns and indexes. The `amara_db_version` option makes it run again after an update, because activation hooks don't run on updates.

### 5. How does the Elementor widget work, and what happens if Elementor isn't installed?

- **The class** extends `\Elementor\Widget_Base` and implements:
  - `get_name`, `get_title`, `get_icon` and `get_categories`;
  - `register_controls()`, which adds a service select, button text, switchers, and style controls whose `selectors` let Elementor write the CSS;
  - `render()`, which outputs the escaped HTML and links to the booking page with `?service=ID`, so the form pre-selects that service.
- **It is registered** on the `elementor/widgets/register` hook. The widget file is only `require`d inside that hook, because `Widget_Base` only exists once Elementor has loaded.
- **Without Elementor,** those hooks never fire, so nothing breaks. The shortcodes, REST API and admin all keep working.
- **`get_style_depends()`** tells Elementor to load the plugin's CSS only on pages that use the widget.

---

**Good follow-up questions to prepare for:**
- Why a singleton plugin class?
- Why `register_activation_hook` must be called from the main file.
- How you would add multiple stylists, so each one has their own availability. Answer: a `staff_id` column, and run the overlap check per staff member.
- How you would test this. Answer: PHPUnit with the WordPress test suite for `get_free_slots()`, plus the concurrent request test.
