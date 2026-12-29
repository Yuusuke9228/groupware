<div class="container py-4">
    <div class="row mb-4">
        <div class="col-12">
            <h1 class="h3 mb-2">Help Center</h1>
            <h2 id="studio-help"><a href="<?= BASE_PATH ?>/webdatabase/studio">App Studio</a></h2>
            <p>In free layout, drag on blank paper or Shift-click blocks to select, move and align them together. Saved PDFs and ZIPs support free layouts. Nested layouts are appended in the saved PDF.</p>
            <p>Server PDFs use the saved report and its filters, not the temporary search. ZIP separates up to 20 documents. Owners can restore a revision as a new version.</p>
            <p>Overlay a local PDF up to 10 MB with matching dimensions and one or the same number of pages. This manual overlay stays on your device. Visual stamps are not digital signatures.</p>
            <p>Choose a row label and numeric measure for bar charts, and a column label for pivots. These aggregate all joined rows. Insert a field into GROUPSUM([0-1-2]) or use IF(PAGE()=1,"First","Continued").</p>
            <p>Scheduled PDF stores rasterized backgrounds on the server. Match the aspect ratio and provide one repeating page or the exact page count (10 MB, 10 pages max). Reselect on rescheduling. Cancel to remove the background.</p>
            <p>Administrators can sign their own reports. Demo certificates do not prove identity. Configured certificates require server setup. Immediate exports omit backgrounds.</p>
            <p>Examples: MEDIAN([0-1-2]), RUNNINGVALUE([0-1-2],"Sum"). LOOKUP searches the current authorized rows ("rows"). Join other tables first.</p>
            <p>Final approval saves a workflow PDF. Administrators may opt into delivery of their own scheduled PDFs to their account email.</p>
            <p>Schedule in Tokyo time. A scheduled worker is required. Refresh status to download the latest output within seven days. Saving or restoring removes the schedule and its output.</p>
            <p>Run the query, open Form builder or Report designer, then save the app. Group documents by parent ID and identify lines by child ID. Repeated line IDs count once. Verify totals before printing. Administrators approve plugins.</p>
            <p>Start with customers. Join orders using Reverse if orders point to customers. Add lines under orders or branch from customers. Match keys to join by code. Require match drops unmatched rows. Filters apply after joins.</p>
            <p>Run, choose a view and save by name. Only admins can share. Summary uses the group and measure columns. Multiple branches can repeat amounts. Check the joined rows before totaling. CSV exports all matching detail rows.</p>
            <p class="text-muted mb-0">Operational guides for end users and administrators.</p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5">User Guide</h2>
                    <p class="text-muted">How to use core modules such as Schedule, Workflow, Tasks, Messages, and Daily Reports.</p>
                    <ul class="mb-0">
                        <li>Schedule and participation management</li>
                        <li>Workflow request and approval operations</li>
                        <li>LINE-style group chat with file sharing and read receipts</li>
                        <li>Task board and comments</li>
                        <li>File Sharing module with public/restricted links, address book recipients, and direct email recipients</li>
                        <li>Notifications and unread management</li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5">Administrator Guide</h2>
                    <p class="text-muted">Configuration, security, and operation procedures for administrators.</p>
                    <div class="d-flex flex-wrap gap-2">
                        <a class="btn btn-primary" href="<?= BASE_PATH ?>/help/admin-manual">Open Admin Manual</a>
                        <a class="btn btn-outline-secondary" href="<?= BASE_PATH ?>/help/install-manual">Open Installation Manual</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-body">
            <h2 class="h5">Language</h2>
            <p class="mb-2">Use the language switcher in the header or footer to switch between Japanese and English.</p>
            <div class="d-flex gap-2">
                <a class="btn btn-sm btn-outline-secondary" href="<?= BASE_PATH ?>/locale/ja?redirect=<?= urlencode($_SERVER['REQUEST_URI'] ?? (BASE_PATH . '/help')) ?>">日本語</a>
                <a class="btn btn-sm btn-outline-secondary" href="<?= BASE_PATH ?>/locale/en?redirect=<?= urlencode($_SERVER['REQUEST_URI'] ?? (BASE_PATH . '/help')) ?>">English</a>
            </div>
        </div>
    </div>
</div>
