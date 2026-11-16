

# School Entrance Monitoring System: Page Function Guide

This document explains the function of each browser page, dashboard section, API endpoint, and support script.

## Browser Pages

| Page                              | Function                                                                                                                                              |
| --------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| `dashboard/login.php`           | Admin sign-in page. Loads saved branding, accepts administrator credentials, and redirects authenticated users to the dashboard.                      |
| `dashboard/index.php`           | Main administrator dashboard. Shows live monitoring, registration, profiles, logs, reports, settings, notifications, device status, and SMS controls. |
| `dashboard/student_display.php` | Full-screen entrance display. Shows the latest scanned person, photo, identity details, and in/out status.                                            |

## Dashboard Sections

| Section                | Function                                                                                                                                   |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| **Live Preview** | Displays the latest scan, direction, department, administrator, time, connected-device indicators, suspicious activity, and live scan log. |
| **Register**     | Registers and updates student, staff, faculty, visitor, and time-limited event guest records, including card details and photos. |
| **Profile View** | Master-admin feature for viewing one person’s profile and entrance history.                                                               |
| **Daily Logs**   | Displays scans for a selected day, including separately registered event guests, with role filtering and report/download actions. |
| **Reports**      | Master-admin feature for viewing scan activity, suspicious scans, user totals, and administrator statistics.                               |
| **Settings**     | Configures branding, logos, background images, system labels, SMS options, and related administrator settings.                             |

## Admin API

| File                                      | Function                                                                  |
| ----------------------------------------- | ------------------------------------------------------------------------- |
| `api/admin/admin_login.php`             | Validates administrator credentials and creates the admin session.        |
| `api/admin/admin_logout.php`            | Clears the administrator session.                                         |
| `api/admin/device_heartbeat.php`        | Receives online/health updates from connected devices.                    |
| `api/admin/get_admin_scan_signal.php`   | Reads a pending administrator-card scan signal.                           |
| `api/admin/get_admin_stats.php`         | Returns administrator statistics for Reports.                             |
| `api/admin/get_admin_users.php`         | Lists administrator accounts for management and reporting.                |
| `api/admin/get_admins.php`              | Loads administrator names and identifiers for forms and scan attribution. |
| `api/admin/get_notifications.php`       | Loads recent and unread dashboard notifications.                          |
| `api/admin/get_pending_sms.php`         | Returns SMS messages waiting to be processed or reported.                 |
| `api/admin/mark_notifications_read.php` | Marks dashboard notifications as read.                                    |
| `api/admin/report_admin_scan.php`       | Receives an administrator-card scan from a device.                        |
| `api/admin/report_sms_result.php`       | Stores the success or failure result of an SMS delivery.                  |
| `api/admin/send_student_sms.php`        | Validates and sends an SMS to a student or contact.                       |

## Scan API

| File                               | Function                                                                         |
| ---------------------------------- | -------------------------------------------------------------------------------- |
| `api/scans/daily_report.php`     | Generates a report or download for scans in a requested date range.              |
| `api/scans/get_daily_logs.php`   | Returns date-filtered entrance records for Daily Logs.                           |
| `api/scans/get_latest_scan.php`  | Returns the newest scan for the live ID-card preview and student display.        |
| `api/scans/get_scan_history.php` | Returns historical scan records for history views and filters.                   |
| `api/scans/get_scans.php`        | Returns paginated or filtered scan-log rows.                                     |
| `api/scans/get_suspicious.php`   | Returns scan records requiring administrator attention.                          |
| `api/scans/log_scan.php`         | Validates a card scan, determines the person and direction, and saves the event. |

## RFID Signal API

| File                                     | Function                                                 |
| ---------------------------------------- | -------------------------------------------------------- |
| `api/signals/get_register_signal.php`  | Reads a pending card signal for the Register area.       |
| `api/signals/report_register_scan.php` | Receives a card identifier from the registration device. |

## System API and Shared Services

| File                                    | Function                                                                             |
| --------------------------------------- | ------------------------------------------------------------------------------------ |
| `api/system/auth.php`                 | Provides shared session and administrator/master-administrator authorization checks. |
| `api/system/config.php`               | Stores email and SMS provider configuration. Keep credentials private.               |
| `api/system/db.php`                   | Creates the MySQL connection and configures UTF-8 encoding.                          |
| `api/system/emailer.php`              | Provides email delivery helpers using configured SMTP settings.                      |
| `api/system/get_database_storage.php` | Returns database and table storage usage for master administrators.                  |
| `api/system/get_device_status.php`    | Returns the latest heartbeat state of the main, portable, and SMS devices.           |
| `api/system/get_settings.php`         | Loads saved branding and application settings.                                       |
| `api/system/save_settings.php`        | Validates and saves settings submitted from the Settings area.                       |
| `api/system/upload_branding.php`      | Validates and stores uploaded logo or background images.                             |

## User API

| File                                    | Function                                                                      |
| --------------------------------------- | ----------------------------------------------------------------------------- |
| `api/users/get_personal_activity.php` | Returns a person’s identity information and entrance history.                |
| `api/users/get_user.php`              | Finds one student, staff member, faculty member, or visitor by user/card ID.  |
| `api/users/get_user_logs.php`         | Returns user-specific entrance records.                                       |
| `api/users/get_users.php`             | Lists registered people for tables, selectors, and SMS recipient loading.     |
| `api/users/register_user.php`         | Validates and creates or updates student, staff, faculty, visitor, or time-limited event guest records.  |
| `api/users/search_users.php`          | Searches registered people by card ID, name, role, or supported fields.       |

## Support Script

| File                      | Function                                                                       |
| ------------------------- | ------------------------------------------------------------------------------ |
| `bin/textbee_utils.php` | Contains reusable helper logic for communicating with the TextBee SMS gateway. |

## Typical System Flow

1. An administrator signs in through `dashboard/login.php`.
2. The dashboard loads settings, users, device status, notifications, and scan data through the API.
3. An RFID device sends a card scan to `api/scans/log_scan.php`.
4. The dashboard retrieves the latest event through `api/scans/get_latest_scan.php`.
5. The live log and student display show the person’s details and entrance direction.
6. Administrators can register users, review logs, generate reports, and send SMS notifications.
