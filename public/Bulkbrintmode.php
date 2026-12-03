<?php
require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_update_print') {
  header('Content-Type: application/json');

  $issuedDate = trim((string)($_POST['issued_date'] ?? ''));
  $expiryDate = trim((string)($_POST['expiry_date'] ?? ''));
  $selectedRaw = trim((string)($_POST['selected_ids'] ?? '[]'));
  $selectedIds = json_decode($selectedRaw, true);

  if (!is_array($selectedIds) || empty($selectedIds)) {
    echo json_encode(['success' => false, 'message' => 'No records selected.']);
    exit;
  }

  if (count($selectedIds) > 15) {
    echo json_encode(['success' => false, 'message' => 'Maximum 15 records are allowed per print batch.']);
    exit;
  }

  if ($issuedDate === '' || $expiryDate === '') {
    echo json_encode(['success' => false, 'message' => 'Issued Date and Expiry Date are required.']);
    exit;
  }

  $issuedTs = strtotime($issuedDate);
  $expiryTs = strtotime($expiryDate);
  if (!$issuedTs || !$expiryTs) {
    echo json_encode(['success' => false, 'message' => 'Invalid date format provided.']);
    exit;
  }

  if ($expiryTs < $issuedTs) {
    echo json_encode(['success' => false, 'message' => 'Expiry Date cannot be earlier than Issued Date.']);
    exit;
  }

  $cleanIds = [];
  foreach ($selectedIds as $guideId) {
    $clean = strtoupper(str_replace(' ', '', (string)$guideId));
    if ($clean !== '') {
      $cleanIds[] = $clean;
    }
  }

  if (empty($cleanIds)) {
    echo json_encode(['success' => false, 'message' => 'No valid guide IDs found.']);
    exit;
  }

  $cleanIds = array_values(array_unique($cleanIds));
  $placeholders = implode(', ', array_fill(0, count($cleanIds), '?'));

  try {
    $pdo->beginTransaction();

    $sql = "UPDATE guides
            SET reg_date = ?, expiry_date = ?, status = 'Printed'
            WHERE REPLACE(guide_id, ' ', '') IN ($placeholders)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$issuedDate, $expiryDate], $cleanIds));

    $updatedCount = (int)$stmt->rowCount();
    $pdo->commit();

    echo json_encode(['success' => true, 'updated_count' => $updatedCount]);
  } catch (Throwable $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'message' => 'Database update failed.']);
  }
  exit;
}

$allGuides = [];

try {
  $sql = "SELECT g.guide_id, g.name_initials, g.name_nick, g.nic, g.address1, g.address2, g.languages, g.status, g.reg_date, g.expiry_date, t.type_name
          FROM guides g
          JOIN guide_types t ON g.guide_type_id = t.id
          ORDER BY g.guide_id ASC";
  $stmt = $pdo->query($sql);

  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $type = strtolower(trim((string)($row['type_name'] ?? '')));
    $category = 'National';
    if ($type === 'chauffeur') {
      $category = 'Chauffeur';
    } elseif ($type === 'site') {
      $category = 'Site';
    } elseif ($type === 'area' || $type === 'regional') {
      $category = 'Area';
    }

    $issued = '';
    if (!empty($row['reg_date']) && $row['reg_date'] !== '0000-00-00') {
      $regTimestamp = strtotime($row['reg_date']);
      $issued = $regTimestamp ? date('d/m/Y', $regTimestamp) : '';
    }

    $expiry = '';
    if (!empty($row['expiry_date']) && $row['expiry_date'] !== '0000-00-00') {
      $timestamp = strtotime($row['expiry_date']);
      $expiry = $timestamp ? date('d/m/Y', $timestamp) : '';
    }

    $addressParts = [];
    if (!empty($row['address1'])) {
      $addressParts[] = trim((string)$row['address1']);
    }
    if (!empty($row['address2'])) {
      $addressParts[] = trim((string)$row['address2']);
    }
    $address = implode(', ', $addressParts);

    $allGuides[] = [
      'id' => (string)($row['guide_id'] ?? ''),
      'name' => (string)($row['name_initials'] ?? ''),
      'nick' => (string)($row['name_nick'] ?? ''),
      'nic' => (string)($row['nic'] ?? ''),
      'languages' => (string)($row['languages'] ?? ''),
      'address' => $address,
      'category' => $category,
      'status' => (string)($row['status'] ?? 'Pending'),
      'regDate' => (string)($row['reg_date'] ?? ''),
      'expiryDate' => (string)($row['expiry_date'] ?? ''),
      'issued' => $issued,
      'expiry' => $expiry
    ];
  }
} catch (Throwable $e) {
  $allGuides = [];
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Bulk Print Mode</title>
  <link rel="stylesheet" href="../assets/css/Bulkbrintmode.css?v=20261203a">
  <link rel="stylesheet" href="../assets/css/idcardpreview.css?v=20260625">
</head>
<body>
  <div class="page">
    <header class="topbar">
      <a id="back-button" href="dashboard.php" class="back-btn" aria-label="Go back to previous page" data-fallback="dashboard.php">
        <span aria-hidden="true" class="back-btn__icon">←</span>
        <span>Back</span>
      </a>
      <div class="titlewrap">
        <div>
          <h1>Bulk Print Mode</h1>
          <p>Select up to <strong id="max-selection-label">15</strong> guide records to send to printer</p>
        </div>
      </div>

      <div class="actions">
        <label>
          Guide Category
          <select id="category-filter">
            <option value="national">National Guide</option>
            <option value="chauffeur">Chauffeur Guide</option>
            <option value="area">Area Guide</option>
            <option value="site">Site Guide</option>
          </select>
        </label>
        <label>
          Filter Type
          <select id="status-filter">
            <option value="all-data">All Data</option>
            <option value="recently-added">Recently Added</option>
            <option value="printed">Printed</option>
            <option value="not-printed">Not Printed</option>
            <option value="old-data">Old Data</option>
            <option value="expiry-date">Expiry Date</option>
          </select>
        </label>
        <button id="load-guides" class="btn btn-primary" type="button">Load Guides</button>
      </div>
    </header>

    <main class="content">
      <div id="warning-box" class="notice notice-warning hidden"></div>
      <div id="success-box" class="notice notice-success hidden"></div>

      <section class="stats">
        <article>
          <h2>Total Records</h2>
          <p id="stat-total">0</p>
        </article>
        <article>
          <h2>Selected</h2>
          <p><span id="stat-selected">0</span> / <span id="stat-max">15</span></p>
        </article>
        <article>
          <h2>Ready to Print</h2>
          <p id="stat-ready">0</p>
        </article>
      </section>

      <section id="capacity-card" class="capacity hidden">
        <div class="capacity-row">
          <span>Selection Capacity</span>
          <span id="capacity-text">0 of 15 slots used</span>
        </div>
        <div class="bar-bg">
          <div id="capacity-bar" class="bar-fill" style="width: 0%"></div>
        </div>
      </section>

      <section class="table-card">
        <div id="print-loading-banner" class="print-loading-banner hidden" aria-live="polite">
          <div class="print-loading-banner__spinner" aria-hidden="true"></div>
          <div class="print-loading-banner__text">
            <strong>Sending to Printer...</strong>
            <span>Please wait until the bulk print process is completed.</span>
          </div>
        </div>

        <div class="table-toolbar">
          <div class="selection-panel">
            <div class="selection-panel__label">Selection Summary</div>
            <div class="selection-panel__value">
              <strong id="footer-count">0</strong>
              <span>/ 15 records selected</span>
            </div>
            <button id="clear-all" type="button" class="text-btn hidden">Clear all</button>
          </div>
          <div class="print-action-bar">
            <label class="date-field">
              <span class="date-field__label">Issued Date</span>
              <input type="date" id="bulk-issued-date" class="date-field__input">
            </label>
            <label class="date-field">
              <span class="date-field__label">Expiry Date</span>
              <input type="date" id="bulk-expiry-date" class="date-field__input">
            </label>
            <button id="print-btn" class="btn btn-primary print-btn-hero" type="button" disabled>Print Selected (Max 15)</button>
          </div>
        </div>

        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th class="col-select"><button id="select-all" type="button" title="Select guides on this page (up to 15)">Select</button></th>
                <th>Guide ID</th>
                <th>Full Name</th>
                <th>Nick Name</th>
                <th>NIC Number</th>
                <th>Languages</th>
                <th>Address</th>
                <th>Category</th>
                <th>Status</th>
                <th>Issued Date</th>
                <th>Expiry Date</th>
              </tr>
            </thead>
            <tbody id="guides-tbody"></tbody>
          </table>
        </div>

        <nav class="table-pagination" aria-label="Guide pages">
          <span id="page-info" aria-live="polite"></span>
          <div class="table-pagination__buttons">
            <button id="prev-page" class="btn pagination-btn" type="button">Previous</button>
            <button id="next-page" class="btn pagination-btn" type="button">Next</button>
          </div>
        </nav>

      </section>

      <footer class="printer-note">
        Printer: Zebra ZC300 (Duplex CR80) | Card Size: CR80 | 85.6 x 54.0 mm
      </footer>
    </main>
  </div>

  <?php include 'idcardpreview.php'; ?>

  <script>
    window.BULK_PRINT_GUIDES = <?php echo json_encode($allGuides, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
  </script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js" crossorigin="anonymous"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js" crossorigin="anonymous"></script>
  <script src="../assets/js/idcardpreview.js?v=20261203b"></script>
  <script src="../assets/js/Bulkbrintmode.js?v=20261203b"></script>
</body>
</html>
