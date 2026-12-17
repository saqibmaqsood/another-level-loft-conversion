<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
$db = getDB();
require_once __DIR__ . '/includes/sites.php';

// Multi-Site Setup
$isAllSites = isAllSitesMode();
$activeSite = getActiveSite();
$siteFilter = buildSiteFilterSql('site_id', 'AND');

// Handle Month & Year navigation (default to current month & year)
$currentYear   = (int)date('Y');
$currentMonth  = (int)date('n');
$selectedYear  = isset($_GET['year']) ? (int)$_GET['year'] : $currentYear;
$selectedMonth = isset($_GET['month']) ? (int)$_GET['month'] : $currentMonth;

if ($selectedMonth < 1) {
    $selectedMonth = 12;
    $selectedYear--;
} elseif ($selectedMonth > 12) {
    $selectedMonth = 1;
    $selectedYear++;
}

$monthStr = sprintf('%04d-%02d', $selectedYear, $selectedMonth);
$monthName = date('F Y', strtotime("{$selectedYear}-{$selectedMonth}-01"));

// Prev and Next month links
$prevMonth = $selectedMonth - 1;
$prevYear  = $selectedYear;
if ($prevMonth < 1) { $prevMonth = 12; $prevYear--; }

$nextMonth = $selectedMonth + 1;
$nextYear  = $selectedYear;
if ($nextMonth > 12) { $nextMonth = 1; $nextYear++; }

$redirectUrl = "calendar.php?year={$selectedYear}&month={$selectedMonth}";

// Handle POST Actions: Block Holiday / Vacation, Unblock, Manual Lead Booking
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = $_POST['action'] ?? '';
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_msg'] = 'Security validation failed. Please refresh and try again.';
        $_SESSION['flash_type'] = 'error';
        header("Location: {$redirectUrl}");
        exit;
    }

    if ($action === 'block_holiday') {
        $startDate = trim($_POST['holiday_start_date'] ?? '');
        $endDate   = trim($_POST['holiday_end_date'] ?? '');
        $slot      = trim($_POST['holiday_slot'] ?? 'All Day');
        $reason    = trim($_POST['holiday_reason'] ?? 'Holiday / Unavailable');
        $siteId    = (int)($_POST['holiday_site_id'] ?? 0);
        $notes     = trim($_POST['holiday_notes'] ?? '');

        if ($reason === '') {
            $reason = 'Holiday / Unavailable';
        }
        if (!in_array($slot, ['All Day', 'Morning', 'Afternoon'], true)) {
            $slot = 'All Day';
        }
        if (empty($endDate) || $endDate < $startDate) {
            $endDate = $startDate;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $startTs = strtotime($startDate);
            $endTs   = strtotime($endDate);
            if ($startTs !== false && $endTs !== false) {
                $daysCount = 0;
                $maxDays = 90;
                $checkStmt = $db->prepare("SELECT id FROM blocked_dates WHERE block_date = ? AND slot = ? AND site_id = ? LIMIT 1");
                $updStmt   = $db->prepare("UPDATE blocked_dates SET reason = ?, notes = ? WHERE id = ?");
                $insStmt   = $db->prepare("INSERT INTO blocked_dates (block_date, slot, reason, notes, site_id, created_at) VALUES (?, ?, ?, ?, ?, datetime('now'))");

                for ($ts = $startTs; $ts <= $endTs && $daysCount < $maxDays; $ts = strtotime('+1 day', $ts)) {
                    $dStr = date('Y-m-d', $ts);
                    $checkStmt->execute([$dStr, $slot, $siteId]);
                    $existingId = $checkStmt->fetchColumn();
                    if ($existingId) {
                        $updStmt->execute([$reason, $notes, $existingId]);
                    } else {
                        $insStmt->execute([$dStr, $slot, $reason, $notes, $siteId]);
                    }
                    $daysCount++;
                }

                $rangeText = ($startDate === $endDate) ? $startDate : "{$startDate} to {$endDate}";
                $_SESSION['flash_msg'] = "Blocked {$daysCount} day(s) ({$rangeText} — {$slot}) for \"{$reason}\".";
                $_SESSION['flash_type'] = 'success';
                header("Location: {$redirectUrl}");
                exit;
            }
        }

        $_SESSION['flash_msg'] = 'Please enter valid start and end dates.';
        $_SESSION['flash_type'] = 'error';
        header("Location: {$redirectUrl}");
        exit;
    }

    if ($action === 'unblock_date') {
        $blockId = (int)($_POST['block_id'] ?? 0);
        if ($blockId > 0) {
            $delStmt = $db->prepare("DELETE FROM blocked_dates WHERE id = ?");
            $delStmt->execute([$blockId]);
            $_SESSION['flash_msg'] = 'Holiday / date block removed. Slot is now open for bookings.';
            $_SESSION['flash_type'] = 'success';
        }
        header("Location: {$redirectUrl}");
        exit;
    }

    if ($action === 'manual_book') {
        $bDate     = trim($_POST['block_date'] ?? '');
        $bSlot     = trim($_POST['block_slot'] ?? '');
        $bSiteId   = (int)($_POST['block_site_id'] ?? ($activeSite ? $activeSite['id'] : 1));
        $bName     = trim($_POST['block_name'] ?? 'Admin Reserved');
        $bPhone    = trim($_POST['block_phone'] ?? '0800 0862744');
        $bProperty = trim($_POST['block_property'] ?? 'General');
        $bPostcode = strtoupper(trim($_POST['block_postcode'] ?? 'NORTH WEST'));
        $bNotes    = trim($_POST['block_notes'] ?? 'Reserved via Admin Calendar');

        if (!empty($bDate) && !empty($bSlot)) {
            $refId = 'AL-' . date('ymd') . '-' . strtoupper(substr(uniqid(), -4));
            $stmt = $db->prepare("
                INSERT INTO bookings (
                    site_id, reference_id, property_type, postcode, address, loft_height,
                    preferred_date, preferred_slot, name, phone, email, status,
                    internal_notes, source_page, ip_address, device_type, browser, location_city,
                    created_at, updated_at
                ) VALUES (
                    ?, ?, ?, ?, '', 'Standard',
                    ?, ?, ?, ?, '', 'survey_booked',
                    ?, 'admin_calendar', '127.0.0.1', 'Desktop', 'Admin Panel', 'Local',
                    datetime('now'), datetime('now')
                )
            ");
            $stmt->execute([$bSiteId, $refId, $bProperty, $bPostcode, $bDate, $bSlot, $bName, $bPhone, $bNotes]);
            $_SESSION['flash_msg'] = "Slot {$bSlot} on {$bDate} reserved for {$bName}.";
            $_SESSION['flash_type'] = 'success';
            header("Location: {$redirectUrl}");
            exit;
        }
    }
}

// Fetch all bookings for this month (with multi-site filter)
$calSql = "
    SELECT * FROM bookings 
    WHERE preferred_date LIKE ? 
      AND LOWER(status) NOT IN ('cancelled', 'lost', 'spam')
      " . $siteFilter['clause'] . "
    ORDER BY preferred_date ASC, preferred_slot ASC
";
$stmt = $db->prepare($calSql);
$calParams = array_merge(["{$monthStr}%"], $siteFilter['params']);
$stmt->execute($calParams);
$monthBookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Map bookings by date string YYYY-MM-DD
$bookingsByDate = [];
foreach ($monthBookings as $b) {
    $d = $b['preferred_date'];
    if (!isset($bookingsByDate[$d])) {
        $bookingsByDate[$d] = [];
    }
    $bookingsByDate[$d][] = $b;
}

// Fetch blocked dates / holidays for this month
$blocksByDate = [];
$upcomingBlocks = [];
try {
    if ($isAllSites) {
        $blkStmt = $db->prepare("SELECT * FROM blocked_dates WHERE block_date LIKE ? ORDER BY block_date ASC, slot ASC");
        $blkStmt->execute(["{$monthStr}%"]);
    } else {
        $activeIdInt = (int)($activeSite['id'] ?? 1);
        $blkStmt = $db->prepare("SELECT * FROM blocked_dates WHERE block_date LIKE ? AND (site_id = 0 OR site_id = ?) ORDER BY block_date ASC, slot ASC");
        $blkStmt->execute(["{$monthStr}%", $activeIdInt]);
    }
    foreach ($blkStmt->fetchAll(PDO::FETCH_ASSOC) as $blk) {
        $blocksByDate[$blk['block_date']][] = $blk;
    }

    // Also fetch all upcoming/current blocked dates for quick management list
    $todayStr = date('Y-m-d');
    if ($isAllSites) {
        $upStmt = $db->prepare("SELECT * FROM blocked_dates WHERE block_date >= ? ORDER BY block_date ASC, slot ASC LIMIT 50");
        $upStmt->execute([$todayStr]);
    } else {
        $activeIdInt = (int)($activeSite['id'] ?? 1);
        $upStmt = $db->prepare("SELECT * FROM blocked_dates WHERE block_date >= ? AND (site_id = 0 OR site_id = ?) ORDER BY block_date ASC, slot ASC LIMIT 50");
        $upStmt->execute([$todayStr, $activeIdInt]);
    }
    $upcomingBlocks = $upStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    // Graceful fallback if table not yet initialized
}

// Calendar grid calculations
$daysInMonth = function_exists('cal_days_in_month') 
    ? cal_days_in_month(CAL_GREGORIAN, $selectedMonth, $selectedYear) 
    : (int)date('t', strtotime(sprintf('%04d-%02d-01', $selectedYear, $selectedMonth)));
$firstDayOfWeek = (int)date('N', strtotime("{$selectedYear}-{$selectedMonth}-01")); // 1 (Mon) to 7 (Sun)

$defaultModalDate = ($selectedYear === $currentYear && $selectedMonth === $currentMonth)
    ? date('Y-m-d')
    : sprintf('%04d-%02d-01', $selectedYear, $selectedMonth);

$pageTitle = "Interactive Booking Calendar";
$activeNav = "calendar";
require_once __DIR__ . '/includes/header.php';
?>

<div class="calendar-admin-wrap">
  
  <!-- Platform Quick Filter Strip -->
  <div class="site-tabs-bar" style="display:flex;align-items:center;gap:8px;overflow-x:auto;padding-bottom:12px;margin-bottom:16px">
    <span style="font-size:12px;font-weight:700;color:#718096;text-transform:uppercase;margin-right:4px">Platform:</span>
    <a href="?switch_site=all&year=<?php echo $selectedYear; ?>&month=<?php echo $selectedMonth; ?>" class="site-tab-pill <?php echo $isAllSites ? 'active' : ''; ?>" style="text-decoration:none;padding:5px 12px;border-radius:20px;font-size:12px;font-weight:600;display:inline-flex;align-items:center;gap:6px;border:1px solid <?php echo $isAllSites ? '#1A202C' : '#CBD5E1'; ?>;background:<?php echo $isAllSites ? '#1A202C' : '#FFFFFF'; ?>;color:<?php echo $isAllSites ? '#FFFFFF' : '#4A5568'; ?>">
      <span>🌐 All Sites Combined</span>
    </a>
    <?php foreach (getAllSites() as $st): $isActiveSt = (!$isAllSites && $activeSite && $activeSite['id'] == $st['id']); ?>
      <a href="?switch_site=<?php echo $st['id']; ?>&year=<?php echo $selectedYear; ?>&month=<?php echo $selectedMonth; ?>" class="site-tab-pill <?php echo $isActiveSt ? 'active' : ''; ?>" style="text-decoration:none;padding:5px 12px;border-radius:20px;font-size:12px;font-weight:600;display:inline-flex;align-items:center;gap:6px;border:1px solid <?php echo $isActiveSt ? $st['color'] : '#CBD5E1'; ?>;background:<?php echo $isActiveSt ? $st['color'] : '#FFFFFF'; ?>;color:<?php echo $isActiveSt ? '#FFFFFF' : '#4A5568'; ?>">
        <span style="width:8px;height:8px;border-radius:50%;background:<?php echo $isActiveSt ? '#FFFFFF' : $st['color']; ?>;display:inline-block"></span>
        <span><?php echo htmlspecialchars($st['name']); ?></span>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- Calendar Header Bar -->
  <div class="panel-card calendar-header-card">
    <div class="calendar-header-flex">
      <div class="calendar-title-box">
        <h2 class="calendar-month-title">
          <?php echo htmlspecialchars($monthName); ?>
        </h2>
        <span class="badge badge-survey_booked calendar-appointments-badge">
          <?php echo count($monthBookings); ?> Survey Appointments
        </span>
      </div>

      <div class="calendar-controls-box">
        <div class="calendar-nav-buttons">
          <a href="calendar.php?year=<?php echo $prevYear; ?>&month=<?php echo $prevMonth; ?>" class="btn btn-secondary btn-sm cal-nav-btn" title="Previous Month">
            <span class="cal-nav-arrow">&larr;</span> <span class="cal-nav-text-desktop">Previous Month</span><span class="cal-nav-text-mobile">Prev</span>
          </a>
          <a href="calendar.php?year=<?php echo $currentYear; ?>&month=<?php echo $currentMonth; ?>" class="btn btn-secondary btn-sm cal-nav-btn cal-nav-today" title="Current Month">
            <span class="cal-nav-text-desktop">Current (<?php echo date('M Y'); ?>)</span><span class="cal-nav-text-mobile"><?php echo date('M Y'); ?></span>
          </a>
          <a href="calendar.php?year=<?php echo $nextYear; ?>&month=<?php echo $nextMonth; ?>" class="btn btn-secondary btn-sm cal-nav-btn" title="Next Month">
            <span class="cal-nav-text-desktop">Next Month</span><span class="cal-nav-text-mobile">Next</span> <span class="cal-nav-arrow">&rarr;</span>
          </a>
        </div>
        <button type="button" class="btn btn-primary btn-sm cal-reserve-btn" onclick="openManualBookModal(null, 'holiday')">
          <span>+ Block Holiday / Slot</span>
        </button>
      </div>
    </div>
  </div>

  <!-- Main Calendar Grid Card -->
  <div class="panel-card calendar-grid-card">
    <!-- Day Names Header -->
    <div class="calendar-days-header">
      <div class="cal-day-header-cell"><span class="day-full">Monday</span><span class="day-short">Mon</span></div>
      <div class="cal-day-header-cell"><span class="day-full">Tuesday</span><span class="day-short">Tue</span></div>
      <div class="cal-day-header-cell"><span class="day-full">Wednesday</span><span class="day-short">Wed</span></div>
      <div class="cal-day-header-cell"><span class="day-full">Thursday</span><span class="day-short">Thu</span></div>
      <div class="cal-day-header-cell"><span class="day-full">Friday</span><span class="day-short">Fri</span></div>
      <div class="cal-day-header-cell"><span class="day-full">Saturday</span><span class="day-short">Sat</span></div>
      <div class="cal-day-header-cell"><span class="day-full">Sunday</span><span class="day-short">Sun</span></div>
    </div>

    <!-- Days Grid -->
    <div class="calendar-days-grid">
      <?php
      // 1. Empty cells before day 1
      for ($i = 1; $i < $firstDayOfWeek; $i++) {
          echo '<div class="cal-day-empty"></div>';
      }

      // 2. Day cells
      for ($day = 1; $day <= $daysInMonth; $day++) {
          $dateFormatted = sprintf('%04d-%02d-%02d', $selectedYear, $selectedMonth, $day);
          $dayOfWeek = (int)date('N', strtotime($dateFormatted));
          $isSunday = ($dayOfWeek === 7);
          $dayBookings = $bookingsByDate[$dateFormatted] ?? [];
          $dayBlocks   = $blocksByDate[$dateFormatted] ?? [];
          $slotCount   = count($dayBookings);
          $blockCount  = count($dayBlocks);

          $hasAllDayBlock = false;
          foreach ($dayBlocks as $blk) {
              if (strcasecmp($blk['slot'], 'All Day') === 0) {
                  $hasAllDayBlock = true;
                  break;
              }
          }
          $isFull = ($slotCount >= 2 || $hasAllDayBlock);
          $hasAnyActivity = ($slotCount > 0 || $blockCount > 0);
          ?>
          <div 
            class="cal-day-cell <?php echo $isSunday ? 'cal-day-sunday' : ''; ?> <?php echo $slotCount > 0 ? 'has-bookings' : ''; ?> <?php echo $blockCount > 0 ? 'has-holiday' : ''; ?>"
            style="cursor:pointer"
            <?php if ($hasAnyActivity): ?>
            onclick="handleDayCellClick('<?php echo $dateFormatted; ?>', <?php echo htmlspecialchars(json_encode($dayBookings)); ?>, <?php echo htmlspecialchars(json_encode($dayBlocks)); ?>)"
            title="Click to view appointments or manage blocks for <?php echo $dateFormatted; ?>"
            <?php else: ?>
            onclick="openManualBookModal('<?php echo $dateFormatted; ?>', 'holiday')"
            title="Click to block holiday or reserve slot on <?php echo $dateFormatted; ?>"
            <?php endif; ?>
          >
            <div class="cal-day-top">
              <span class="cal-day-number">
                <?php echo $day; ?>
              </span>
              <?php if ($hasAllDayBlock): ?>
                <span class="badge cal-badge-holiday">BLOCKED</span>
              <?php elseif ($isFull): ?>
                <span class="badge cal-badge-full">FULL</span>
              <?php elseif ($blockCount > 0 && $slotCount === 0): ?>
                <span class="badge cal-badge-holiday">BLOCKED</span>
              <?php elseif ($slotCount > 0): ?>
                <span class="badge cal-badge-booked">
                  <span class="booked-full"><?php echo $slotCount; ?> booked</span>
                  <span class="booked-short"><?php echo $slotCount; ?></span>
                </span>
              <?php endif; ?>
            </div>

            <!-- Mobile Booking / Holiday Count Pill -->
            <?php if ($blockCount > 0): ?>
              <div class="cal-mobile-booking-pill cal-mobile-holiday-pill">
                <span class="cal-mobile-count"><?php echo $slotCount > 0 ? ($slotCount . '+OFF') : 'OFF'; ?></span>
              </div>
            <?php elseif ($slotCount > 0): ?>
              <div class="cal-mobile-booking-pill">
                <span class="cal-mobile-count"><?php echo $slotCount; ?></span>
              </div>
            <?php endif; ?>

            <!-- Desktop List of Blocks & Bookings on this day -->
            <div class="cal-bookings-list">
              <?php foreach ($dayBlocks as $blk): ?>
                <?php
                  $blkSiteId = (int)($blk['site_id'] ?? 0);
                  $blkSiteObj = $blkSiteId > 0 ? getSiteById($blkSiteId) : null;
                  $blkScope = $blkSiteObj ? $blkSiteObj['short_name'] : 'All Sites';
                ?>
                <div
                  class="cal-block-pill"
                  onclick="event.stopPropagation(); handleDayCellClick('<?php echo $dateFormatted; ?>', <?php echo htmlspecialchars(json_encode($dayBookings)); ?>, <?php echo htmlspecialchars(json_encode($dayBlocks)); ?>)"
                  title="<?php echo htmlspecialchars($blk['reason']); ?> (<?php echo htmlspecialchars($blk['slot']); ?>)"
                >
                  <div class="cal-lead-slot-row">
                    <span>🚫 <?php echo htmlspecialchars($blk['slot']); ?></span>
                    <span class="mono-badge" style="font-size:10px;padding:0 4px;background:#FEE2E2;color:#991B1B;border-color:#FECACA;font-weight:700"><?php echo htmlspecialchars($blkScope); ?></span>
                  </div>
                  <div class="cal-block-reason">
                    <?php echo htmlspecialchars($blk['reason']); ?>
                  </div>
                </div>
              <?php endforeach; ?>

              <?php foreach ($dayBookings as $bk): ?>
                <?php
                  $bSiteId = (int)($bk['site_id'] ?? 1);
                  $bSite = getSiteById($bSiteId);
                  $bColor = $bSite ? $bSite['color'] : '#2D4428';
                  $bShort = $bSite ? $bSite['short_name'] : 'AL';
                ?>
                <div 
                  class="cal-lead-pill" 
                  style="border-left: 3.5px solid <?php echo htmlspecialchars($bColor); ?>"
                  onclick="event.stopPropagation(); viewBookingDetails(<?php echo htmlspecialchars(json_encode($bk)); ?>)"
                  title="<?php echo htmlspecialchars($bSite ? $bSite['name'] : 'Site'); ?> - <?php echo htmlspecialchars($bk['name']); ?>"
                >
                  <div class="cal-lead-slot-row">
                    <span class="cal-lead-slot"><?php echo htmlspecialchars($bk['preferred_slot']); ?></span>
                    <span class="mono-badge" style="font-size:10px;padding:0 4px;background:<?php echo htmlspecialchars($bColor); ?>18;color:<?php echo htmlspecialchars($bColor); ?>;border-color:<?php echo htmlspecialchars($bColor); ?>40;font-weight:700"><?php echo htmlspecialchars($bShort); ?></span>
                    <span class="cal-lead-postcode"><?php echo htmlspecialchars($bk['postcode']); ?></span>
                  </div>
                  <div class="cal-lead-name">
                    <?php echo htmlspecialchars($bk['name']); ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
          <?php
      }

      // 3. Trailing blank cells
      $totalCells = ($firstDayOfWeek - 1) + $daysInMonth;
      $remainingCells = (7 - ($totalCells % 7)) % 7;
      for ($i = 0; $i < $remainingCells; $i++) {
          echo '<div class="cal-day-empty"></div>';
      }
      ?>
    </div>
  </div>

  <!-- Upcoming Holidays & Blocked Dates Management Card -->
  <div class="panel-card" style="margin-top:20px;padding:20px">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:14px">
      <div>
        <h3 style="margin:0;font-size:16px;font-weight:700;color:#1E293B">Blocked Dates, Holidays &amp; Vacations</h3>
        <p style="margin:4px 0 0;font-size:12.5px;color:#64748B">Customers cannot book surveys on these dates across your selected websites.</p>
      </div>
      <button type="button" class="btn btn-secondary btn-sm" onclick="openManualBookModal(null, 'holiday')">+ Add Holiday / Vacation</button>
    </div>

    <?php if (empty($upcomingBlocks)): ?>
      <div style="background:#F8FAFC;border:1px dashed #CBD5E1;border-radius:8px;padding:16px;text-align:center;font-size:13px;color:#64748B">
        No upcoming holidays or blocked dates scheduled. Click <strong>+ Block Holiday / Slot</strong> (or any empty day on the calendar) to block dates.
      </div>
    <?php else: ?>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:10px">
        <?php foreach ($upcomingBlocks as $ub): 
          $ubSiteId = (int)($ub['site_id'] ?? 0);
          $ubSite = $ubSiteId > 0 ? getSiteById($ubSiteId) : null;
          $ubScope = $ubSite ? $ubSite['short_name'] : 'All Websites';
        ?>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;background:#FEF2F2;border:1px solid #FECACA;border-left:4px solid #DC2626;border-radius:8px;padding:10px 12px">
            <div style="min-width:0">
              <div style="font-size:13px;font-weight:700;color:#991B1B;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                🚫 <?php echo htmlspecialchars($ub['reason']); ?>
              </div>
              <div style="font-size:11.5px;color:#7F1D1D;margin-top:2px">
                <strong><?php echo date('d M Y', strtotime($ub['block_date'])); ?></strong> &bull; <?php echo htmlspecialchars($ub['slot']); ?> &bull; <?php echo htmlspecialchars($ubScope); ?>
              </div>
            </div>
            <form method="POST" action="<?php echo htmlspecialchars($redirectUrl); ?>" style="margin:0;flex-shrink:0">
              <input type="hidden" name="action" value="unblock_date">
              <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCSRFToken()); ?>">
              <input type="hidden" name="block_id" value="<?php echo (int)$ub['id']; ?>">
              <button type="submit" class="btn btn-secondary btn-sm" style="padding:5px 10px;font-size:11.5px;color:#B91C1C;border-color:#FCA5A5;background:#FFFFFF">Unblock</button>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Modal 1: Day Details (Bookings + Holidays/Blocks) -->
<div class="panel-modal-overlay" id="leadDetailModal" style="display:none">
  <div class="panel-modal-card">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid #E2E8F0">
      <h3 style="font-family:'Manrope',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;font-size:18px;font-weight:700;margin:0;color:#1E293B;letter-spacing:-0.2px" id="mLeadTitle">Survey Appointment</h3>
      <button type="button" class="btn-close-modal" onclick="closeModal('leadDetailModal')">&times;</button>
    </div>

    <div id="mLeadBody" style="display:grid;gap:12px;font-size:13.5px;max-height:65vh;overflow-y:auto">
      <!-- Injected via JS -->
    </div>

    <div style="display:flex;justify-content:flex-end;flex-wrap:wrap;gap:10px;margin-top:20px;padding-top:14px;border-top:1px solid #E2E8F0">
      <button type="button" id="mDayAddBlockBtn" class="btn btn-secondary btn-sm" style="display:none">+ Block / Add on this Date</button>
      <a href="bookings.php" id="mLeadLink" class="btn btn-primary btn-sm">Open in Leads Manager &rarr;</a>
      <button type="button" class="btn btn-secondary btn-sm" onclick="closeModal('leadDetailModal')">Close</button>
    </div>
  </div>
</div>

<!-- Modal 2: Block Holiday / Reserve Slot -->
<div class="panel-modal-overlay" id="manualBookModal" style="display:none">
  <div class="panel-modal-card">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;padding-bottom:12px;border-bottom:1px solid #E2E8F0">
      <h3 style="font-family:'Manrope',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;font-size:18px;font-weight:700;margin:0;color:#1E293B;letter-spacing:-0.2px">Manage Calendar Slot</h3>
      <button type="button" class="btn-close-modal" onclick="closeModal('manualBookModal')">&times;</button>
    </div>

    <!-- Mode Switcher Tabs -->
    <div class="cal-modal-tabs">
      <button type="button" class="cal-modal-tab-btn active" id="tabBtnHoliday" onclick="switchCalendarModalTab('holiday')">🚫 Block Holiday / Vacation</button>
      <button type="button" class="cal-modal-tab-btn" id="tabBtnLead" onclick="switchCalendarModalTab('lead')">📋 Reserve Lead Slot</button>
    </div>

    <!-- Tab 1: Block Holiday / Vacation Form -->
    <form id="holidayBlockForm" method="POST" action="<?php echo htmlspecialchars($redirectUrl); ?>">
      <input type="hidden" name="action" value="block_holiday">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCSRFToken()); ?>">

      <div class="cal-reason-chips">
        <button type="button" class="cal-reason-chip" onclick="setHolidayReason('Client Vacation')">Client Vacation</button>
        <button type="button" class="cal-reason-chip" onclick="setHolidayReason('Holiday / Closed')">Holiday / Closed</button>
        <button type="button" class="cal-reason-chip" onclick="setHolidayReason('Bank Holiday')">Bank Holiday</button>
        <button type="button" class="cal-reason-chip" onclick="setHolidayReason('Surveyor Unavailable')">Surveyor Unavailable</button>
      </div>

      <div style="margin-bottom:14px">
        <label class="form-label">Holiday / Block Reason *</label>
        <input type="text" id="holidayReasonInput" name="holiday_reason" class="form-input" value="Holiday / Vacation" placeholder="e.g. Client Vacation, Christmas Break, Bank Holiday" required>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:14px">
        <div>
          <label class="form-label">From Date *</label>
          <input type="date" id="holidayStartDate" name="holiday_start_date" class="form-input" required value="<?php echo htmlspecialchars($defaultModalDate); ?>">
        </div>
        <div>
          <label class="form-label">To Date <span style="font-weight:400;color:#64748B">(same day or range)</span></label>
          <input type="date" id="holidayEndDate" name="holiday_end_date" class="form-input" value="<?php echo htmlspecialchars($defaultModalDate); ?>">
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:14px">
        <div>
          <label class="form-label">Block Time *</label>
          <select name="holiday_slot" class="form-input" required>
            <option value="All Day" selected>All Day (Full Day Closed)</option>
            <option value="Morning">Morning Only (08:30 – 12:00)</option>
            <option value="Afternoon">Afternoon Only (12:00 – 16:30)</option>
          </select>
        </div>
        <div>
          <label class="form-label">Apply To *</label>
          <select name="holiday_site_id" class="form-input">
            <option value="0" selected>All Websites (Recommended)</option>
            <?php foreach (getAllSites() as $st): ?>
              <option value="<?php echo $st['id']; ?>"><?php echo htmlspecialchars($st['name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div style="margin-bottom:18px">
        <label class="form-label">Notes <span style="font-weight:400;color:#64748B">(Optional)</span></label>
        <textarea name="holiday_notes" class="form-input" style="height:56px;resize:vertical" placeholder="Optional note for team..."></textarea>
      </div>

      <div style="display:flex;justify-content:flex-end;gap:10px">
        <button type="button" class="btn btn-secondary" onclick="closeModal('manualBookModal')">Cancel</button>
        <button type="submit" class="btn btn-primary" style="background:#DC2626;border-color:#DC2626">Block Selected Dates</button>
      </div>
    </form>

    <!-- Tab 2: Reserve Slot for Lead Form -->
    <form id="leadReserveForm" method="POST" action="<?php echo htmlspecialchars($redirectUrl); ?>" style="display:none">
      <input type="hidden" name="action" value="manual_book">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCSRFToken()); ?>">

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:14px">
        <div>
          <label class="form-label">Date (YYYY-MM-DD) *</label>
          <input type="date" id="leadReserveDate" name="block_date" class="form-input" required value="<?php echo htmlspecialchars($defaultModalDate); ?>">
        </div>
        <div>
          <label class="form-label">Slot *</label>
          <select name="block_slot" class="form-input" required>
            <option value="Morning">Morning (08:30 – 12:00)</option>
            <option value="Afternoon">Afternoon (12:00 – 16:30)</option>
          </select>
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1.2fr 1fr;gap:14px;margin-bottom:14px">
        <div>
          <label class="form-label">Customer Name *</label>
          <input type="text" name="block_name" class="form-input" placeholder="e.g. Phone Booking - Mr Harrison" required>
        </div>
        <div>
          <label class="form-label">Site / Platform *</label>
          <select name="block_site_id" class="form-input">
            <?php foreach (getAllSites() as $st): ?>
              <option value="<?php echo $st['id']; ?>" <?php echo (!$isAllSites && $activeSite && $activeSite['id'] == $st['id']) ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($st['name']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:14px">
        <div>
          <label class="form-label">Phone Contact</label>
          <input type="text" name="block_phone" class="form-input" placeholder="07700 900000" value="0800 0862744">
        </div>
        <div>
          <label class="form-label">Postcode / Area</label>
          <input type="text" name="block_postcode" class="form-input" placeholder="e.g. PR1 2AB">
        </div>
      </div>

      <div style="margin-bottom:14px">
        <label class="form-label">Property Type</label>
        <select name="block_property" class="form-input">
          <option value="Semi-detached">Semi-detached</option>
          <option value="Terrace">Terrace</option>
          <option value="Detached">Detached</option>
          <option value="Bungalow">Bungalow</option>
        </select>
      </div>

      <div style="margin-bottom:18px">
        <label class="form-label">Internal Notes</label>
        <textarea name="block_notes" class="form-input" style="height:56px;resize:vertical" placeholder="Notes for surveyor..."></textarea>
      </div>

      <div style="display:flex;justify-content:flex-end;gap:10px">
        <button type="button" class="btn btn-secondary" onclick="closeModal('manualBookModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save &amp; Reserve Slot</button>
      </div>
    </form>
  </div>
</div>

<script>
const SITES_MAP = <?php echo json_encode(array_column(getAllSites(), null, 'id')); ?>;
const CALENDAR_CSRF = <?php echo json_encode(getCSRFToken()); ?>;
const CALENDAR_ACTION_URL = <?php echo json_encode($redirectUrl); ?>;

function escapeHtml(str) {
  return String(str ?? '').replace(/[&<>"']/g, function(m) {
    return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m];
  });
}

function formatDateNice(dateStr) {
  if (!dateStr) return '';
  try {
    const parts = dateStr.split('-');
    if (parts.length === 3) {
      const d = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
      return d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
    }
  } catch(e) {}
  return dateStr;
}

const phoneSvgWhite = `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;vertical-align:-2px"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>`;

function viewBookingDetails(b) {
  const modal = document.getElementById('leadDetailModal');
  const body = document.getElementById('mLeadBody');
  const title = document.getElementById('mLeadTitle');
  const link = document.getElementById('mLeadLink');
  const addBtn = document.getElementById('mDayAddBlockBtn');

  const prettyDate = formatDateNice(b.preferred_date);
  title.textContent = prettyDate ? `Survey Appointment • ${prettyDate}` : 'Survey Appointment';

  const site = SITES_MAP[b.site_id || 1] || { name: 'Another Level', color: '#2D4428', short_name: 'AL' };
  const sourceRaw = b.source_page || b.page_url || '/';
  const cleanSource = sourceRaw.startsWith('/') ? sourceRaw : '/' + sourceRaw;
  const sourceLabel = (cleanSource === '/' || cleanSource === '/index.php') ? 'Home Page (/)' : cleanSource;
  const isLocalHost = window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1';
  let sourceLink = `..${cleanSource}`;
  if (parseInt(b.site_id, 10) === 2) {
    sourceLink = isLocalHost ? `http://${window.location.hostname}:8001${cleanSource}` : `https://loftconversionsnorth.co.uk${cleanSource}`;
  } else if (parseInt(b.site_id, 10) === 3) {
    sourceLink = isLocalHost ? `http://${window.location.hostname}:8002${cleanSource}` : `https://manchesterloftconversionsnw.co.uk${cleanSource}`;
  } else if (isLocalHost) {
    sourceLink = `http://${window.location.hostname}:8000${cleanSource}`;
  }
  const loftHeight = b.loft_height ? b.loft_height : 'Standard / To measure';
  const refId = b.reference_id || ('AL-' + (b.id ? b.id : 'REF'));
  const statusSlug = (b.status || 'new').toLowerCase().replace(/\s+/g, '_');
  const statusLabel = b.status || 'New';

  body.innerHTML = `
    <div style="background:#F8FAFC;padding:12px 14px;border-radius:8px;border:1px solid #E2E8F0;border-left:4px solid ${site.color}">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
        <strong style="font-size:15px;color:#1A202C">${escapeHtml(b.name || 'Anonymous Lead')}</strong>
        <div style="display:flex;align-items:center;gap:6px">
          <span class="mono-badge" style="background:${site.color}15;color:${site.color};border-color:${site.color}40;font-weight:700;font-size:11px">${escapeHtml(site.name)}</span>
          <span class="mono-badge" style="font-size:11px">${escapeHtml(refId)}</span>
        </div>
      </div>
      <div style="font-size:13px;color:#4A5568"><strong>Email:</strong> ${b.email ? `<a href="mailto:${escapeHtml(b.email)}" style="color:#4F6B42">${escapeHtml(b.email)}</a>` : '<span style="color:#A0AEC0">Not provided</span>'}</div>
      <div style="font-size:13px;color:#4A5568;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-top:6px;padding-top:6px;border-top:1px dashed #E2E8F0">
        <div><strong>Phone:</strong> <a href="tel:${escapeHtml(b.phone)}" style="color:#4F6B42;font-weight:700">${escapeHtml(b.phone || 'N/A')}</a></div>
        ${b.phone ? `
          <a href="tel:${escapeHtml(b.phone)}" class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:6px;padding:5px 12px;font-size:12px;text-decoration:none;border-radius:6px;background:#4F6B42;color:#FFFFFF;border:none">
            ${phoneSvgWhite}
            <span style="color:#FFFFFF;font-weight:700">Call Now</span>
          </a>
        ` : ''}
      </div>
    </div>
    
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;font-size:13px">
      <div><span style="color:#718096">Date:</span> <strong>${escapeHtml(prettyDate || b.preferred_date || 'N/A')}</strong></div>
      <div><span style="color:#718096">Slot:</span> <strong>${escapeHtml(b.preferred_slot || 'N/A')}</strong></div>
      <div><span style="color:#718096">Property:</span> <strong>${escapeHtml(b.property_type || 'General')}</strong></div>
      <div><span style="color:#718096">Postcode:</span> <code style="font-weight:700">${escapeHtml(b.postcode || 'N/A')}</code></div>
      <div><span style="color:#718096">Loft Height:</span> <strong style="color:#2D3748;background:#EDF2F7;padding:2px 6px;border-radius:4px">${escapeHtml(loftHeight)}</strong></div>
      <div><span style="color:#718096">Status:</span> <span class="badge badge-${escapeHtml(statusSlug)}">${escapeHtml(statusLabel)}</span></div>
      <div style="grid-column:span 2"><span style="color:#718096">Address:</span> <strong>${escapeHtml(b.address || 'Not specified')}</strong></div>
    </div>

    <div style="background:#FAF5FF;border:1px solid #E9D8FD;padding:10px 12px;border-radius:6px;font-size:12px;display:grid;gap:4px">
      <div><strong style="color:#6B46C1">Platform / Site:</strong> <span style="font-weight:700;color:${site.color}">${escapeHtml(site.name)}</span></div>
      <div><strong style="color:#6B46C1">Source Page:</strong> <a href="${escapeHtml(sourceLink)}" target="_blank" style="color:#6B46C1;font-weight:600;text-decoration:underline">${escapeHtml(sourceLabel)}</a></div>
      <div style="color:#4A5568"><strong>Attribution:</strong> IP: <code>${escapeHtml(b.ip_address || '127.0.0.1')}</code> &bull; Town: <strong>${escapeHtml(b.location_city || 'North West')}</strong> &bull; Device: <strong>${escapeHtml(b.device_type || 'Desktop')}</strong></div>
    </div>

    ${(b.internal_notes || b.notes) ? `<div><strong style="font-size:12px;color:#718096">Surveyor Notes:</strong><p style="margin:4px 0 0;background:#FFFBEB;border:1px solid #FEF3C7;padding:8px 10px;border-radius:6px;color:#92400E;font-size:12.5px">${escapeHtml(b.internal_notes || b.notes)}</p></div>` : ''}
  `;

  addBtn.style.display = 'none';
  link.style.display = 'inline-flex';
  link.href = `bookings.php?lead_id=${b.id}`;
  link.textContent = 'Open in Leads Manager →';
  modal.style.display = 'flex';
}

function handleDayCellClick(dateStr, bookings, blocks) {
  bookings = bookings || [];
  blocks = blocks || [];
  if (bookings.length === 1 && blocks.length === 0) {
    viewBookingDetails(bookings[0]);
    return;
  }
  showDayOverviewModal(dateStr, bookings, blocks);
}

function showDayOverviewModal(dateStr, bookings, blocks) {
  const modal = document.getElementById('leadDetailModal');
  const body = document.getElementById('mLeadBody');
  const title = document.getElementById('mLeadTitle');
  const link = document.getElementById('mLeadLink');
  const addBtn = document.getElementById('mDayAddBlockBtn');

  const prettyDate = formatDateNice(dateStr);
  title.textContent = `${prettyDate} • Schedule & Blocks`;

  if (bookings.length > 0) {
    link.style.display = 'inline-flex';
    link.href = 'bookings.php';
    link.textContent = 'View in Leads Manager →';
  } else {
    link.style.display = 'none';
  }

  addBtn.style.display = 'inline-flex';
  addBtn.onclick = function() {
    closeModal('leadDetailModal');
    openManualBookModal(dateStr, 'holiday');
  };

  let html = `<div style="display:grid;gap:12px">`;

  blocks.forEach(function(blk) {
    const blkSite = (parseInt(blk.site_id, 10) > 0 && SITES_MAP[blk.site_id]) ? SITES_MAP[blk.site_id].name : 'All Websites';
    html += `
      <div style="background:#FEF2F2;padding:12px 14px;border-radius:8px;border:1px solid #FECACA;border-left:4px solid #DC2626">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px">
          <strong style="font-size:15px;color:#991B1B">🚫 ${escapeHtml(blk.reason || 'Holiday / Blocked')}</strong>
          <span class="mono-badge" style="background:#FEE2E2;color:#991B1B;border-color:#FCA5A5;font-weight:700;font-size:11px">${escapeHtml(blk.slot)}</span>
        </div>
        <div style="font-size:12.5px;color:#7F1D1D;margin-bottom:${blk.notes ? '6px' : '10px'}">
          <strong>Applies to:</strong> ${escapeHtml(blkSite)}
        </div>
        ${blk.notes ? `<div style="font-size:12px;color:#991B1B;background:#FFFFFF88;padding:6px 8px;border-radius:4px;margin-bottom:10px">${escapeHtml(blk.notes)}</div>` : ''}
        <form method="POST" action="${escapeHtml(CALENDAR_ACTION_URL)}" style="margin:0">
          <input type="hidden" name="action" value="unblock_date">
          <input type="hidden" name="csrf_token" value="${escapeHtml(CALENDAR_CSRF)}">
          <input type="hidden" name="block_id" value="${parseInt(blk.id, 10)}">
          <button type="submit" class="btn btn-secondary btn-sm" style="width:100%;color:#B91C1C;border-color:#FCA5A5;background:#FFFFFF;font-weight:700">Remove Block / Re-open Slot</button>
        </form>
      </div>
    `;
  });

  bookings.forEach(function(b) {
    const bSite = SITES_MAP[b.site_id || 1] || { name: 'Another Level', color: '#2D4428', short_name: 'AL' };
    const refId = b.reference_id || ('AL-' + (b.id ? b.id : 'REF'));
    const safeData = JSON.stringify(b).replace(/"/g, '&quot;');
    html += `
      <div style="background:#F8FAFC;padding:12px 14px;border-radius:8px;border:1px solid #E2E8F0;border-left:4px solid ${bSite.color}">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
          <strong style="font-size:15px;color:#1A202C">${escapeHtml(b.name || 'Anonymous Lead')}</strong>
          <div style="display:flex;align-items:center;gap:6px">
            <span class="mono-badge" style="background:${bSite.color}15;color:${bSite.color};border-color:${bSite.color}40;font-weight:700;font-size:11px">${escapeHtml(bSite.name)}</span>
            <span class="mono-badge" style="font-size:11px">${escapeHtml(refId)}</span>
          </div>
        </div>
        <div style="font-size:13px;color:#4A5568;margin-bottom:4px">
          <strong>Slot:</strong> <span class="badge badge-survey_booked" style="font-size:11px">${escapeHtml(b.preferred_slot || 'Morning')}</span> &bull; 
          <strong>Postcode:</strong> <code>${escapeHtml(b.postcode || 'N/A')}</code>
        </div>
        <div style="font-size:13px;color:#4A5568;margin-bottom:10px">
          <strong>Phone:</strong> <a href="tel:${escapeHtml(b.phone)}" style="color:#4F6B42;font-weight:700">${escapeHtml(b.phone || 'N/A')}</a>
        </div>
        <div style="display:flex;gap:8px">
          <a href="tel:${escapeHtml(b.phone)}" class="btn btn-primary btn-sm" style="flex:1;display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:8px 12px;font-size:12.5px;text-decoration:none;border-radius:6px;background:#4F6B42;color:#FFFFFF;border:none">
            ${phoneSvgWhite}
            <span style="color:#FFFFFF;font-weight:700">Call Homeowner</span>
          </a>
          <button type="button" class="btn btn-secondary btn-sm" style="padding:8px 12px;font-size:12px;border-radius:6px" onclick="viewBookingDetails(${safeData})">Full Details</button>
        </div>
      </div>
    `;
  });

  html += `</div>`;
  body.innerHTML = html;
  modal.style.display = 'flex';
}

function switchCalendarModalTab(mode) {
  const holidayForm = document.getElementById('holidayBlockForm');
  const leadForm = document.getElementById('leadReserveForm');
  const tabHoliday = document.getElementById('tabBtnHoliday');
  const tabLead = document.getElementById('tabBtnLead');

  if (mode === 'lead') {
    holidayForm.style.display = 'none';
    leadForm.style.display = 'block';
    tabHoliday.classList.remove('active');
    tabLead.classList.add('active');
  } else {
    leadForm.style.display = 'none';
    holidayForm.style.display = 'block';
    tabLead.classList.remove('active');
    tabHoliday.classList.add('active');
  }
}

function setHolidayReason(text) {
  const input = document.getElementById('holidayReasonInput');
  if (input) {
    input.value = text;
    input.focus();
  }
}

function openManualBookModal(prefillDate = null, defaultTab = 'holiday') {
  if (prefillDate) {
    const hs = document.getElementById('holidayStartDate');
    const he = document.getElementById('holidayEndDate');
    const ld = document.getElementById('leadReserveDate');
    if (hs) hs.value = prefillDate;
    if (he) he.value = prefillDate;
    if (ld) ld.value = prefillDate;
  }
  switchCalendarModalTab(defaultTab || 'holiday');
  document.getElementById('manualBookModal').style.display = 'flex';
}

document.addEventListener('DOMContentLoaded', function() {
  const hs = document.getElementById('holidayStartDate');
  const he = document.getElementById('holidayEndDate');
  if (hs && he) {
    hs.addEventListener('change', function() {
      if (!he.value || he.value < hs.value) {
        he.value = hs.value;
      }
    });
  }
});

function closeModal(id) {
  document.getElementById(id).style.display = 'none';
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
