# TeamSpace | Build a printable sales report

A shipping clerk needs a single document, not access to every customer and sales record. TeamSpace combines calendars, approvals, Kanban boards and daily reports with a database and a visual report designer on your own PHP server.

[Try the shared demo](https://groupware.yuus-program.com/login?lang=en) · [Demo credentials and setup](../README.en.md) · [Get v1.8.0](https://github.com/Yuusuke9228/groupware/releases/tag/v1.8.0)

![Workflow: choose records, place fields, check the PDF](workflow-en.png)

## 1. Choose the data

Keep customer details separate from sales lines. In Web Database, choose the fields you need for the document. The interface below is in English; the demo records are Japanese.

![Web Database with demo tables](tour/db-en.png)

## 2. Design the page

In App Studio, position the recipient, document number and repeating detail table. The preview below also includes a QR code and a barcode.

![Free-layout report editor with fields on the canvas](tour/canvas-en.png)

## 3. Check the result

This sample has two lines: JPY 1,000 and JPY 2,000. The printed total is JPY 3,000. Check line counts as well as totals when you join tables.

![Actual PDF output with two sales lines](tour/canvas-pdf.png)

**Try a different example without installing anything.** In the shared demo, open Web Database → App Studio and choose DEMO-06. Use **All saved rows: PDF**. This table-based report should total JPY 60,300, not JPY 3,000. Use sample data only; do not enter confidential information.
