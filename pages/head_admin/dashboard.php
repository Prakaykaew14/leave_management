<?php
$pageTitle = 'ภาพรวมระบบ — Head Admin';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';
requireRole('head_admin');

$db = getDB();

// สถิติรวมทั้งระบบ
$totalUsers    = $db->query("SELECT COUNT(*) FROM user WHERE is_active=1")->fetch_row()[0];
$totalRequests = $db->query("SELECT COUNT(*) FROM leave_request")->fetch_row()[0];
$pendingReqs   = $db->query("SELECT COUNT(*) FROM leave_request WHERE status='pending'")->fetch_row()[0];
$approvedReqs  = $db->query("SELECT COUNT(*) FROM leave_request WHERE status='approved'")->fetch_row()[0];
$totalLate     = $db->query("SELECT COUNT(*) FROM late_record WHERE MONTH(record_date)=MONTH(NOW()) AND YEAR(record_date)=YEAR(NOW())")->fetch_row()[0];
$totalAbsent   = $db->query("SELECT COUNT(*) FROM absent_record WHERE MONTH(record_date)=MONTH(NOW()) AND YEAR(record_date)=YEAR(NOW())")->fetch_row()[0];

// สถิติแต่ละศูนย์
$campusStats = $db->query("
    SELECT c.name, c.campus_center_id,
           COUNT(DISTINCT u.user_id) AS user_count,
           COUNT(DISTINCT lr.leave_request_id) AS leave_count
    FROM campus_center c
    LEFT JOIN user u ON u.campus_center_id=c.campus_center_id AND u.is_active=1
    LEFT JOIN leave_request lr ON lr.user_id=u.user_id
    GROUP BY c.campus_center_id
    ORDER BY c.campus_center_id
")->fetch_all(MYSQLI_ASSOC);

// ใบลาล่าสุด 10 รายการ
$recentLeaves = $db->query("
    SELECT lr.*, lt.name AS leave_name,
           u.first_name, u.last_name, c.name AS campus_name
    FROM leave_request lr
    JOIN leave_type lt ON lt.leave_type_id=lr.leave_type_id
    JOIN user u ON u.user_id=lr.user_id
    JOIN campus_center c ON c.campus_center_id=u.campus_center_id
    ORDER BY lr.created_at DESC LIMIT 10
")->fetch_all(MYSQLI_ASSOC);

// สถิติการลาแต่ละประเภท
$leaveByType = $db->query("
    SELECT lt.name, COUNT(*) AS cnt, SUM(lr.actual_leave_days) AS total_days
    FROM leave_request lr
    JOIN leave_type lt ON lt.leave_type_id=lr.leave_type_id
    WHERE lr.status='approved' AND YEAR(lr.start_date)=YEAR(NOW())
    GROUP BY lt.leave_type_id ORDER BY total_days DESC LIMIT 6
")->fetch_all(MYSQLI_ASSOC);

$db->close();

$statusMap = [
    'pending'            => ['label'=>'รอดำเนินการ',    'class'=>'badge-pending'],
    'approved_dept'      => ['label'=>'ผ่านหัวหน้างาน', 'class'=>'badge-info'],
    'approved_subadmin'  => ['label'=>'ผ่าน HR ศูนย์',  'class'=>'badge-info'],
    'approved_vice_dean' => ['label'=>'ผ่านรองคณบดี',   'class'=>'badge-info'],
    'approved'           => ['label'=>'อนุมัติแล้ว',     'class'=>'badge-approved'],
    'rejected'           => ['label'=>'ไม่อนุมัติ',      'class'=>'badge-rejected'],
    'cancelled'          => ['label'=>'ยกเลิกแล้ว',      'class'=>'badge-cancelled'],
];
?>

<div class="welcome-banner">
  <h2>ภาพรวมระบบ 📊</h2>
  <p>เจ้าหน้าที่ HR หลัก — ดูแลระบบทั้งหมด</p>
  <div class="year-badge"><i class="fas fa-calendar-alt"></i> ปีงบประมาณ <?= (date('m')>=10)?date('Y')+543:date('Y')+542 ?></div>
</div>

<!-- สถิติหลัก -->
<div class="stat-grid">
  <div class="stat-card blue">
    <div class="stat-card-inner">
      <div class="stat-icon"><i class="fas fa-users"></i></div>
      <div class="stat-info">
        <div class="label">บุคลากรทั้งหมด</div>
        <div class="value"><?= $totalUsers ?></div>
        <div class="unit">คน</div>
      </div>
    </div>
    <i class="fas fa-users stat-card-bg-icon"></i>
  </div>
  <div class="stat-card yellow">
    <div class="stat-card-inner">
      <div class="stat-icon"><i class="fas fa-clock"></i></div>
      <div class="stat-info">
        <div class="label">รออนุมัติ</div>
        <div class="value"><?= $pendingReqs ?></div>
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
        <div class="value"><?= $approvedReqs ?></div>
        <div class="unit">รายการ</div>
      </div>
    </div>
    <i class="fas fa-check-circle stat-card-bg-icon"></i>
  </div>
  <div class="stat-card red">
    <div class="stat-card-inner">
      <div class="stat-icon"><i class="fas fa-user-clock"></i></div>
      <div class="stat-info">
        <div class="label">มาสาย/ขาดงานเดือนนี้</div>
        <div class="value"><?= $totalLate + $totalAbsent ?></div>
        <div class="unit">ครั้ง</div>
      </div>
    </div>
    <i class="fas fa-user-clock stat-card-bg-icon"></i>
  </div>
</div>

<div style="display:grid; grid-template-columns:minmax(0,1fr) 320px; gap:1.5rem; align-items:start;">

  <!-- ซ้าย -->
  <div style="display:flex; flex-direction:column; gap:1.25rem;">

    <!-- สถิติแต่ละศูนย์ -->
    <div class="card">
      <div class="card-header">
        <h2><div class="h2-icon"><i class="fas fa-map-marker-alt"></i></div> สถิติแต่ละศูนย์พื้นที่</h2>
      </div>
      <div class="card-body" style="padding:0;">
        <div class="table-responsive">
          <table>
            <thead>
              <tr><th>ศูนย์พื้นที่</th><th>บุคลากร</th><th>ใบลาทั้งหมด</th></tr>
            </thead>
            <tbody>
              <?php foreach ($campusStats as $cs): ?>
              <tr>
                <td><strong><?= htmlspecialchars($cs['name']) ?></strong></td>
                <td><?= $cs['user_count'] ?> คน</td>
                <td><?= $cs['leave_count'] ?> รายการ</td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ใบลาล่าสุด -->
    <div class="card">
      <div class="card-header">
        <h2><div class="h2-icon"><i class="fas fa-history"></i></div> ใบลาล่าสุด</h2>
      </div>
      <div class="card-body" style="padding:0;">
        <div class="table-responsive">
          <table>
            <thead>
              <tr><th>ผู้ยื่น</th><th>ศูนย์</th><th>ประเภท</th><th>วันที่</th><th>สถานะ</th></tr>
            </thead>
            <tbody>
              <?php foreach ($recentLeaves as $r):
                $s = $statusMap[$r['status']] ?? ['label'=>$r['status'],'class'=>'badge-info'];
              ?>
              <tr>
                <td><strong><?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?></strong></td>
                <td style="font-size:0.82rem;"><?= htmlspecialchars($r['campus_name']) ?></td>
                <td><?= htmlspecialchars($r['leave_name']) ?></td>
                <td style="font-size:0.82rem;"><?= date('d/m/Y',strtotime($r['start_date'])) ?></td>
                <td><span class="badge <?= $s['class'] ?>"><?= $s['label'] ?></span></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  </div>

  <!-- ขวา -->
  <div style="display:flex; flex-direction:column; gap:1rem;">

    <!-- สถิติประเภทการลา -->
    <div class="card">
      <div class="card-header">
        <h2><div class="h2-icon"><i class="fas fa-chart-bar"></i></div> การลาปีนี้</h2>
      </div>
      <div class="card-body">
        <?php
        $maxDays = max(array_column($leaveByType,'total_days') ?: [1]);
        foreach ($leaveByType as $lt):
          $pct = round($lt['total_days']/$maxDays*100);
        ?>
        <div style="margin-bottom:0.85rem;">
          <div style="display:flex; justify-content:space-between; font-size:0.85rem; margin-bottom:0.25rem;">
            <span style="font-weight:600;"><?= htmlspecialchars($lt['name']) ?></span>
            <span style="color:var(--text-muted);"><?= $lt['cnt'] ?> ครั้ง · <strong><?= $lt['total_days'] ?></strong> วัน</span>
          </div>
          <div style="background:var(--border);border-radius:20px;height:6px;overflow:hidden;">
            <div style="height:100%;width:<?= $pct ?>%;background:var(--gradient-accent);border-radius:20px;"></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Quick Links -->
    <div class="card">
      <div class="card-header">
        <h2><div class="h2-icon"><i class="fas fa-bolt"></i></div> เมนูด่วน</h2>
      </div>
      <div class="card-body" style="padding:0.75rem;">
        <?php $links = [
          ['href'=>'holidays.php',    'icon'=>'fa-calendar-alt','label'=>'วันหยุดประจำปี',  'color'=>'#1a3a6b'],
          ['href'=>'leave_policy.php','icon'=>'fa-book',        'label'=>'ระเบียบการลา',    'color'=>'#0369a1'],
          ['href'=>'users.php',       'icon'=>'fa-users-cog',   'label'=>'จัดการบุคลากร',   'color'=>'#7c3aed'],
        ];
        foreach ($links as $l): ?>
        <a href="<?= $l['href'] ?>" style="display:flex;align-items:center;gap:0.75rem;padding:0.65rem 0.5rem;border-radius:var(--radius);color:var(--text);transition:background .15s;text-decoration:none;margin-bottom:0.2rem;">
          <div style="width:32px;height:32px;background:<?= $l['color'] ?>18;color:<?= $l['color'] ?>;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <i class="fas <?= $l['icon'] ?>" style="font-size:0.85rem;"></i>
          </div>
          <span style="font-weight:600;font-size:0.9rem;"><?= $l['label'] ?></span>
          <i class="fas fa-chevron-right" style="margin-left:auto;color:var(--text-light);font-size:0.78rem;"></i>
        </a>
        <?php endforeach; ?>
      </div>
    </div>

  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
