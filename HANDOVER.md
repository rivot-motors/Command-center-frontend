# RIVOT MOTORS Command Center — Handover Documentation

This document explains the architecture, components, APIs, WebSockets, database/authentication setup, and deployment workflow for the **RIVOT MOTORS Command Center** (`command/`).

---

## 1. System Overview & Architecture

The application is a **React 18** (`react-scripts` 5.0.1) single-page dashboard hosted at `https://cc.rivotmotors.com`, backed by:

1. **PHP Backend (`BackupPHP/` & `public/*.php`)** — hosted on `https://cc.rivotmotors.com` for session authentication, Admin password management, notes, and same-origin proxying.
2. **PostgreSQL Database (`telemetry_db`)** — accessed by PHP (`db.php`) for user accounts (`users` table) and telemetry/notes.
3. **Telemetry & Command Backend (`https://cc.rivotmotors.com` / `http://ccbackend.rivotmotors.com:8080`)** — provides REST endpoints (`/telemetry`, `/vehicles`, `/api/tickets`, `/api/commands`) and live WebSocket streams (`wss://cc.rivotmotors.com/live`, `wss://cc.rivotmotors.com/live/all`).

```text
Browser (React SPA on https://cc.rivotmotors.com)
  ├── Auth / Admin / Notes (PHP + Session Cookies) ──▶ https://cc.rivotmotors.com/*.php ──▶ PostgreSQL
  ├── Remote Commands (Same-origin PHP Proxy)      ──▶ /command_proxy.php               ──▶ http://ccbackend.rivotmotors.com:8080/api/*
  ├── Telemetry / Vehicles / Errors / Tickets      ──▶ https://cc.rivotmotors.com/*
  └── Live Telemetry Streams                       ──▶ wss://cc.rivotmotors.com/live & /live/all
```

---

## 2. Project Structure & Key Components

| Path | Purpose |
|---|---|
| `src/App.js` | Top-level React Router: `/` (`Login`) and `/dashboard` (`ProtectedRoute` → `RealTimeChart`). |
| `src/Components/Login/index.js` | Login screen (`username` / `password` → `logincredintial.php`). |
| `src/Components/ProtectedRoute/index.js` | Guards `/dashboard` by checking `checkAuth.php` (`authenticated === true`). |
| `src/Components/RealTimeChart/index.js` | Main dashboard shell: desktop & mobile sidebar navigation (`activePage`), vehicle search, live dashboard gauges, history chart, notes, and renders all sub-pages. |
| `src/Components/SendCommand/index.js` | **Command** tab: Controller, BMS, VCU, and Custom CAN command builder + confirmation modal. |
| `src/Components/Admin/index.js` | **Admin – Change Password** tab: 2-step credential verification and password update. |
| `src/Components/ErrorosLog/index.js` | **Error Logs** tab: fetches controller/BMS fault hex codes and decodes them bit-by-bit. |
| `src/Components/Tabledata/index.js` | **Table** tab: paginated historical telemetry table. |
| `src/Components/Nxdetails/index.js` | **All nx100 data** tab: fleet-wide vehicle overview via WebSocket (`wss://cc.rivotmotors.com/live/all`). |
| `src/Components/Mapinvehical/index.js` | **All nx100** map tab: live fleet map + Nominatim address search. |
| `src/Components/Wapelement/index.js` | **Geo location** tab: route/geolocation history map for the selected vehicle. |
| `src/Components/TicketUi/index.js` | **Tickets** tab: issue/ticket management CRUD. |
| `src/Components/Worlelc/index.js` | History/chart helper component. |
| `public/command_proxy.php` | Same-origin PHP proxy for remote commands (`https://cc.rivotmotors.com` → `http://ccbackend.rivotmotors.com:8080`). |
| `public/admin_change_password.php` | PHP endpoint for Admin password verification & update (copied into `build/` on `npm run build`). |
| `BackupPHP/` | PHP backend scripts (`db.php`, `logincredintial.php`, `checkAuth.php`, `logout.php`, `admin_change_password.php`, notes, etc.). |

---

## 3. Complete API & WebSocket Inventory

### A. Authentication & Admin
| Method | Endpoint | Called From | Purpose |
|---|---|---|---|
| `POST` | `https://cc.rivotmotors.com/logincredintial.php` | `Login/index.js` | Authenticates user against PostgreSQL `users` (`password_verify`) and sets PHP session (`$_SESSION['logged_in']`, `$_SESSION['user_id']`). |
| `GET` | `https://cc.rivotmotors.com/checkAuth.php` | `ProtectedRoute/index.js`, `RealTimeChart/index.js` | Verifies active PHP session. Also returns `is_admin` (`user_id === 1`) and a session `csrf_token` for Admin requests. |
| `POST` | `https://cc.rivotmotors.com/admin_change_password.php` | `Admin/index.js` | Two actions: `verify` (checks Admin session, CSRF, `username`, and `currentPassword`) and `change` (re-verifies, validates password policy, updates `users.password_hash` via `password_hash`). |

### B. Remote Scooter Commands
| Method | Endpoint | Called From | Purpose |
|---|---|---|---|
| `POST` | `/command_proxy.php?endpoint=commands` *(prod)* / `/api/commands` *(dev)* | `SendCommand/index.js` | Proxies `{ vin, command, value }` to `http://ccbackend.rivotmotors.com:8080/api/commands`. In production, `command_proxy.php` verifies the PHP session, obtains/caches the `:8080` JWT token server-side, and auto-refreshes on `401`. |
| `POST` | `/command_proxy.php?endpoint=login` *(prod)* / `/api/auth/login` *(dev)* | `SendCommand/index.js` / `command_proxy.php` | Authenticates with `http://ccbackend.rivotmotors.com:8080/api/auth/login` to obtain a 1-hour JWT `accessToken`. |

**Supported Remote Commands (`SendCommand/index.js`)**:
- **VCU**: `POWER` (`"1"`/`"0"`), `HANDLELOCK` (`"1"`/`"0"`), `BLUETOOTH` (`"1"`/`"0"`), `LED` (`"1"`/`"0"`), `DATA` (`"1"`/`"0"`), `SEATLOCK` (`"1"`), `AIRPLANE` (`"1"`), `BOARDRESTART` (`"1"`), `RIDEOSRESTART` (`"1"`), `MCURESTART` (`"1"`), `AOSPOTA` (`"1"`), `MCUOTA` (`"1"`), `RIDEOSOTA` (`"1"`).
- **Controller / BMS / Advance (`command: "CAN"`)**: Sends a 38-character hex frame starting with `FFAA5501030015` + 8-char CAN ID + 16-char CAN data.

### C. Live Telemetry & WebSockets
| Protocol / Method | Endpoint | Called From | Purpose |
|---|---|---|---|
| `WSS` | `wss://cc.rivotmotors.com/live` | `RealTimeChart/index.js` | Streams real-time telemetry updates for the active vehicle. |
| `WSS` | `wss://cc.rivotmotors.com/live/all` | `Nxdetails/index.js`, `Mapinvehical/index.js` | Streams live status/location for all vehicles in the fleet. |
| `GET` | `https://cc.rivotmotors.com/telemetry?vin={VIN}` | `RealTimeChart/index.js`, `TelemetryChart/index.js` | Fetches latest telemetry snapshot for a VIN. |
| `GET` | `https://cc.rivotmotors.com/telemetry/history?vin={VIN}&...` | `RealTimeChart/index.js` | Fetches historical telemetry series (enforces max 4-hour window). |

### D. Vehicles, Search, Tables, Geo & Errors
| Method | Endpoint | Called From | Purpose |
|---|---|---|---|
| `GET` | `https://cc.rivotmotors.com/vehicles/vins` | `RealTimeChart/index.js` | Fetches list of all available VINs. |
| `GET` | `https://cc.rivotmotors.com/vehicles/search?q={QUERY}` | `RealTimeChart/index.js` | Searches vehicles by VIN/owner/plate. |
| `GET` | `https://cc.rivotmotors.com/api/allvin?vin={VIN}` | `RealTimeChart/index.js` | Fetches vehicle/owner metadata (`&latest=1` for latest details). |
| `GET` | `https://cc.rivotmotors.com/vehicles/{VIN}?limit={L}&offset={O}` | `Tabledata/index.js` | Fetches paginated telemetry rows for the Table tab. |
| `GET` | `https://cc.rivotmotors.com/telemetry/geolocation?vin={VIN}&start=...&end=...` | `Wapelement/index.js` | Fetches GPS route history for the Geo location tab. |
| `GET` | `https://cc.rivotmotors.com/telemetry/errors?vin={VIN}&...` | `ErrorosLog/index.js` | Fetches raw `controller_errors` (6-char hex) and `bms_errors` (16-char hex) logs. |
| `GET` | `https://cc.rivotmotors.com/all_vinfetch.php` | `TicketUi/index.js` | Fetches VIN list for ticket creation/filtering. |
| `GET` / `POST` / `PUT` / `DELETE` | `https://cc.rivotmotors.com/api/tickets` (`/api/tickets/{id}`) | `TicketUi/index.js` | Ticket management CRUD. |
| `GET` | `https://nominatim.openstreetmap.org/search?...` | `Mapinvehical/index.js` | Geocoding / location search on the fleet map. |

### E. Vehicle Notes (PHP)
| Method | Endpoint | Called From | Purpose |
|---|---|---|---|
| `GET` | `https://commandcenter.rivotmotors.com/get_notes.php?vin={VIN}` | `RealTimeChart/index.js` | Loads saved notes for a VIN. |
| `POST` | `https://commandcenter.rivotmotors.com/create_note.php` | `RealTimeChart/index.js` | Creates a new note for a VIN. |
| `POST` | `https://commandcenter.rivotmotors.com/update_note.php` | `RealTimeChart/index.js` | Updates an existing note. |
| `POST` | `https://commandcenter.rivotmotors.com/delete_note.php` | `RealTimeChart/index.js` | Deletes a note. |

---

## 4. Database & Authentication Details

- **Database**: PostgreSQL (`telemetry_db` on production server, configured in `db.php`).
- **`users` table**:
  - `id` (`bigint`) — Admin account is **`id = 1`** (username `admin`).
  - `username` (`character varying`)
  - `password_hash` (`text`) — hashed with PHP `password_hash(..., PASSWORD_DEFAULT)` and verified with `password_verify()`.
- **Admin Authorization**:
  - Controlled server-side via `$_SESSION['logged_in'] === true` and `$_SESSION['user_id'] === (int)(getenv('RIVOT_ADMIN_USER_ID') ?: 1)`.
  - `admin_change_password.php` enforces session auth, Admin user ID check, `X-CSRF-Token` validation, current password re-verification, and password policy (8+ chars, uppercase, lowercase, number, special char, different from current).

---

## 5. Error Log Bitfield Decoding (`ErrorosLog/index.js`)

`ErrorosLog` decodes hex fault strings from `/telemetry/errors`:
- **`controller_errors`** (6 hex chars = 3 bytes: `Byte0`..`Byte2`): Each byte is converted to 8-bit binary and **reversed individually** so `Bit0..Bit7` read left-to-right. Any `1` bit maps to `CONTROLLER_ERROR_MAP` (for example, `Byte1 Bit7` = `"Brake failure"`).
- **`bms_errors`** (16 hex chars = 8 bytes: `Byte0`..`Byte7`): `Byte0`..`Byte6` use the same reversed-bit mapping against `BMS_ERROR_MAP`; `Byte7` is a numeric fault code.

---

## 6. Local Development & Production Deployment

### Local Development
1. Install dependencies: `npm install`
2. Configure `.env` (never commit secrets):
   - `HOST=127.0.0.1`
   - `PORT=3000`
   - `REACT_APP_COMMAND_TOKEN=<optional-dev-jwt-if-testing-local-proxy>`
3. Start dev server: `npm start`
   - Note: Local React still calls `https://cc.rivotmotors.com/*.php` for login/auth/admin.

### Production Build & Deployment (`https://cc.rivotmotors.com`)
1. Run `npm run build` (generates `build/`, including `build/command_proxy.php` and `build/admin_change_password.php`).
2. Upload the contents of `build/` to the web root of `https://cc.rivotmotors.com`.
3. Ensure `BackupPHP/checkAuth.php`, `BackupPHP/admin_change_password.php`, `BackupPHP/logincredintial.php`, and `db.php` are in place on `https://cc.rivotmotors.com`.
4. Optional server environment variables (never hardcode secrets in React):
   - `RIVOT_ADMIN_USER_ID` (defaults to `1`)
   - `RIVOT_API_USER` / `RIVOT_API_PASS` (used server-side by `command_proxy.php` for `ccbackend.rivotmotors.com:8080`)

---

## 7. Important Gotchas for Maintainers

1. **Why `command_proxy.php` exists**: The frontend is HTTPS (`https://cc.rivotmotors.com`), while the command backend is HTTP (`http://ccbackend.rivotmotors.com:8080`) and rejects browser CORS `OPTIONS` preflight with `401`. `command_proxy.php` keeps requests same-origin over HTTPS and manages the backend JWT server-side.
2. **`db.php` variable collision**: The live `db.php` defines `$username` and `$password` in global scope. Always `require_once "db.php"` before reading request variables or use distinct variable names (like `$submittedUsername`) in PHP scripts.
3. **`package.json` `"proxy"` & CRA 5**: Do not add `"proxy"` to `package.json` with `react-scripts@5.0.1` + `HOST=127.0.0.1` unless `DANGEROUSLY_DISABLE_HOST_CHECK=true` is also set in `.env`, otherwise `npm start` fails with `options.allowedHosts[0] should be a non-empty string`.
