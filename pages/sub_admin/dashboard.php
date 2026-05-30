<?php
$pageTitle = 'ภาพรวม — เจ้าหน้าที่ HR ศูนย์';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';
requireRole('sub_admin');

$db     = getDB();
$userId = $_SESSION['user_id'];

// ดึงศูนย์พื้นที่ของตัวเอง
$campusStmt = $db->prepare("SELECT campus_center_id FROM user WHERE user_id=?");
$campusStmt->bind_param('i', $userId);
$campusStmt->execute();
$campusId = $campusStmt->get_result()->fetch_assoc()['campus_center_id'];

$fiscalYear = (date('m') >= 10) ? date('Y') + 543 : date('Y') + 542;

// สถิติบุคลากรในศูนย์
$totalPersonnel = $db->query("
    SELECT COUNT(*) FROM user u
    JOIN user_role ur ON ur.user_id = u.user_id
    WHERE u.campus_center_id = $campusId AND ur.role = 'personnel' AND u.is_active = 1
")->fetch_row()[0];

// ใบลารออนุมัติในขั้น sub_admin (step 2)
$pendingCount = $db->query("
    SELECT COUNT(*) FROM approval_workflow aw
    JOIN leave_request lr ON lr.leave_request_id = aw.leave_request_id
    JOIN user u ON u.user_id = lr.user_id
    WHERE aw.approver_user_id = $userId AND aw.step_order = 2
      AND aw.status = 'pending' AND lr.status NOT IN ('rejected','cancelled')
")->fetch_row()[0];

// ใบลาทั้งหมดในศูนย์เดือนนี้
$thisMonth = $db->query("
    SELECT COUNT(*) FROM leave_request lr
    JOIN user u ON u.user_id = lr.user_id
    WHERE u.campus_center_id = $campusId
      AND MONTH(lr.created_at) = MONTH(NOW())
      AND YEAR(lr.created_at) = YEAR(NOW())
")->fetch_row()[0];

// ใบลาอนุมัติแล้วในปีงบประมาณ
$approvedCount = $db->query("
    SELECT COUNT(*) FROM leave_request lr
    JOIN user u ON u.user_id = lr.user_id
    WHERE u.campus_center_id = $campusId
      AND lr.status = 'approved'
      AND YEAR(lr.start_date) = " . (date('m')>=10 ? date('Y') : date('Y')-1) . "
")->fetch_row()[0];

// มาสายเดือนนี้
$lateCount = $db->query("
    SELECT COUNT(*) FROM late_record lr
    JOIN user u ON u.user_id = lr.user_id
    WHERE u.campus_center_id = $campusId
      AND MONTH(lr.record_date) = MONTH(NOW())
      AND YEAR(lr.record_date) = YEAR(NOW())
")->fetch_row()[0];

// ใบลารอดำเนินการล่าสุด
$pendingStmt = $db->prepare("
    SELECT lr.*, lt.name AS leave_name,
           u.first_name, u.last_name, u.position, d.name AS dept_name,
           aw.workflow_id
    FROM approval_workflow aw
    JOIN leave_request lr ON lr.leave_request_id = aw.leave_request_id
    JOIN leave_type lt    ON lt.leave_type_id = lr.leave_type_id
    JOIN user u           ON u.user_id = lr.user_id
    JOIN department d     ON d.department_id = u.department_id
    WHERE aw.approver_user_id = ? AND aw.step_order = 2
      AND aw.status = 'pending' AND lr.status NOT IN ('rejected','cancelled')
    ORDER BY lr.created_at ASC LIMIT 5
");
$pendingStmt->bind_param('i', $userId);
$pendingStmt->execute();
$pendingRequests = $pendingStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// สถิติการลาแต่ละประเภทในปีนี้
$ltStatStmt = $db->query("
    SELECT lt.name, COUNT(lr.leave_request_id) AS cnt,
           SUM(lr.actual_leave_days) AS total_days
    FROM leave_request lr
    JOIN leave_type lt ON lt.leave_type_id = lr.leave_type_id
    JOIN user u ON u.user_id = lr.user_id
    WHERE u.campus_center_id = $campusId
      AND lr.status = 'approved'
      AND YEAR(lr.start_date) = " . (date('m')>=10 ? date('Y') : date('Y')-1) . "
    GROUP BY lt.leave_type_id
    ORDER BY total_days DESC
    LIMIT 6
");
$ltStats = $ltStatStmt->fetch_all(MYSQLI_ASSOC);

// มาสายล่าสุด 5 รายการ
$lateStmt = $db->prepare("
    SELECT lr.*, u.first_name, u.last_name, d.name AS dept_name
    FROM late_record lr
    JOIN user u ON u.user_id = lr.user_id
    JOIN department d ON d.department_id = u.department_id
    WHERE u.campus_center_id = ?
    ORDER BY lr.record_date DESC LIMIT 5
");
$lateStmt->bind_param('i', $campusId);
$lateStmt->execute();
$lateRecords = $lateStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$db->close();

// ดึงชื่อศูนย์
$campusQuery = "SELECT name FROM campus_center WHERE campus_center_id = $campusId";
?>

<div class="welcome-banner">
  <h2>ภาพรวม — เจ้าหน้าที่ HR ศูนย์ 📊</h2>
  <p>ปีงบประมาณ <?= $fiscalYear ?></p>
  <div class="year-badge"><i class="fas fa-map-marker-alt"></i> ศูนย์พื้นที่ ID: <?= $campusId ?></div>
</div>

<!-- สถิติหลัก -->
<div class="stat-grid">
  <div class="stat-card blue">
    <div class="stat-card-inner">
      <div class="stat-icon"><i class="fas fa-users"></i></div>
      <div class="stat-info">
        <div class="label">บุคลากรในศูนย์</div>
        <div class="value"><?= $totalPersonnel ?></div>
        <div class="unit">คน</div>
      </div>
    </div>
    <i class="fas fa-users stat-card-bg-icon"></i>
  </div>
  <div class="stat-card <?= $pendingCount > 0 ? 'yellow' : 'green' ?>">
    <div class="stat-card-inner">
      <div class="stat-icon"><i class="fas fa-clock"></i></div>
      <div class="stat-info">
        <div class="label">รออนุมัติ (ขั้น HR)</div>
        <div class="value"><?= $pendingCount ?></div>
        <div class="unit">รายการ</div>
      </div>
    </div>
    <i class="fas fa-hourglass-half stat-card-bg-icon"></i>
  </div>
  <div class="stat-card green">
    <div class="stat-card-inner">
      <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
      <div class="stat-info">
        <div class="label">อนุมัติแล้วปีนี้</div>
        <div class="value"><?= $approvedCount ?></div>
        <div class="unit">รายการ</div>
      </div>
    </div>
    <i class="fas fa-check-circle stat-card-bg-icon"></i>
  </div>
  <div class="stat-card <?= $lateCount > 0 ? 'red' : 'green' ?>">
    <div class="stat-card-inner">
      <div class="stat-icon"><i class="fas fa-user-clock"></i></div>
      <div class="stat-info">
        <div class="label">มาสายเดือนนี้</div>
        <div class="value"><?= $lateCount ?></div>
        <div class="unit">ครั้ง</div>
      </div>
    </div>
    <i class="fas fa-user-clock stat-card-bg-icon"></i>
  </div>
</div>

<div style="display:grid; grid-template-columns:minmax(0,1fr) 360px; gap:1.5rem; align-items:start;">

  <!-- ซ้าย -->
  <div style="display:flex; flex-direction:column; gap:1.25rem;">

    <!-- ใบลารออนุมัติ -->
    <div class="card">
      <div class="card-header">
        <h2>
          <div class="h2-icon"><i class="fas fa-tasks"></i></div>
          รออนุมัติ (ขั้น HR ศูนย์)
        </h2>
        <?php if ($pendingCount > 0): ?>
        <a href="/leave_management/pages/approver/pending.php" class="btn btn-accent btn-sm">
          ดูทั้งหมด (<?= $pendingCount ?>)
        </a>
        <?php endif; ?>
      </div>
      <div class="card-body" style="padding:0;">
        <?php if (empty($pendingRequests)): ?>
        <div style="padding:2rem; text-align:center; color:var(--text-muted);">
          <i class="fas fa-check-double" style="font-size:1.5rem; color:var(--success); display:block; margin-bottom:0.5rem;"></i>
          ไม่มีรายการรออนุมัติ
        </div>
        <?php else: ?>
        <div class="table-responsive">
          <table>
            <thead>
              <tr>
                <th>ผู้ยื่น</th>
                <th>ประเภทการลา</th>
                <th>ช่วงวันที่</th>
                <th>วัน</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($pendingRequests as $r): ?>
              <tr>
                <td>
                  <div style="font-weight:700; font-size:0.9rem;"><?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?></div>
                  <div style="font-size:0.78rem; color:var(--text-muted);"><?= htmlspecialchars($r['dept_name']) ?></div>
                </td>
                <td><span class="badge badge-info"><?= htmlspecialchars($r['leave_name']) ?></span></td>
                <td style="font-size:0.85rem;">
                  <?= date('d/m/Y',strtotime($r['start_date'])) ?><br>
                  <span style="color:var(--text-muted);">– <?= date('d/m/Y',strtotime($r['end_date'])) ?></span>
                </td>
                <td><strong style="color:var(--primary);"><?= $r['actual_leave_days'] ?></strong></td>
                <td>
                  <a href="/leave_management/pages/approver/approve_action.php?id=<?= $r['leave_request_id'] ?>"
                     class="btn btn-primary btn-sm">
                    <i class="fas fa-gavel"></i> พิจารณา
                  </a>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- สถิติการลาแต่ละประเภท -->
    <?php if (!empty($ltStats)): ?>
    <div class="card">
      <div class="card-header">
        <h2><div class="h2-icon"><i class="fas fa-chart-bar"></i></div> สถิติการลาปีนี้</h2>
      </div>
      <div class="card-body">
        <?php
        $maxDays = max(array_column($ltStats, 'total_days')) ?: 1;
        foreach ($ltStats as $ls):
          $pct = round($ls['total_days'] / $maxDays * 100);
        ?>
        <div style="margin-bottom:1rem;">
          <div style="display:flex; justify-content:space-between; font-size:0.88rem; margin-bottom:0.3rem;">
            <span style="font-weight:600;"><?= htmlspecialchars($ls['name']) ?></span>
            <span style="color:var(--text-muted);">
              <?= $ls['cnt'] ?> ครั้ง · <strong style="color:var(--primary);"><?= $ls['total_days'] ?></strong> วัน
            </span>
          </div>
          <div style="background:var(--border); border-radius:20px; height:7px; overflow:hidden;">
            <div style="height:100%; width:<?= $pct ?>%; background:var(--gradient-accent); border-radius:20px;"></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

  </div>

  <!-- ขวา: มาสายล่าสุด + ลิงก์ด่วน -->
  <div style="display:flex; flex-direction:column; gap:1rem;">

    <!-- Quick Actions -->
    <div class="card">
      <div class="card-header">
        <h2><div class="h2-icon"><i class="fas fa-bolt"></i></div> เมนูด่วน</h2>
      </div>
      <div class="card-body" style="padding:0.75rem;">
        <?php
        $quickLinks = [
          ['href'=>'/leave_management/pages/sub_admin/personnel.php',   'icon'=>'fa-users',      'label'=>'จัดการบุคลากร',    'color'=>'#1a3a6b'],
          ['href'=>'/leave_management/pages/approver/pending.php',      'icon'=>'fa-tasks',      'label'=>'รออนุมัติ',        'color'=>'#b45309'],
          ['href'=>'/leave_management/pages/sub_admin/late_absent.php', 'icon'=>'fa-user-clock', 'label'=>'มาสาย/ขาดงาน',   'color'=>'#c0152b'],
          ['href'=>'/leave_management/pages/approver/history.php',      'icon'=>'fa-history',    'label'=>'ประวัติอนุมัติ',   'color'=>'#0369a1'],
        ];
        foreach ($quickLinks as $ql):
        ?>
        <a href="<?= $ql['href'] ?>" style="display:flex; align-items:center; gap:0.75rem; padding:0.65rem 0.75rem; border-radius:var(--radius); color:var(--text); transition:background 0.15s; margin-bottom:0.25rem; text-decoration:none;">
          <div style="width:34px;height:34px;background:<?= $ql['color'] ?>18;color:<?= $ql['color'] ?>;border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <i class="fas <?= $ql['icon'] ?>" style="font-size:0.88rem;"></i>
          </div>
          <span style="font-weight:600; font-size:0.9rem;"><?= $ql['label'] ?></span>
          <i class="fas fa-chevron-right" style="margin-left:auto; color:var(--text-light); font-size:0.78rem;"></i>
        </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- มาสายล่าสุด -->
    <div class="card">
      <div class="card-header">
        <h2><div class="h2-icon"><i class="fas fa-user-clock"></i></div> มาสายล่าสุด</h2>
        <a href="/leave_management/pages/sub_admin/late_absent.php" class="btn btn-ghost btn-sm">ดูทั้งหมด</a>
      </div>
      <div class="card-body" style="padding:0.75rem;">
        <?php if (empty($lateRecords)): ?>
        <div style="text-align:center; color:var(--text-muted); padding:1rem; font-size:0.88rem;">
          <i class="fas fa-check" style="color:var(--success);"></i> ไม่มีบันทึกมาสายเดือนนี้
        </div>
        <?php else: ?>
        <?php foreach ($lateRecords as $lr): ?>
        <div style="display:flex; justify-content:space-between; align-items:center; padding:0.5rem 0; border-bottom:1px solid var(--border-light);">
          <div>
            <div style="font-size:0.88rem; font-weight:600;"><?= htmlspecialchars($lr['first_name'].' '.$lr['last_name']) ?></div>
            <div style="font-size:0.75rem; color:var(--text-muted);"><?= date('d/m/Y', strtotime($lr['record_date'])) ?></div>
          </div>
          <span style="background:var(--danger-bg); color:var(--danger); padding:0.2rem 0.6rem; border-radius:20px; font-size:0.78rem; font-weight:700; border:1px solid var(--danger-light);">
            +<?= $lr['late_minutes'] ?> นาที
          </span>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
