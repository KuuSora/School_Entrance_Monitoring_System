# Portable ESP32 RFID Scanner

This guide describes the main components and runtime behavior of
[`portableversion.ino`](./portableversion.ino). The sketch reads RFID cards,
automatically selects an IN, OUT, or ADMIN direction, and sends scan work to
the PHP API.

## Architecture

| Component | Responsibility |
| --- | --- |
| ESP32 Core 1 (`loop`) | Handles serial commands, status LEDs, scan cooldown, heartbeat, and RFID polling. |
| ESP32 Core 0 (`NetworkTask`) | Processes queued scan jobs and polls the server for pending SMS messages. |
| FreeRTOS scan queue | Holds up to 10 scan jobs. A full queue causes the new scan job to be dropped. |
| PHP API | Validates users/admins, records scans, receives registration/admin signals, and manages pending SMS. |
| TextBee | Sends SMS messages requested through the PHP pending-SMS queue. |
| SMTP provider | Sends email from the PHP backend when the scan API handles an eligible registered scan. The ESP32 does not send email directly. |

### Runtime flow

1. `setup()` initializes the GPIO, Wi-Fi, RC522, saved preferences, queue, and
   network task.
2. `loop()` polls serial commands and the RFID reader. It also checks the admin
   LED state, persists admin login changes, and sends a device heartbeat.
3. When a card is read, `handleScan()` converts its UID and determines a scan
   direction. If Wi-Fi is connected, it makes HTTP lookups to check admin status
   and the card's latest scan.
4. The UID and direction are placed into the FreeRTOS queue.
5. `NetworkTask` receives the job and calls `processScanJob()`, which selects
   the appropriate admin, registered-user, or unregistered-card API flow.
6. The network task also checks for pending SMS messages. It sends a message
   through TextBee and reports the result to the PHP API.
7. For registered IN/OUT scans posted to `api/scans/log_scan.php`, the PHP
   backend is responsible for any configured SMS and SMTP email notifications.

> **Important:** Some HTTP calls still happen on Core 1 before a scan is queued.
> In particular, `handleScan()` calls `isAdminCard()` and `checkCardStatus()`.
> `reportDeviceHeartbeat()` also runs from `loop()`. These calls can delay card
> polling while the request is in progress.
>
> When Wi-Fi is disconnected, direction lookup is skipped. A scan job may still
> be queued, but `processScanJob()` drops it if the network is unavailable.

## Hardware pins

| Device | ESP32 pin |
| --- | ---: |
| RC522 SS/SDA | GPIO 25 |
| RC522 RST | GPIO 27 |
| IN LED | GPIO 2 |
| OUT LED | GPIO 15 |
| ADMIN LED | GPIO 13 |
| Buzzer | GPIO 14 |
| RC522 SPI clock/data | Default ESP32 SPI pins |

The portable scanner uses LEDs and a buzzer for status; it does not operate a
door relay.

## Main functions

### Startup, scanning, and tasks

| Function | Description |
| --- | --- |
| `setup()` | Starts Serial at 115200 baud, loads the saved API target and admin state, initializes hardware and Wi-Fi, then creates the queue and network task. Wi-Fi setup waits up to 30 seconds. |
| `loop()` | Runs serial command handling, heartbeat reporting, admin-state persistence, LED updates, and RFID polling/cooldown. |
| `handleScan(reader)` | Detects and reads a card, determines its direction, displays the UID, builds a `ScanJob`, and attempts to enqueue it. |
| `networkTask()` | Waits for queued scans, processes received jobs, polls the SMS queue, and repeats. It is pinned to Core 0. |
| `processScanJob(job)` | Routes a queued scan to admin login/logout, admin scan logging, registered-user scan logging, or unregistered-card reporting. |

### Direction and admin state

| Function | Description |
| --- | --- |
| `setAutoMode(isAdmin, cardInside)` | Selects ADMIN for an admin card, OUT for a card whose latest scan is IN, or IN otherwise. Updates the direction string and LEDs. |
| `updateDirectionString()` | Converts the current mode to the `IN`, `OUT`, or `ADMIN` string sent with the scan. |
| `isAdminCard(uid)` | Checks the admin-list API response for the scanned UID. |
| `checkCardStatus(uid)` | Requests the latest user scan and returns true when its direction is IN. |
| `loginAdmin(uid)` / `logoutAdmin()` | Sends the admin login or logout request and reports whether the HTTP request succeeded. |
| `updateAdminBlink()` | Blinks the ADMIN LED while waiting for admin login and keeps it on while logged in. |

### HTTP, endpoint, and scan helpers

| Function | Description |
| --- | --- |
| `networkReady()` | Checks whether Wi-Fi is connected. |
| `httpGetWithRetry(...)` / `httpPostWithRetry(...)` | Sends HTTP requests with timeouts, retry handling, and optional serial diagnostics. |
| `buildEndpointUrl(subfolder, filename)` | Builds an API endpoint from the configured server target and API subfolder. |
| `buildServerUrl(target)` | Resolves a server path to the Wi-Fi gateway host, or keeps an explicitly supplied HTTP(S) URL. |
| `loadServerTarget()` / `saveServerTarget(target)` / `clearServerUrl()` | Reads, stores, or removes the API target in ESP32 Preferences. |
| `checkRegisteredUser(uid)` | Checks whether a UID is registered through the users API. |
| `postSignal(url, uid)` | Posts an admin or new-card signal. |
| `logScan(uid, direction, adminUid)` | Posts a scan to the scan logging API. |
| `reportDeviceHeartbeat()` | Reports the portable device to the admin API about every 30 seconds while connected. |

### SMS, status, and diagnostics

| Function | Description |
| --- | --- |
| `pollSmsQueue()` | Polls the pending-SMS API every 30 seconds, sends a pending message, then reports success or failure. |
| `sendViaTextbee(phone, message)` | Sends an SMS to the TextBee HTTPS API. |
| `runDiagnostics()` | Checks RC522 communication, Wi-Fi status, and the resolved API endpoint. |
| `runOutputTest()` | Cycles the three LEDs and sounds the buzzer. |
| `handleSerialCommands()` | Reads configuration and diagnostic commands from the Serial Monitor. |
| `uidToString(uid)` / `normalizeUid(uid)` | Formats an RFID UID with separators or normalizes it to uppercase hex characters. |
| `showStatus(line1, line2)` | Prints a short status message when serial debugging is enabled. |

## Scan direction and routing

Direction is selected during `handleScan()`:

1. An admin card selects `ADMIN`.
2. Otherwise, if an admin session is already active, the scan selects `ADMIN`
   for card editing.
3. Otherwise, a card whose latest recorded direction is `IN` selects `OUT`.
4. Otherwise, the scan selects `IN`.

The background processor then checks the UID again:

- **Admin card:** optionally logs the admin in/out, reports the admin scan, and
  logs the scan.
- **Non-admin card in active admin mode:** reports the admin edit scan and logs
  it with the active admin UID.
- **Registered user:** sends the scan to `api/scans/log_scan.php`.
- **Unregistered card:** sends a registration-scan signal.

## PHP API endpoints used

Endpoints are formed under the configured API root.

| Purpose | Endpoint |
| --- | --- |
| Check admin cards | `admin/get_admins.php` |
| Admin login/logout | `admin/admin_login.php`, `admin/admin_logout.php` |
| Report admin scan | `admin/report_admin_scan.php` |
| Report device heartbeat | `admin/device_heartbeat.php` |
| Get pending SMS / report result | `admin/get_pending_sms.php`, `admin/report_sms_result.php` |
| Check user registration / latest scan | `users/get_user.php`, `users/get_user_logs.php` |
| Log a registered scan | `scans/log_scan.php` |
| Report an unregistered card | `signals/report_register_scan.php` |

## Serial Monitor commands

Set the Serial Monitor to **115200 baud**. Enter one command per line:

| Command | Description |
| --- | --- |
| `GET_URL` | Prints an example resolved API endpoint when the network is ready. |
| `GET_TARGET` | Prints the currently configured API root or URL. |
| `SET_PATH <path>` | Saves an API path as the server target. |
| `SET_URL <url>` | Saves a complete URL or server target. |
| `RESET_URL` | Removes the saved target and returns to the default path. |
| `RUN_DIAGNOSTICS` | Runs RC522, Wi-Fi, and API-target diagnostics. |
| `RUN_OUTPUT_TEST` | Tests the LEDs and buzzer. |

## Key settings and persistence

- `SCAN_QUEUE_LENGTH` controls how many scan jobs can wait for network
  processing.
- `SCAN_COOLDOWN_MS` controls the delay before the next scan can be accepted.
- `SMS_POLL_INTERVAL_MS` controls how often the network task checks the SMS
  queue.
- `Preferences` stores the API target under `config/server_url` and the admin
  login flag and UID under `admin_logged_in` and `admin_uid`.
- The default API path is set by `DEFAULT_SERVER_PATH`. A different target can
  be saved with `SET_PATH` or `SET_URL`.

## Credential safety

The firmware source currently contains Wi-Fi and TextBee credentials. Do not
copy credential values into this guide, screenshots, or shared repositories.
Rotate credentials that have been exposed, and consider moving them to a
private, untracked configuration file before sharing the firmware.
