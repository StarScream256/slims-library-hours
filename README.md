# Library Hours & Status Banner — SLiMS 9.8 Plugin

A theme-agnostic **SLiMS 9.8** plugin that adds live library opening hours, a dedicated OPAC **Library Hours** page (`index.php?p=hours`), and a dismissible top announcement banner automatically synced with SLiMS's built-in **Holiday Settings**.

---

## Features

- **Live Open / On Break / Closed Status:** Supports per-day opening hours and optional break windows (e.g., lunch or Friday prayer break) in your configured timezone.
- **Auto-Sync with SLiMS Holiday Settings:** Reads SLiMS's `holiday` table automatically and groups consecutive multi-day holiday dates (e.g., Dec 24 – Jan 3) into a single holiday event.
- **Dismissible OPAC Announcement Banner:**
  - Defaults to showing only on **holidays, manual closures, or active announcements** (configurable to *Always show*).
  - Supports **Start Date / End Date** auto-expiration and a **Tie to SLiMS Holiday** quick-picker so holiday notices never stay stale.
  - Supports an optional attached link with a **Quick Pick (News / Content)** dropdown.
  - Remembers dismissal per message in `sessionStorage` and persists across all OPAC pages until dismissed.
- **Dedicated Live Hours Page (`index.php?p=hours`):** Displays today's live status, active announcement, this week's schedule (with today highlighted and holidays overlaid), and upcoming holidays.
- **Public JSON Endpoint (`index.php?p=hours_api`):** Exposes live status and weekly schedule for themes or external widgets.
- **Zero Core Edits & Zero Custom DB Tables:** Stores settings in SLiMS's existing `setting` table (`library_hours_config`).

---

## Installation

1. Copy the `library_hours/` folder into your SLiMS `plugins/` directory:
   ```text
   <slims-root>/plugins/library_hours/
   ```
2. Log in to **SLiMS Admin** → **System** → **Plugins**.
3. Enable **Library Hours & Status Banner**.
4. Configure your hours, timezone, and optional announcements under **Admin → System → Library Hours**.

---

## OPAC Endpoints

| URL | Description |
|---|---|
| `index.php?p=hours` | Dedicated live Library Hours & Upcoming Holidays page |
| `index.php?p=hours_api` | Public JSON API returning live status and weekly schedule |

---

## File Structure

```text
library_hours/
├── library_hours.plugin.php   # Plugin entry point, Admin menu & OPAC hooks
├── schedule.php               # Schedule engine, holiday grouping & status logic
├── admin.php                  # Admin -> System -> Library Hours settings UI
├── banner.php                 # Dismissible #e3c978 OPAC announcement banner
├── opac_hours.php             # Dedicated OPAC weekly hours page (?p=hours)
├── api.php                    # Public JSON endpoint (?p=hours_api)
└── README.md
```

---

## Requirements

- **SLiMS 9.8** (PHP 8.1+ recommended)
