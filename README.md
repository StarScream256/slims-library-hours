# Library Hours & Status Banner — SLiMS 9.8 Plugin

A theme-agnostic **SLiMS 9.8** plugin that adds live library opening hours, a dedicated OPAC **Library Hours** page (`index.php?p=hours`), Google Calendar (`.ics`) holiday syncing, and a dismissible top announcement banner automatically synced with SLiMS's built-in **Holiday Settings**.

---

## Features

- **Live Open / On Break / Closed Status:** Supports per-day opening hours and optional break windows (e.g., lunch or Friday prayer break) in your configured timezone.
- **Auto-Sync with SLiMS Holiday Settings:** Reads SLiMS's `holiday` table automatically and groups consecutive multi-day holiday dates (e.g., Dec 24 – Jan 3) into a single holiday event.
- **Google Calendar / iCal (`.ics`) Holiday Sync:**
  - Automatically fetches public holidays (includes a 1-click **Indonesian Public Holidays** preset) or custom campus Google Calendar `.ics` feeds directly into SLiMS's native `holiday` table (skipping existing dates so manual entries are never overwritten).
  - Configurable auto-sync schedule (**Monthly**, **Weekly**, or **Manual only**), **Public holidays only** filter (skips Google `"Observance"` days), plus an **Import `.ics` File** upload fallback for offline intranets.
- **Dismissible OPAC Announcement Banner:**
  - Defaults to showing only on **holidays, manual closures, or active announcements** (configurable to *Always show*).
  - Supports **Start Date / End Date** auto-expiration, a **Tie to SLiMS Holiday** quick-picker (automatically hides the banner if the linked holiday is deleted), and a **Quick Pick (News / Content)** link selector.
  - Persists across all OPAC pages until dismissed in `sessionStorage`.
- **Dedicated Live Hours Page (`index.php?p=hours`) & JSON API (`index.php?p=hours_api`):** Displays today's live status, active announcement, this week's schedule (with today highlighted and holidays overlaid), and upcoming holidays.
- **Self-Contained 14-Language Support:** Bundled translation dictionaries in `lang/` for all SLiMS locales with zero core `.po`/`.mo` edits.
- **Zero Core Edits & Zero Custom DB Tables:** Stores settings in SLiMS's existing `setting` table (`library_hours_config`).

---

## Installation

1. Copy the `library_hours/` folder into your SLiMS `plugins/` directory:
   ```text
   <slims-root>/plugins/library_hours/
   ```
2. Log in to **SLiMS Admin** → **System** → **Plugins**.
3. Enable **Library Hours & Status Banner**.
4. Configure your hours, timezone, announcements, and optional Google Calendar `.ics` sync under **Admin → System → Library Hours**.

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
├── library_hours.plugin.php   # Plugin entry point, Admin menu, auto-sync & OPAC hooks
├── schedule.php               # Schedule engine, holiday grouping & status logic
├── ical_sync.php              # Pure-PHP RFC 5545 .ics parser & holiday table importer
├── admin.php                  # Admin -> System -> Library Hours settings UI
├── banner.php                 # Dismissible #e3c978 OPAC announcement banner
├── opac_hours.php             # Dedicated OPAC weekly hours page (?p=hours)
├── api.php                    # Public JSON endpoint (?p=hours_api)
├── lang.php                   # Locale detection & lht() translation helper
├── lang/                      # 13 non-English SLiMS locale dictionaries
└── README.md
```

---

## Requirements

- **SLiMS 9.8** (PHP 8.1+ recommended)
