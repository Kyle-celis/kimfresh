# KimFresh Order Management System

KimFresh is a system for taking orders, delivering them, and keeping proof of
what happened during the delivery. It is aimed at businesses that deliver
perishable products and need to know the order arrived, who carried it, and
whether it stayed in the right conditions the whole way.

It has three parts that work together:

1. **A website back office** where staff can see and manage orders, drivers,
   products, deliveries, logs, and reports.
2. **A mobile app** used by retailers to place and track orders, and by drivers
   to receive deliveries, update their status, send their location, upload proof,
   and record temperature from a Bluetooth sensor.
3. **A small device program** for an ESP32 board that reads a temperature sensor,
   shows the reading on a small screen, and sends the reading to the mobile app
   over Bluetooth during a delivery.

All three parts share the same information. When a retailer sees an order move to
"in transit", the driver sees the same order, the back office sees it too, and a
customer with the order number can check the status on a public tracking page.

The main reason this system exists is proof and control. For cold products, it is
not enough to know a driver marked the order delivered. The business wants to know
the product stayed at the right temperature the whole trip, and that the proof is
saved against the order in a way that does not depend on someone remembering to
take a screenshot.

---

## What each part is for

### Back office (website)

The website is where staff manage the business. They can:

- See and manage retailers, drivers, and admin users
- See and manage products
- See orders and change their status
- See deliveries and update their progress
- See temperature readings attached to deliveries
- Watch driver locations on a live map
- Handle login, sign-up, OTP verification, and password reset
- Print PDF invoices
- Look at system logs and admin activity

### Mobile app

The mobile app is for retailers and drivers. Which one you use depends on the role
you choose when you log in.

Retailers can:

- Log in
- See the products they can order
- Place an order and choose quantities
- Watch the order move from pending to confirmed to in transit to delivered
- See which driver is assigned
- Open a temperature log for a delivery if a sensor was used
- Look at past orders and reports
- Mark their store as open or closed

Drivers can:

- Log in and see the deliveries assigned to them
- Update the delivery as they move: picked up, in transit, delivered
- Upload a photo as proof of delivery
- Send their location so the live map and tracking page can show where they are
- Connect to a Bluetooth temperature sensor on the load and save readings for the
  active delivery

### Device program (ESP32)

This is the program for the small device that rides with the delivery. It reads a
temperature and humidity sensor through a wired connection, shows the current
reading on a small LCD screen, and sends the reading to the mobile app over
Bluetooth during a delivery. If the phone is not connected, the device saves the
readings and sends them later when the phone reconnects.

### Customer with an order number

A customer does not need to log in. They can open the public tracking page, enter
an order number, and see the current status, the retailer and driver involved, and
the temperature history for that delivery if a sensor was used.

---

## What is in this repository

```text
kimfresh/
├── database/                       # database files
│   ├── kimfresh.sql               # demo data and schema
│   ├── sample_data.sql            # sample orders, drivers, retailers, products
│   ├── sample_data_grouped.sql    # a grouped delivery scenario
│   ├── sample_data_pending.sql    # sample pending orders for testing approval
│   ├── sample_cold_chain.sql      # sample temperature/humidity readings for reports
│   ├── schema.sql                 # schema only
│   └── security_hardening.sql     # database user, token and rate-limit tables
├── esp32/
│   └── kimchi_monitor/            # ESP32 firmware (sensor + Bluetooth + LCD)
│       └── kimchi_monitor.ino
├── mobile-apps/
│   └── kimfresh_app/              # Flutter app for retailers and drivers
│       └── lib/
│           ├── main.dart          # app start and role routing
│           ├── screens/           # login, products, orders, maps, sensor UI, etc.
│           ├── services/          # API, Bluetooth, location, notifications
│           └── theme/             # colors, animations, styling
├── php-web/
│   ├── app/                       # controllers, models, views, helpers
│   ├── config/                    # environment, database, bootstrap, mail
│   ├── core/                      # auth, CSRF, input, rate limiting
│   ├── public/                    # the web root the browser and apps talk to
│   │   ├── api/                   # API endpoints for the mobile app and tracker
│   │   ├── css/
│   │   └── index.php              # front controller and login guard
│   ├── lib/                       # FPDF for PDF generation
│   └── storage/                   # logs, private uploads, archives
├── .env.example                   # copy to .env; never commit real values
├── .htaccess                      # project-level access protection for Apache
└── README.md
```

---

## Demo accounts

All sample accounts use the password `sample123`.

Admin accounts:

- `admin@kimfresh.test`
- `staff@kimfresh.test`

Sample retailer email addresses:

- `nena@sample.kimfresh.test`
- `kimchi@sample.kimfresh.test`
- `lahug@sample.kimfresh.test`
- `miguel@sample.kimfresh.test`

Sample driver email addresses:

- `andres@sample.kimfresh.test`
- `carla@sample.kimfresh.test`
- `dio@sample.kimfresh.test`
- `elena@sample.kimfresh.test`
- `rico@sample.kimfresh.test`
- `marco@grouped.kimfresh.test`

---

## How the parts talk to each other

The mobile app talks to the website through a set of web addresses (API
endpoints) under `php-web/public/api/`. Most of them expect JSON and return JSON.
The public tracking page uses a couple of those addresses with simple query
parameters.

Examples of what the app and tracking page use:

- `login.php`
- `register.php`
- `verify_otp.php`, `verify_retailer_otp.php`
- `forgot_password.php`, `reset_password.php`
- `driver.php`, `driver_status.php`, `driver_profile.php`
- `update_delivery_status.php`, `upload_delivery_proof.php`
- `sensor.php`, `sensor_history.php`
- `save_driver_location.php`
- `api_products.php`, `api_orders.php`
- `view_order.php`
- `order_sensor_history.php`
- `profile.php` (retailer)
- `update_retailer_location.php`
- `cancel_order.php`
- `route.php`
- `track` (public tracking page and the app's tracking map)

The exact details of each address are in the code in `php-web/public/api/` and the
models behind it.

---

## The main pieces of data

The important tables in the database are:

- `users`, `drivers`, `retailers` — the people and their roles
- `products` — what can be ordered
- `orders` — an order, its status, its retailer, and how it was paid for
- `order_items` — what is inside an order
- `deliveries` — the delivery linked to an order
- `delivery_status_history` — how a delivery moved from one status to the next
- `sensor_readings` — temperature and humidity readings tied to a delivery
- `driver_locations` — periodic updates of where a driver is
- `logs` — system log entries

The full table structure is in `database/schema.sql`.

---

## Security

The repository includes `security_hardening.sql`, which contains:

- A statement to create a dedicated database user for the app
- An `api_tokens` table
- A `rate_limits` table
- A `login_attempts` table
- Notes on adding an OTP column to the users table

The `.htaccess` file at the top level blocks direct web access to sensitive
folders such as `.env`, `database/`, and `php-web/app/`. Do not remove that
protection without adding something equivalent in its place.

Personal data and real credentials have been removed from the current files. Any
credentials that still exist are kept in environment configuration, not written
directly into the files you are reading. Old commits may still contain them and may
still exist in Git history. Removing them from the current files does not erase
history.

Key security points in plain terms:

- Passwords are stored as hashes, not as plain text.
- Logging in creates a server-side session for the website, and an expiring token
  for the mobile app.
- The app does not trust a device just because it sends a driver ID or retailer ID.
  Access is checked against the logged-in account.
- Delivery photos are kept private and served through authenticated endpoints, not
  through a public folder.
- Repeated failed logins and rapid uploads are slowed down instead of allowed
  indefinitely.
- Sensitive settings like database passwords and email credentials are kept in
  `.env`, not in the source files.

---

## PHP and database versions

- PHP 8.2.x
- MariaDB 10.4.x or MySQL 8.x
- Timezone: `Asia/Manila`

---

## Setting up the project

### 1. Web server and PHP

Use PHP 8.x with Apache, MySQL or MariaDB, `mod_rewrite`, `mod_headers`, and
`AllowOverride All`.

Place the project in a folder such as:

```text
C:\xampp\htdocs\kimfresh
```

For production, point the web server's document root at `php-web/public` and keep
the rest of `php-web` outside the web root. The project-level `.htaccess` is a
safety net, not a replacement for a correct document root.

### 2. Environment file

Copy the example file and fill in your values:

```bash
cp .env.example .env
```

You need to set:

- `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
- `KIMFRESH_SMTP_*` and `KIMFRESH_MAIL_FROM`
- `ORS_API_KEY`
- `CORS_ALLOW_ORIGIN` if the site is not `https://kimfresh.shop`

Keep `DB_ALLOW_SCHEMA_UPGRADE=0` in production. Run SQL migrations with a
database administrator account instead of letting a web request change the schema.

### 3. Database

Import one of:

```text
database/kimfresh.sql    # full demo data
database/schema.sql      # empty schema
```

Then open `database/security_hardening.sql`, replace `CHANGE_ME` with a long
random password, and run it as a MySQL administrator. It creates a dedicated
`kimfresh_app` database user, the token and rate-limit tables, and widens the OTP
columns for hashed codes.

Put the same password into `.env` as `DB_PASS`.

If you import the full demo file, admin accounts already exist. If you import the
schema only, create the first admin before trying to log in. Generate a password
hash with PHP:

```bash
php -r "echo password_hash('replace-this-password', PASSWORD_DEFAULT), PHP_EOL;"
```

Then insert it with a MySQL administrator account:

```sql
INSERT INTO admin (name, email, password_hash, is_superadmin, status)
VALUES ('Owner', 'owner@example.com', '<paste-the-hash-here>', 1, 'active');
```

### 4. Storage folders

Make these folders writable by the web server:

```text
php-web/storage/logs
php-web/storage/uploads
php-web/storage/archive
```

They must not be publicly served. The included `.htaccess` files deny access, but
a correct document root is still the first line of defense.

### 5. Mobile app

```bash
cd mobile-apps/kimfresh_app
flutter pub get
flutter run
```

The app's server address is in `lib/services/api.dart`. The production build points
at:

```text
https://kimfresh.shop/php-web/public/api
```

For local testing on your own computer, change both addresses to your computer's LAN
address. For example:

```dart
const String API = 'http://192.168.0.10/kimfresh/php-web/public/api';
const String PHP_API = 'http://192.168.0.10/kimfresh/php-web/public';
```

Use HTTPS for release builds. Plain HTTP on Android is only appropriate on a trusted
development network.

If you are using the Android emulator, the emulator can reach your computer at
`10.0.0.2`, so a local setup might look like:

```dart
const String API = 'http://10.0.0.2/kimfresh/php-web/public/api';
const String PHP_API = 'http://10.0.0.2/kimfresh/php-web/public';
```

If the PHP app is on a different computer, or you are using a real phone instead of
the emulator, change the addresses at build time:

```
--dart-define=KIMFRESH_API='https://your-server/php-web/public/api'
--dart-define=KIMFRESH_PHP_API='https://your-server/php-web/public'
```

You can also change the map tile source the same way:

```
--dart-define=OSM_TILE_SERVER='https://your-tile-server/{z}/{x}/{y}.png'
```

There is no settings screen for changing the server address inside the app. The
address is set when the app is built. That is intentional for now.

### 6. ESP32 device

Open:

```text
esp32/kimchi_monitor/kimchi_monitor.ino
```

Install the NimBLE-Arduino library in the Arduino IDE, select the ESP32 board, and
upload. The phone connects to the `Kimchi_Monitor` Bluetooth device. The device
saves readings while disconnected and sends them when the phone asks for them.

---

## Checks before going live

Check the PHP syntax:

```bash
find php-web -name '*.php' -print0 | xargs -0 -n1 php -l
```

Check the Flutter code:

```bash
cd mobile-apps/kimfresh_app
flutter analyze
```

On a staging copy, it is worth checking:

- The login page loads.
- The dashboard redirects to login when no one is logged in.
- A normal admin cannot access the superadmin area.
- The mobile API rejects requests without a valid token.
- A driver can see only their own deliveries.
- A retailer cannot see another retailer's orders.
- A delivery photo cannot be fetched without a valid session or token.
- A delivery photo URL is built from the real application address, not from a fake
  request header.
- Large or too-fast uploads are rejected.
- Repeated login and registration attempts are slowed down.
- Sensitive files such as `.env`, storage folders, database SQL files, and backup
  archives are not reachable from the web.

---

## Known limitations

These are real and should not be ignored:

1. **Rotate the OpenRouteService key.** The old key was embedded in earlier source
   and may still exist in Git history. Removing it from the current files does not
   make a leaked key safe.
2. **Some Flutter packages need updating.** `fl_chart`, `flutter_blue_plus`,
   `flutter_foreground_task`, `flutter_local_notifications`, `geolocator`,
   `permission_handler`, and `connectivity_plus` have newer major versions. They
   were not force-upgraded because those upgrades need device testing and API
   changes.
3. **Email delivery depends on the deployment.** OTP registration and password reset
   need working SMTP values. Without them, the API fails with a clear error instead
   of pretending the email was sent.
4. **The local `.env` is not production configuration.** The local file points at a
   development database and a generated app-user password. Production must use its
   own secrets.
5. **HTTPS is required outside localhost.** Tokens, session cookies, and OTP emails
   are only as private as the connection carrying them.

---

## What this is not

This system is about the life of an order and the proof attached to it. It is not a
general online store.

A few things are deliberately simple:

- The server address the app uses is set when the app is built, not changed later in
  a settings screen.
- The Bluetooth sensor feature assumes an Android phone and a Bluetooth temperature
  sensor that both the device program and the app can talk to.
- The map pages use OpenStreetMap tiles by default.

A few things are not included:

- No payment gateway integration
- No customer account system beyond the public tracking page
- No single logged-in user switching between retailer and driver roles; the app
  chooses the role at login

---

## License

See `LICENSE`.
