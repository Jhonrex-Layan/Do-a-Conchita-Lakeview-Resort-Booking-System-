# Doña Conchita Hotel – Hotel Room Booking System

PHP 8 + MySQL (InnoDB) + Bootstrap 5, built to the GROUP 1 development plan. Runs on XAMPP (Windows/Mac/Linux).

## Run it locally (XAMPP)
1. Copy the `hotel-booking` folder into `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel. (Check `php.ini` has `extension=fileinfo` and `extension=pdo_mysql`, both on by default.)
3. Open `http://localhost/hotel-booking/install.php`, enter your administrator name, email and password, and click Install. This creates the database `conchita_booking`, all 12 rooms, prices and settings.
   (Alternative: import `database/schema.sql` in phpMyAdmin, then add a user with a `password_hash()` value yourself.)
4. Guest site: `http://localhost/hotel-booking/` · Sign in (guests and staff): `http://localhost/hotel-booking/login.php` · Staff-only page: `http://localhost/hotel-booking/admin/login.php`
5. If your MySQL has a root password or a different port, edit `config/config.php`.

The pages use Bootstrap, FullCalendar and Google Fonts from CDNs, so the browser needs internet access.

## Sign in and guest accounts
- **One sign-in page** (`login.php`): staff emails go to the admin area, everyone else to their guest account. `register.php` creates a guest account.
- **Guest accounts** give: details pre-filled when booking, a *My bookings* page (`account/index.php`) with status and online cancellation, *My details* + password change (`account/profile.php`), and the option to attach an earlier booking by reference + phone/email.
- **Sign in is required before booking** (`'require_login_to_book' => true` in `config/config.php`). Guests who click *Book* are sent to sign in or register, then returned to their booking with the dates kept. Set it to `false` to let people book without an account. Staff walk-in/phone bookings and *Find my booking* are not affected.
- **Upgrading an existing install:** nothing to import. The first page you open creates the `customers` table and the `bookings.customer_id` column automatically (`app/Schema.php`). `database/schema.sql` already includes both for fresh installs.
- Guest and staff passwords are hashed, failed sign-ins lock the account for a few minutes, forms are CSRF-protected, and `next=` redirects only go to pages inside this site.
- Not included yet: "forgot password" by email. A guest who forgets their password can still find a booking with its reference number, and staff can help at the front desk.

## Guest self-service on a booking (Find my booking / My bookings)
- **Change dates or room** (`edit_booking.php`): for Pending or Confirmed bookings until the day of check-in. The guest can pick another room, dates, guests, extra beds and breakfast. Rooms that are taken for the chosen dates are greyed out, the price is recalculated live (with the difference to the current total), and the server re-checks availability inside a transaction. A Confirmed booking stays Confirmed; a changed extra-bed request goes back to staff for approval. Every change is written to the status history and the activity log.
- **Cancelling needs a reason**: the guest chooses a reason and, for "Other", must write a short real explanation (10 to 150 characters, not gibberish). It is checked on the server, saved in `bookings.cancel_reason`, added to the status history and shown to staff on the booking page.
- **Scan and send the ID**: the booking form has *Scan ID with camera* only (live camera with a frame guide, needs https or localhost); there is no *Take a photo* or *Upload a picture* button. An ID is required to send a request. From *Find my booking* the guest can send a new picture until it is verified, and must do so when it was rejected (the ID then returns to Pending review).
- **Staff ID check is final**: once an ID is Verified or Rejected, the *Mark ID as verified* / *Reject* buttons are disabled and the server refuses a second decision (also blocks double clicks). A rejected ID is reviewed again only after the guest sends a new picture.
- The `bookings.cancel_reason` column is added automatically the first time any page loads (`app/Schema.php`).

## Navigation
Guest site: top menu with icons and a clear current page, breadcrumbs, a 4-step booking progress bar, quick-link tiles on the home page, a footer menu, and a bottom tab bar on phones (Home · Rooms · Book · Bookings · Account). Admin: grouped sidebar with icons and counters for pending bookings and extra-bed requests, a top bar with breadcrumb, search and *New booking*, and a menu that closes when you tap outside it (press `/` to jump to search).

## Look and feel (design system)
The guest site, sign-in pages and admin area share one design (from the "Guest Home" design file): **Fraunces** for headings, **Geologica** for text, **Fragment Mono** for prices and booking references, an oxblood primary (`#6A071C`) with a brass accent, 12–24 px rounded surfaces and Material Symbols icons. Light and dark themes both follow it.
- **All colours, fonts and radii are tokens at the top of `assets/css/app.css`** (`--oxblood` = primary, `--paper` = background, `--surface*`, `--ink`, `--muted`, `--line`, …). Change a token there and every page follows.
- **Icons:** pages still write `<i class="bi bi-name">`; the *ICONS* section at the bottom of `app.css` maps each name to a Material Symbols icon. To use a new icon, add one `.bi-name::before { content: "material_symbol_name"; }` line there.
- **Guest layout pieces:** `views/header.php` (utility strip + sticky header), `views/footer.php`, `index.php` (hero with search dock, quick links, facts, room cards, how booking works).
- The sunset photo backdrop from before is now **off** (the design uses a plain surface). To bring it back, add `class="bg-photo"` to `<html>` in `views/header.php`.

## Rooms (pre-loaded)
| Floor | Rooms |
|---|---|
| 2nd | 1 Superior · 2 Matrimonial · 3 Matrimonial · 4 Superior · 5 Matrimonial · 6 Presidential Suite |
| 3rd | 7 Superior · 8 Matrimonial · 9 Matrimonial · 10 Superior · 11 Matrimonial · 12 Presidential Suite |

Matrimonial ₱1,500 (2–4 guests) · Superior Room ₱2,500 (2–4, balcony) · Presidential Suite ₱5,500 (4–10). Free breakfast: 2 persons (Matrimonial/Superior Room), 4 (Presidential Suite). Extra beds: Matrimonial and Superior Room up to 2, Presidential Suite up to 5, and extra beds or extra breakfast can be requested even for a party of two. An approved extra bed request cannot be rejected afterwards. Extra bed ₱150, extra breakfast ₱150 per person per day (both configurable under Rates & settings).

## Price rule
`Total = (room rate × nights) + extra beds + additional breakfast (+ other charges, tax, service charge)`.
Example: Matrimonial, 2 nights, 3 guests, 1 extra bed, breakfast for 3 → 3,000 + 150 + 300 = **₱3,450**.
Assumptions: extra bed is charged once per stay (switch to per night in settings); guests above the room's base capacity must have enough extra beds (e.g. 3 guests in a 2–4 room need 1).

## Booking workflow and statuses
Guest sends request (name, phone, ID photo) → reference `HB-YYYYMMDD-XXXX`, status **Pending Verification** → staff views the ID, marks it Verified → **Confirmed** (or Rejected) → **Checked in** → **Checked out** (shown as *Completed*). Also Cancelled and No-show. Confirming is blocked until the ID is verified.
Policy for pending requests: a Pending booking **holds its room** so nobody else can request the same dates. It expires automatically after 48 hours (setting) if not verified.
Room status today (dashboard): Available / Pending Verification / Reserved / Occupied / Under Maintenance, computed from bookings and maintenance blocks.

## Security notes
Passwords hashed (`password_hash`), login lockout, CSRF tokens, prepared statements (PDO), output escaping, session hardening and idle timeout. ID pictures are validated (extension, real MIME, size, dimensions), saved under random names in `storage/ids/` (blocked by `.htaccess`, never linked) and shown only through `admin/id_view.php` to signed-in staff, with each view logged. Double-booking is prevented inside a database transaction with a row lock on the room.
For real use: serve over HTTPS and keep `storage/` outside the web root if you can.

## Structure
`app/` classes (BookingService, Pricing, Auth, Account, Schema, Upload…) · `views/` layouts · `admin/` staff pages · `api/` JSON endpoints (quote, availability, calendar) · `database/schema.sql` · `account/` guest account pages · `assets/` css/js/images (logo included).
Room photos are illustrations (`assets/img/room-*.svg`); replace with real photos by changing the files or `room_categories.photo_url`.
