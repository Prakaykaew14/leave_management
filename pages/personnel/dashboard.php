<?php
$pageTitle = 'หน้าหลัก — บุคลากร';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';
requireRole('personnel');

$db = getDB();
$userId = $_SESSION['user_id'];
$fiscalYear = (date('m') >= 10) ? date('Y') + 543 : date('Y') + 542;

$balStmt = $db->prepare("
    SELECT lb.*, lt.name AS leave_name, lt.code
    FROM leave_balance lb
    JOIN leave_type lt ON lt.leave_type_id = lb.leave_type_id
    WHERE lb.user_id = ? AND lb.fiscal_year = ?
    ORDER BY lt.leave_type_id
");
$balStmt->bind_param('ii', $userId, $fiscalYear);
$balStmt->execute();
$balances = $balStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$reqStmt = $db->prepare("
    SELECT lr.*, lt.name AS leave_name
    FROM leave_request lr
    JOIN leave_type lt ON lt.leave_type_id = lr.leave_type_id
    WHERE lr.user_id = ?
    ORDER BY lr.created_at DESC LIMIT 5
");
$reqStmt->bind_param('i', $userId);
$reqStmt->execute();
$recentRequests = $reqStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$db->close();

$statusMap = [
  'pending'            => ['label'=>'รอดำเนินการ',    'class'=>'badge-pending',  'icon'=>'fa-clock'],
  'approved_dept'      => ['label'=>'ผ่านหัวหน้างาน', 'class'=>'badge-info',    'icon'=>'fa-check'],
  'approved_subadmin'  => ['label'=>'ผ่าน HR ศูนย์',  'class'=>'badge-info',    'icon'=>'fa-check'],
  'approved_vice_dean' => ['label'=>'ผ่านรองคณบดี',   'class'=>'badge-info',    'icon'=>'fa-check'],
  'approved'           => ['label'=>'อนุมัติแล้ว',     'class'=>'badge-approved','icon'=>'fa-check-circle'],
  'rejected'           => ['label'=>'ไม่อนุมัติ',      'class'=>'badge-rejected','icon'=>'fa-times-circle'],
  'cancelled'          => ['label'=>'ยกเลิกแล้ว',      'class'=>'badge-cancelled','icon'=>'fa-ban'],
];

$totalUsed = array_sum(array_column($balances, 'used_days'));
$totalRemaining = array_sum(array_column($balances, 'remaining_days'));
$pendingCount = count(array_filter($recentRequests, fn($r) => $r['status'] === 'pending'));
?>

<!-- Welcome Banner -->
<div class="welcome-banner">
  <h2>ยินดีต้อนรับ <?= htmlspecialchars($_SESSION['user']['first_name']) ?> 👋</h2>
  <p><?= htmlspecialchars($_SESSION['user']['position'] ?? '') ?></p>
  <div class="year-badge"><i class="fas fa-calendar-alt"></i> ปีงบประมาณ <?= $fiscalYear ?></div>
</div>

<!-- Summary Stats -->
<div class="stat-grid">
  <div class="stat-card blue">
    <div class="stat-card-inner">
      <div class="stat-icon"><i class="fas fa-umbrella-beach"></i></div>
      <div class="stat-info">
        <div class="label">วันลาคงเหลือรวม</div>
        <div class="value"><?= $totalRemaining ?></div>
        <div class="unit">วันทำการ</div>
      </div>
    </div>
    <i class="fas fa-umbrella-beach stat-card-bg-icon"></i>
  </div>
  <div class="stat-card yellow">
    <div class="stat-card-inner">
      <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
      <div class="stat-info">
        <div class="label">วันลาที่ใช้ไปแล้ว</div>
        <div class="value"><?= $totalUsed ?></div>
        <div class="unit">วันทำการ</div>
      </div>
    </div>
    <i class="fas fa-calendar-check stat-card-bg-icon"></i>
  </div>
  <div class="stat-card <?= $pendingCount > 0 ? 'red' : 'green' ?>">
    <div class="stat-card-inner">
      <div class="stat-icon"><i class="fas fa-hourglass-half"></i></div>
      <div class="stat-info">
        <div class="label">ใบลารออนุมัติ</div>
        <div class="value"><?= $pendingCount ?></div>
        <div class="unit">รายการ</div>
      </div>
    </div>
    <i class="fas fa-file-alt stat-card-bg-icon"></i>
  </div>
</div>

<!-- Leave Balance Detail -->
<div class="card" style="margin-bottom:1.5rem;">
  <div class="card-header">
    <h2>
      <div class="h2-icon"><i class="fas fa-chart-pie"></i></div>
      สิทธิ์วันลาคงเหลือแต่ละประเภท
    </h2>
    <a href="/leave_management/pages/personnel/leave_request.php" class="btn btn-accent btn-sm">
      <i class="fas fa-plus"></i> ยื่นใบลา
    </a>
  </div>
  <div class="card-body">
    <?php if (empty($balances)): ?>
    <div class="alert alert-info">
      <i class="fas fa-info-circle"></i>
      ยังไม่มีข้อมูลสิทธิ์วันลาในปีงบประมาณนี้ กรุณาติดต่อเจ้าหน้าที่ HR
    </div>
    <?php else: ?>
    <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(280px,1fr)); gap:1rem;">
      <?php foreach ($balances as $bal):
        $pct = ($bal['entitled_days'] + $bal['carry_forward_days']) > 0
          ? round($bal['used_days'] / ($bal['entitled_days'] + $bal['carry_forward_days']) * 100)
          : 0;
        $total = $bal['entitled_days'] + $bal['carry_forward_days'];
        $barColor = $bal['remaining_days'] <= 3 ? '#c0152b' : ($bal['remaining_days'] <= 7 ? '#b45309' : '#1a3a6b');
      ?>
      <div style="background:var(--bg); border-radius:var(--radius-lg); padding:1.1rem; border:1px solid var(--border);">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.6rem;">
          <span style="font-weight:700; color:var(--primary); font-size:0.95rem;">
            <?= htmlspecialchars($bal['leave_name']) ?>
          </span>
          <span style="font-size:1.3rem; font-weight:800; color:<?= $barColor ?>;">
            <?= $bal['remaining_days'] ?>
            <span style="font-size:0.75rem; font-weight:500; color:var(--text-muted);">/ <?= $total ?> วัน</span>
          </span>
        </div>
        <div style="background:var(--border); border-radius:20px; height:7px; overflow:hidden;">
          <div style="height:100%; width:<?= $pct ?>%; background:<?= $barColor ?>; border-radius:20px; transition:width 0.5s;"></div>
        </div>
        <div style="display:flex; justify-content:space-between; margin-top:0.4rem; font-size:0.78rem; color:var(--text-muted);">
          <span>ใช้ไป <?= $bal['used_days'] ?> วัน</span>
          <?php if ($bal['carry_forward_days'] > 0): ?>
          <span>สะสม +<?= $bal['carry_forward_days'] ?> วัน</span>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Recent Requests -->
<div class="card">
  <div class="card-header">
    <h2>
      <div class="h2-icon"><i class="fas fa-history"></i></div>
      ใบลาล่าสุด
    </h2>
    <a href="/leave_management/pages/personnel/leave_history.php" class="btn btn-ghost btn-sm">
      <i class="fas fa-list"></i> ดูทั้งหมด
    </a>
  </div>
  <div class="card-body" style="padding:0;">
    <?php if (empty($recentRequests)): ?>
    <div style="padding:3rem; text-align:center; color:var(--text-muted);">
      <div style="width:64px;height:64px;background:var(--bg);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 1rem;font-size:1.5rem;color:var(--text-light);">
        <i class="fas fa-file-alt"></i>
      </div>
      <div style="font-weight:600; margin-bottom:0.25rem;">ยังไม่มีประวัติการลา</div>
      <a href="/leave_management/pages/personnel/leave_request.php" class="btn btn-accent btn-sm" style="margin-top:0.75rem;">
        <i class="fas fa-plus"></i> ยื่นใบลาแรก
      </a>
    </div>
    <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>ประเภทการลา</th>
            <th>วันที่เริ่ม</th>
            <th>วันที่สิ้นสุด</th>
            <th>จำนวนวัน</th>
            <th>สถานะ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentRequests as $req):
            $s = $statusMap[$req['status']] ?? ['label'=>$req['status'],'class'=>'badge-info','icon'=>'fa-info'];
          ?>
          <tr>
            <td><strong><?= htmlspecialchars($req['leave_name']) ?></strong></td>
            <td><?= date('d/m/Y', strtotime($req['start_date'])) ?></td>
            <td><?= date('d/m/Y', strtotime($req['end_date'])) ?></td>
            <td><span style="font-weight:700; color:var(--primary);"><?= $req['actual_leave_days'] ?></span> วัน</td>
            <td><span class="badge <?= $s['class'] ?>"><i class="fas <?= $s['icon'] ?>"></i> <?= $s['label'] ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>