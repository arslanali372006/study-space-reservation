# StudySpace — Assignment 2 (PHP + Fetch)

**Course:** CS-344 Web Engineering, NUST SEECS
**Assignment:** 2 — PHP and Fetch application
**Project idea:** #09 — Study Space Reservation
**Extra instructor rule / data variant:** _TODO: write the exact rule you were given here, and make sure the app enforces it._

This extends the Assignment 1 app (same look, same rooms, same six sample reservations). Reservations are now stored in a database and all rules are checked on the server.

## What it uses

- PHP with PDO and **SQLite** (one file, no database server needed)
- One JSON endpoint file (`public/api.php`) called from the browser with `fetch` and `async/await`
- The same HTML/CSS from Assignment 1, plus loading, empty and error states

## Run it

You need PHP 8.x with the `pdo_sqlite` extension.

```bash
cd assignment-2
php seed.php            # creates data/studyspace.sqlite with 6 rooms + 6 sample reservations
php -S localhost:8000 -t public
```

Then open <http://localhost:8000>. (`php seed.php --reset` wipes the database and starts again. The database is also created automatically on the first request.)

Run the tests:

```bash
php tests/run_tests.php
```

## Folder layout

```
public/      index.html, style.css, script.js, api.php   (the only folder the web server exposes)
src/         lib.php (database, session, rules), schema.sql
data/        SQLite file lives here (not committed)
tests/       run_tests.php
seed.php     creates + seeds the database
docs/        screenshots
```

## Database

| Table | Columns |
|---|---|
| `rooms` | id, name, type, capacity, open_time, close_time, max_duration_mins, icon |
| `reservations` | id, room_id (FK), owner_token, student_name, date, start_time, end_time, attendees, status, created_at |

The database also enforces `end_time > start_time`, valid statuses, `capacity >= 1` and `attendees >= 1`.

## API (`public/api.php?resource=...`)

| Method | Resource | What it does |
|---|---|---|
| GET | `session` | returns the CSRF token for this visitor |
| GET | `rooms` | lists rooms |
| GET | `availability&room_id=&date=` | busy time ranges for a room/day (no names) |
| GET | `reservations` | the visitor's own reservations |
| POST | `reservations` | create a reservation |
| PATCH | `reservations&id=` | `{"action":"check_in"}` or `{"action":"cancel"}` |
| DELETE | `reservations&id=` | remove a cancelled / no-show reservation |

Status codes: 200, 201, 400 (bad JSON), 403 (no CSRF token / not your reservation), 404, 405, 409 (conflict), 422 (invalid input), 500.

## Security

- **Prepared statements** for every query (PDO, emulation off).
- **Server-side validation** of name, room, date, times, duration, opening hours, capacity, past dates and overlaps. Browser validation is only a convenience.
- **Output encoding:** the browser builds the page with `textContent` (never `innerHTML` with user data), and JSON is encoded with `JSON_HEX_*` flags. Names containing `< > & "` are also rejected by the server.
- **Session ownership:** each visitor gets a random owner id in their PHP session (HttpOnly, SameSite=Lax cookie). You can only see, cancel, check in or delete your own reservations.
- **CSRF protection:** every POST/PATCH/DELETE must send the session's token in an `X-CSRF-Token` header.
- **Browser storage:** only the room-type filter choice is saved in `localStorage` (not sensitive).
- The database file sits outside `public/`, so it cannot be downloaded.

## Tests

`tests/run_tests.php` starts a temporary server with a fake clock and a throw-away database, then runs 22 checks: invalid or missing input, CSRF rejection, overlap conflicts, a successful update (cancel and check-in), another user trying to change someone's reservation, deleting, and unknown routes. Test-only hook: the `APP_NOW` environment variable replaces the server clock; it is not set in normal use.

## Screenshots

![Rooms](docs/rooms.png)
![Booking form after a successful reservation](docs/booking.png)
![My reservations](docs/reservations.png)

## AI assistance

AI (Claude) was used to help write the PHP backend, the Fetch-based `script.js`, the tests and this README, building on my Assignment 1 code. I reviewed and ran the code and tested it in the browser. _Update this paragraph to describe what you personally changed or wrote._
