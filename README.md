# 🥬 KimFresh

## A story about kimchi, cold chain, and the long road to the customer

A jar of kimchi does not care that it is late.

It cares that the back of the delivery van is warm. It cares that the sensor
stopped reporting halfway through the trip. It cares that the driver marked the
order delivered without a photograph. KimFresh exists because those small
failures are how good food becomes wasted food.

This repository is the story of one order — and the machinery that keeps that
order honest from the retailer's first tap to the driver's final photo.

---

## Prologue: the three characters

KimFresh is really three characters working one shift together.

1. **The ESP32 in the delivery box.** A small microcontroller with a
   temperature/humidity probe. It watches the kimchi, stores readings when
   Bluetooth drops, and wakes up again when the phone comes back.
2. **The Flutter app in the driver's and retailer's hands.** One app, two
   roles. Retailers order and track. Drivers receive deliveries, read the
   sensor, send GPS, and upload proof of delivery.
3. **The PHP backend behind the curtain.** A hand-written MVC application with
   a MySQL database, an admin dashboard, and an API that refuses to trust a
   request just because it knows a driver ID.

The story only works when all three trust the same facts.

---

## Chapter 1: an order is born

A retailer opens the app and chooses **Retailer**. The app asks the backend for
the product catalogue. The backend asks the database. The product list comes
back with prices, stock, and photo URLs.

The retailer builds a cart and places an order. The backend checks:

- the store is open,
- the request has enough stock,
- the line items are sane,
- and the caller is a real, authenticated retailer.

The order begins as `pending`. It is not a promise yet. It is a request.

---

## Chapter 2: the admin says yes

On the web dashboard, an admin sees the pending order. The admin approves it.
The database reserves stock and creates a delivery record. KimFresh then looks
for the nearest available driver — or waits for one to come online.

The driver's phone receives the assignment. The driver taps **Start Delivery**.
GPS pings begin flowing to the backend. The retailer can watch the route without
ever seeing another retailer's order.

This is where the old version of KimFresh used to get careless. The API trusted
whatever `driver_id` or `retailer_id` the phone sent. Anyone who guessed an ID
could read someone else's delivery. That door is now closed.

---

## Chapter 3: the cold chain speaks

The ESP32 broadcasts readings over Bluetooth:

```text
T:4.2C H:71.8%
```

The app parses them, shows the live temperature, and queues each reading for
the backend. If the phone loses Bluetooth, the ESP32 keeps the readings in
LittleFS. When the phone returns, it asks for the stored log and sends the
readings with their original timestamps.

The backend accepts a reading only when:

- the caller is an approved driver,
- the delivery belongs to that driver,
- the values are physically plausible,
- and the timestamp is inside the accepted window.

The sensor log is private. A retailer can see the log for their own order. A
driver can see the log for their own deliveries. Somebody else's order is a
404.

---

## Chapter 4: proof, or it did not happen

The driver arrives, takes a photo, and uploads it. The backend checks that the
file is really an image, stores it outside the public web root, and records the
delivery as complete. The retailer then loads that photo through an
authenticated endpoint — not through a public `/uploads` URL.

The original version stored proof photos where anyone could request them. The
new version treats a delivery photo like a receipt: private by default, visible
only to the retailer, the assigned driver, or an admin.

Once a delivery is closed, its proof cannot be silently replaced by a later
upload.

---

## Chapter 5: the night the locks were changed

The security rebuild was not one heroic commit. It was a walk through the
building, checking every door.

### The front door

Every page now passes through a central bootstrap that sends security headers:
CSP, HSTS when HTTPS is active, `X-Frame-Options`, `nosniff`, a referrer
policy, permissions policy, and cross-origin protections. The server stops
advertising PHP, and debug output is off unless explicitly enabled.

### The identity cards

The admin dashboard uses server-side sessions with HttpOnly/SameSite cookies.
Sessions regenerate on login, expire after inactivity, and are checked against
the database on every protected request. A deactivated admin loses access even
if they still hold an old cookie.

The mobile API uses opaque bearer tokens. The token is random, stored only as a
SHA-256 hash in `api_tokens`, expires after a configurable number of days, and
is tied to a live driver, retailer, or admin account. The server ignores
client-supplied identity fields and uses the token's identity instead.

### The paperwork

State-changing admin forms carry CSRF tokens. Logout is POST-only. Passwords
are hashed with `password_hash`; old hashes are rehashed on successful login;
OTP and reset codes are stored as SHA-256 hashes, never plaintext.

### The queue at the door

Login, registration, password reset, OTP verification, routing requests, and
proof-photo uploads are rate-limited in the database. Repeated failures and
rapid uploads cool down instead of becoming an unlimited guessing game.

### The locked filing cabinet

Database credentials, SMTP credentials, and the OpenRouteService key live in
`.env`, not in PHP or Dart source. The mobile app asks the backend to calculate
a route; the backend talks to ORS with the server-side key.

Proof photos live in `storage/uploads/proofs`, which is outside the web root.
Uploads are screened for real image types and capped to a maximum pixel
dimension, and the proof-photo URL is built from a configured application base
URL instead of whatever `Host` header the request sent. Proof photos are served
only through an authenticated endpoint; there is no public `/uploads/proofs`
fallback.

### The quiet clean-up

All POST output is escaped, filter and sort inputs are whitelisted, JSON inside
HTML attributes is encoded, and notification text is escaped before it reaches
`innerHTML`. The old `hash.php` helper and the patch-backup clutter are gone.

---

## Chapter 6: what the finished system can do

- Unified Flutter app for **drivers** and **retailers**
- Role-aware routing and login
- Product catalogue with soft delete and history-preserving restore
- Cart, order placement, approval, rejection, and cancellation
- Nearest-driver assignment and grouped deliveries
- Live GPS tracking
- BLE temperature/humidity monitoring with offline buffering
- Private proof-of-delivery photos
- Admin dashboard with orders, products, drivers, analytics, and activity logs
- PDF and CSV exports
- Rate limits, CSRF protection, token auth, and security headers

---

## Chapter 7: map of the workshop

```text
kimfresh/
├── database/
│   ├── kimfresh.sql              # full demo database
│   ├── schema.sql                # schema-only import
│   └── security_hardening.sql    # DB user, token/rate tables, OTP migration
├── esp32/
│   └── kimchi_monitor/           # NimBLE + Modbus RS485 firmware
├── mobile-apps/
│   └── kimfresh_app/             # unified Flutter app
│       └── lib/
│           ├── screens/          # role selection, orders, maps, sensor UI
│           ├── services/         # API, BLE, GPS queue, notifications
│           └── theme/            # shared visual language
├── php-web/
│   ├── app/                      # controllers, models, views, helpers
│   ├── config/                   # env loader, bootstrap, DB, mail
│   ├── core/                     # Auth, ApiAuth, CSRF, Input, RateLimiter
│   ├── public/                   # the only intended web root
│   │   ├── api/                  # bearer-token mobile API
│   │   ├── css/
│   │   └── index.php             # front controller and auth guard
│   ├── lib/                      # FPDF
│   └── storage/                  # logs, private uploads, archives
├── .env.example                  # copy to .env; never commit real values
├── .htaccess                     # project-root hardening for Apache
└── README.md
```

---

## Chapter 8: setting up the workshop

### 1. Web server and PHP

Use PHP 8.x with Apache, MySQL/MariaDB, `mod_rewrite`, `mod_headers`, and
`AllowOverride All`.

Place the project at:

```text
C:\xampp\htdocs\kimfresh
```

For production, point the virtual host's document root at
`php-web/public` and keep the rest of `php-web` outside the web root. The
project-root `.htaccess` is a safety net, not a substitute for a correct
document root.

### 2. Environment file

```bash
cp .env.example .env
```

Fill in:

- `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
- `KIMFRESH_SMTP_*` and `KIMFRESH_MAIL_FROM`
- `ORS_API_KEY`
- `CORS_ALLOW_ORIGIN` if the site is not `https://kimfresh.shop`

Keep `DB_ALLOW_SCHEMA_UPGRADE=0` in production. Run SQL migrations with a
database administrator account instead of letting the web request alter the
schema.

### 3. Database

Import either:

```text
database/kimfresh.sql    # full demo data
database/schema.sql      # empty schema
```

Then open `database/security_hardening.sql`, replace `CHANGE_ME` with a long
random password, and run it as a MySQL administrator. It creates the
least-privilege `kimfresh_app` account, the token/rate-limit tables, and widens
the OTP columns for hashed codes.

Put the same password into `.env` as `DB_PASS`.

`database/kimfresh.sql` includes demo admin accounts. A schema-only import has
no admin yet, so create the first one before trying to log in. Generate a hash
with PHP:

```bash
php -r "echo password_hash('replace-this-password', PASSWORD_DEFAULT), PHP_EOL;"
```

Then insert it with a MySQL administrator account:

```sql
INSERT INTO admin (name, email, password_hash, is_superadmin, status)
VALUES ('Owner', 'owner@example.com', '<paste-the-hash-here>', 1, 'active');
```

### 4. Storage

Make these directories writable by the web server:

```text
php-web/storage/logs
php-web/storage/uploads
php-web/storage/archive
```

They must not be publicly served. The included `.htaccess` files deny access,
but a correct document root is still the first line of defence.

### 5. Flutter app

```bash
cd mobile-apps/kimfresh_app
flutter pub get
flutter run
```

The API base URL lives in `lib/services/api.dart`. Production currently points
at:

```text
https://kimfresh.shop/php-web/public/api
```

For local development, change both API constants to your computer's LAN
address, for example:

```dart
const String API = 'http://192.168.0.10/kimfresh/php-web/public/api';
const String PHP_API = 'http://192.168.0.10/kimfresh/php-web/public';
```

Use HTTPS for release builds. Android cleartext HTTP is appropriate only on a
trusted development network.

### 6. ESP32

Open:

```text
esp32/kimchi_monitor/kimchi_monitor.ino
```

Install the NimBLE-Arduino library in the Arduino IDE, select the ESP32 board,
and upload. The phone connects to the `Kimchi_Monitor` BLE device; the firmware
buffers readings in LittleFS while disconnected and replays them on request.

---

## Chapter 9: checks before shipping

Server-side syntax:

```bash
find php-web -name '*.php' -print0 | xargs -0 -n1 php -l
```

Flutter analysis:

```bash
cd mobile-apps/kimfresh_app
flutter analyze
```

Health checks worth running on a staging copy:

- `/login` returns 200.
- `/dashboard` without a session redirects to login.
- `/superadmin` as a normal admin returns 403.
- A protected API without a bearer token returns 401.
- A driver token can read only its own deliveries.
- A retailer token cannot read another retailer's order.
- A proof photo URL without a session or token is refused.
- A proof photo URL built from a fake `Host` header still points at the real
  application base URL.
- An uploader that exceeds the proof-photo limit is rejected for being too
  large or too fast.
- Login and registration eventually return 429 after repeated attempts.
- `.env`, `storage/`, `database/*.sql`, and backup archives are not reachable.

---

## Chapter 10: known cliffs

These are real, not decorative:

1. **Rotate the OpenRouteService key.** The old key was embedded in earlier
   source and may still exist in Git history. Removing it from the current files
   does not make a leaked key safe.
2. **Major Flutter packages still need migration.** `fl_chart`,
   `flutter_blue_plus`, `flutter_foreground_task`,
   `flutter_local_notifications`, `geolocator`, `permission_handler`, and
   `connectivity_plus` have newer major versions. They were not force-upgraded
   because those upgrades need device testing and API changes.
3. **Email delivery is deployment-specific.** OTP registration and password
   reset need working SMTP values. Without them, the API fails closed with a
   clear error instead of pretending the email was sent.
4. **Local `.env` is not production configuration.** The local file points at a
   development database and a generated app-user password. Production must have
   its own secrets.
5. **HTTPS is not optional outside localhost.** Bearer tokens, session cookies,
   and OTP emails are only as private as the connection carrying them.

---

## Epilogue

The kimchi still does not care that it is late.

But now the system knows where it is, how warm it has been, who is carrying it,
and whether it actually arrived. The story is no longer held together by
trusting the phone. It is held together by small, boring checks that happen at
every door.

That is the whole trick.

---

## License

See `LICENSE`.
