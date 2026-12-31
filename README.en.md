# TeamSpace

[Visual walkthrough: from records to a printable PDF](docs/visual-tour.md)

[日本語](README.md) · **English** · [Live demo](https://groupware.yuus-program.com/login?lang=en) · [Release v1.8.0](https://github.com/Yuusuke9228/groupware/releases/tag/v1.8.0) · [Self-hosting](#self-hosting)

**v1.8.0** lets you drag and resize dashboard cards and pin up to three private WEBDB summaries. [Upgrade notes and test coverage (Japanese)](docs/releases/v1.8.0.md)

**v1.7.0** adds department and job-title menus, configurable dashboard grids, cross-database search, private analytics views and conditional alerts. [Upgrade and configuration](docs/releases/v1.7.0.md)

TeamSpace is a self-hosted PHP groupware suite with a **relational app builder and a PDF report designer**. Run a shared calendar, route approvals and track work on a Kanban board. When a spreadsheet no longer fits the job, build a form and a printable report from related records.

For example, a warehouse needs a single sheet with the customer, line items and a scannable order number. Pick fields from your tables, drag them onto the page, and export the result. Here's the editor next to the actual PDF.

| Free layout editor | PDF output (top of page) |
|---|---|
| ![Positioning fields and codes on a sales report](docs/tour/canvas-en.png) | ![Two sales lines totaling JPY 3,000 with a QR code and barcode](docs/tour/canvas-pdf.png) |

## Try a report without installing anything

1. [Sign in to the shared demo](https://groupware.yuus-program.com/login?lang=en) as `admin` or a regular user (`yamada`, `tanaka`, `suzuki`). The demo password is `demo1234`.
2. Open [Web Database → App Studio](https://groupware.yuus-program.com/webdatabase/studio?lang=en). Choose **DEMO-06 売上明細書**. This is a table-based example, separate from the free layout above.
3. Click **All saved rows: PDF**. Look for S-101 (¥20,000) and S-102 (¥40,300). They should add up to **¥60,300**. The server reruns the saved query, not a temporary filter in your browser.

> The shared demo resets periodically. Use fictional data only. Do not send external mail, upload private documents or enter secret calendar URLs. Sample records and report labels are Japanese. Some interface text and documentation are also still in Japanese.

| DEMO-06 · Sales statement | DEMO-10 · Stock count |
|---|---|
| ![Two sales documents totaling JPY 60,300](docs/tour/report-06.png) | ![Book stock, counted stock, variance and sign-off](docs/tour/report-10.png) |
| **DEMO-12 · Manufacturing order** | **DEMO-20 · Operations report** |
| ![Required components, stock and shortages](docs/tour/report-12.png) | ![Order numbers, parts, materials and billing amounts](docs/tour/report-20.png) |

The [20 editable examples](scripts/seed_report_library.php) also include quotes, invoices, labels and expense claims. Some use precomputed totals. These previews show the top of each generated PDF.

## Build your own internal app

| Choose a database | Set document keys, detail rows and print labels |
|---|---|
| ![Web Database catalog with Japanese sample names](docs/tour/db-en.png) | ![Report designer for the sales statement](docs/tour/designer-en.png) |

- **Collect data.** Arrange 20 field types into sections, set required fields and calculate values such as `{Quantity} * {Unit price}` on the server. Enforce mandatory data in the underlying schema too.
- **Follow relationships.** Start with an order line, follow its order to a customer, then branch from any earlier table. Join by forward or reverse references or a nonempty shared key. Choose required or optional matches. Each user needs access to every source.
- **Design the output.** Give columns print labels without renaming fields. Use grouped tables, nested subreports, formulas, bar charts, cross-tabs, QR and Code 128. Download a PDF or a ZIP split by document.
- **Schedule delivery.** Restore earlier versions, overlay a background PDF, and optionally sign the result. Administrators can opt in to delivery to their own registered address. The demo uses a self-signed certificate, not a trusted identity.
- **Extend the UI.** Start with the [summary plugin](public/js/webdb-plugins/summary.js). Review and approve each version. Plugins run with the page's privileges, not in a sandbox.

**Check the grain of the data.** Three items and two payments on the same order can produce six rows. Group payments by order first or present the two lists separately. The query builder accepts up to 12 nodes and 48 columns. Results over 2,000 rows are rejected rather than silently subtotaled. See the [query builder](Services/WebAppQuery.php) and [scale test](tests/e2e/webdb-scale.php).

## Everyday work

| Room and equipment booking | Team Kanban board |
|---|---|
| ![Booking grid with day, week and month controls](docs/tour/room-en.png) | ![Task columns and cards from the Japanese UI](docs/screenshots/task-board.png) |
| **Team calendar** | **Approval workflow** |
| ![Monthly calendar in the Japanese UI](docs/screenshots/schedule-month.png) | ![Workflow overview in the Japanese UI](docs/screenshots/workflow.png) |
| **Messages** | **Announcements** |
| ![Internal inbox in the Japanese UI](docs/screenshots/messages.png) | ![Bulletin board in the Japanese UI](docs/screenshots/bulletin.png) |

| Area | What you can do |
|---|---|
| Home and search | Link existing intranet tools from the portal, see upcoming work and search across modules. |
| Calendars and facilities | Switch between personal and organization day, week and month views. Track participants, book equipment and subscribe to external calendars. Keep tokenized ICS feeds private. |
| Messaging | Use an inbox, starred threads, group chat, attachments and read counts. Target announcements to the company, organizations or selected users. |
| Workflow | Design request forms, route multi-step approvals, delegate decisions and remind approvers about pending requests. |
| Tasks and Visual Boards | Plan with mind maps or flowcharts, link tasks, then move cards between columns. Add checklists, labels and comments. Export boards as JSON, PDF or PNG. |
| Daily reports | Record activities, compare results with monthly goals and export analysis as CSV. |
| Files | Check files out and in, keep versions, set access and request approval. For distribution, issue expiring public or login-only links and revoke them later. |
| Administration | Import contacts, users and organizations via CSV. Manage module access, permissions, email, push notifications, PWA, OIDC, SAML and SCIM. |
| Automation | Schedule requests, reminders and Web Database CSV transfers. Automatic CSV imports append records; replaying a file can create duplicates. |

## Engineering notes and walkthroughs

All four articles are in Japanese. The code, diagrams and sample results are useful alongside the linked source.

- [Yuu’s Memo: follow an order from scheduling to delivery](https://www.yuus-program.com/2026/12/29/teamspace-php-groupware-webdb-pdf/) covers the full workflow with screenshots and a runnable SQL example.
- [note: why adding payment dates changed sales from ¥60,300 to ¥80,300](https://note.com/abcdefgh92834/n/n48b6d22d3550) explains the two-branch join problem.
- [Zenn: querying a million detail records](https://zenn.dev/yuusuke9228/articles/4419ffe4e771be) compares ID and field-value filters. The benchmark retrieves 1,000 rows, not a million-page PDF.
- [Qiita: preventing stale scheduled reports](https://qiita.com/yu9228/items/387a14af5a7b35dc6c6e) walks through a conditional update and the limits of email delivery guarantees.

## Self-hosting

Use PHP 8.3+, Composer 2, MySQL 5.7+ or MariaDB 10.3+, and Apache with rewrite support or Nginx. Choose maintained versions. Install PDO MySQL and the extensions required by Composer; report features also use calendar, GD and OpenSSL. Allow network access for the first PDF font build.

For a **fresh, private test instance**:

```sh
git clone https://github.com/Yuusuke9228/groupware.git
cd groupware
composer install --no-dev
cp config/database_sample.php config/database.php
cp config/config_sample.php config/config.php
```

1. Create an empty UTF-8 database and a dedicated account. Edit the copied database settings: `host`, `port`, `dbname`, `username`, `password` and `charset`. Use `utf8mb4` for the PDO charset, not a collation. Configure the application URL and timezone, and set `debug` to `false` in the app config.
2. Import [the base schema](db/schema.sql) into the empty database. It does **not** include every later feature. Check the [installation guide](https://groupware.yuus-program.com/help/install-manual?lang=en) and [release migrations](docs/releases/) for missing updates in chronological order, including the report library, engine and delivery schema. Do not blindly replay migration or demo reset scripts on a live database.
3. Serve **only** `public/` over HTTPS. Route non-file requests to `public/index.php`. Restrict write access to required storage directories and prevent direct access to private uploads. Keep the site private until you have changed the initial local login (`admin` / `admin123`). Demo credentials are different.
4. Set up only the CLI jobs you need under the service account. Run [mail and reminders](scripts/process_email_queue.php) and [scheduled PDFs](scripts/process_studio_reports.php) every minute if needed; schedule [calendar imports](scripts/process_calendar_imports.php) and [automation](scripts/process_automation_jobs.php) separately. Verify permissions and PHP extensions in both web and CLI environments.
5. For SSO, check the [admin guide](https://groupware.yuus-program.com/help/admin-manual?lang=en). Configure and test recovery access before enforcing it. Test with a regular account as well as an administrator.

**Upgrading from v1.5.0:** back up and test restoration of the database, files and settings. Pause report workers, apply [the delivery migration](db/upgrade_20260611_report_delivery.sql), deploy the new code and install dependencies, then resume workers. For optional signing, configure `TEAMSPACE_PDF_P12` and `TEAMSPACE_PDF_PASSWORD` outside the web root for both PHP environments. See [v1.6.0 limits and rollback](docs/releases/v1.6.0.md).

## Test and contribute

Run `composer install` including development dependencies, then `composer test`. Use an isolated database for [browser and load tests](tests/e2e/). Never run fixture or reset scripts against production.

Found a report that doesn't add up? [Open an issue](https://github.com/Yuusuke9228/groupware/issues) with fictional input rows, the expected result and the actual result. Please omit private data and credentials.

[Contributing](CONTRIBUTING.md) · [GPL-3.0-only](LICENSE) · [Yuusuke9228](https://github.com/Yuusuke9228)
