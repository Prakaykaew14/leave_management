<?php
$pageTitle = 'ประวัติการลา';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';
requireRole('personnel');

$db = getDB();
$userId = $_SESSION['user_id'];

// Filter
$filterType   = intval($_GET['leave_type_id'] ?? 0);
$filterStatus = $_GET['status'] ?? '';
$filterYear   = intval($_GET['year'] ?? 0);
$page         = max(1, intval($_GET['page'] ?? 1));
$perPage      = 10;
$offset       = ($page - 1) * $perPage;

$where  = "lr.user_id = ?";
$params = [$userId];
$types  = 'i';

if ($filterType) {
    $where .= " AND lr.leave_type_id = ?";
    $params[] = $filterType; $types .= 'i';
}
if ($filterStatus) {
    $where .= " AND lr.status = ?";
    $params[] = $filterStatus; $types .= 's';
}
if ($filterYear) {
    $where .= " AND YEAR(lr.start_date) = ?";
    $params[] = $filterYear; $types .= 'i';
}

// Count
$countStmt = $db->prepare("SELECT COUNT(*) FROM leave_request lr WHERE $where");
$countStmt->bind_param($types, ...$params);
$countStmt->execute();
$total = $countStmt->get_result()->fetch_row()[0];
$totalPages = ceil($total / $perPage);

// Fetch
$params[] = $perPage; $params[] = $offset;
$stmt = $db->prepare("
    SELECT lr.*, lt.name AS leave_name
    FROM leave_request lr
    JOIN leave_type lt ON lt.leave_type_id = lr.leave_type_id
    WHERE $where
    ORDER BY lr.created_at DESC
    LIMIT ? OFFSET ?
");
$stmt->bind_param($types . 'ii', ...$params);
$stmt->execute();
$requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Leave types for filter
$ltAll = $db->query("SELECT leave_type_id, name FROM leave_type ORDER BY leave_type_id")->fetch_all(MYSQLI_ASSOC);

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
?>

<div class="page-header">
  <div class="page-header-left">
    <div class="breadcrumb">
      <a href="/leave_management/pages/personnel/dashboard.php">หน้าหลัก</a>
      <span class="breadcrumb-sep"><i class="fas fa-chevron-right"></i></span>
      <span>ประวัติการลา</span>
    </div>
    <h1>
      <i class="fas fa-history" style="background:var(--gradient-accent);border-radius:10px;width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;color:white;font-size:1rem;"></i>
      ประวัติการลา
    </h1>
  </div>
  <a href="/leave_management/pages/personnel/leave_request.php" class="btn btn-accent">
    <i class="fas fa-plus"></i> ยื่นใบลาใหม่
  </a>
</div>

<!-- Filter -->
<div class="card" style="margin-bottom:1.25rem;">
  <div class="card-body" style="padding:1rem 1.25rem;">
    <form method="GET">
      <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(140px,1fr)); gap:0.75rem; align-items:flex-end;">
        <div>
          <label class="form-label" style="font-size:0.82rem;">ประเภทการลา</label>
          <select name="leave_type_id" class="form-control">
            <option value="">ทั้งหมด</option>
            <?php foreach ($ltAll as $lt): ?>
            <option value="<?= $lt['leave_type_id'] ?>" <?= $filterType == $lt['leave_type_id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($lt['name']) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="form-label" style="font-size:0.82rem;">สถานะ</label>
          <select name="status" class="form-control">
            <option value="">ทั้งหมด</option>
            <?php foreach ($statusMap as $k => $v): ?>
            <option value="<?= $k ?>" <?= $filterStatus === $k ? 'selected' : '' ?>><?= $v['label'] ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="form-label" style="font-size:0.82rem;">ปี (พ.ศ.)</label>
          <input type="number" name="year" class="form-control" placeholder="เช่น 2568"
                 value="<?= $filterYear ?: '' ?>">
        </div>
        <div style="display:flex; gap:0.5rem; align-items:flex-end;">
          <button type="submit" class="btn btn-primary" style="flex:1; justify-content:center;">
            <i class="fas fa-search"></i> ค้นหา
          </button>
          <a href="?" class="btn btn-ghost" style="flex:1; justify-content:center;">
            <i class="fas fa-undo"></i>
          </a>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Table -->
<div class="card">
  <div class="card-header">
    <h2>
      <div class="h2-icon"><i class="fas fa-list"></i></div>
      รายการใบลาทั้งหมด
    </h2>
    <span style="font-size:0.85rem; color:var(--text-muted);">ทั้งหมด <?= $total ?> รายการ</span>
  </div>
  <div class="card-body" style="padding:0;">
    <?php if (empty($requests)): ?>
    <div style="padding:3rem; text-align:center; color:var(--text-muted);">
      <i class="fas fa-search" style="font-size:2rem; display:block; margin-bottom:0.75rem; color:var(--text-light);"></i>
      ไม่พบรายการใบลา
    </div>
    <?php else: ?>

    <!-- Desktop table -->
    <div class="table-responsive hide-mobile">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>ประเภทการลา</th>
            <th>วันที่เริ่ม</th>
            <th>วันที่สิ้นสุด</th>
            <th>จำนวนวัน</th>
            <th>วันที่ยื่น</th>
            <th>สถานะ</th>
            <th>จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($requests as $i => $req):
            $s = $statusMap[$req['status']] ?? ['label'=>$req['status'],'class'=>'badge-info','icon'=>'fa-info'];
          ?>
          <tr>
            <td style="color:var(--text-muted);"><?= $offset + $i + 1 ?></td>
            <td><strong><?= htmlspecialchars($req['leave_name']) ?></strong></td>
            <td><?= date('d/m/Y', strtotime($req['start_date'])) ?></td>
            <td><?= date('d/m/Y', strtotime($req['end_date'])) ?></td>
            <td><span style="font-weight:700; color:var(--primary);"><?= $req['actual_leave_days'] ?></span> วัน</td>
            <td style="color:var(--text-muted); font-size:0.88rem;"><?= date('d/m/Y', strtotime($req['submitted_date'])) ?></td>
            <td><span class="badge <?= $s['class'] ?>"><i class="fas <?= $s['icon'] ?>"></i> <?= $s['label'] ?></span></td>
            <td>
              <a href="leave_detail.php?id=<?= $req['leave_request_id'] ?>" class="btn btn-ghost btn-sm">
                <i class="fas fa-eye"></i> ดูรายละเอียด
              </a>
              <?php if ($req['status'] === 'approved'): ?>
              <a href="/leave_management/api/generate_pdf.php?id=<?= $req['leave_request_id'] ?>" class="btn btn-primary btn-sm" title="ดาวน์โหลด">
                <i class="fas fa-download"></i> ดาวน์โหลด
              </a>
              <?php endif; ?>
              <?php if ($req['status'] === 'pending'): ?>
              <a href="cancel_request.php?id=<?= $req['leave_request_id'] ?>" class="btn btn-danger btn-sm"
                 onclick="return confirm('ยืนยันการยกเลิกใบลานี้?')">
                <i class="fas fa-times"></i>
              </a>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Mobile cards -->
    <div class="show-mobile" style="padding:0.75rem; flex-direction:column; gap:0.75rem;">
      <?php foreach ($requests as $i => $req):
        $s = $statusMap[$req['status']] ?? ['label'=>$req['status'],'class'=>'badge-info','icon'=>'fa-info'];
      ?>
      <div style="background:var(--bg); border-radius:var(--radius); padding:1rem; border:1px solid var(--border);">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.75rem;">
          <strong style="color:var(--primary);"><?= htmlspecialchars($req['leave_name']) ?></strong>
          <span class="badge <?= $s['class'] ?>"><i class="fas <?= $s['icon'] ?>"></i> <?= $s['label'] ?></span>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.5rem; font-size:0.85rem; margin-bottom:0.75rem;">
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem;">วันที่เริ่ม</div>
            <div style="font-weight:600;"><?= date('d/m/Y', strtotime($req['start_date'])) ?></div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem;">วันที่สิ้นสุด</div>
            <div style="font-weight:600;"><?= date('d/m/Y', strtotime($req['end_date'])) ?></div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem;">จำนวนวัน</div>
            <div style="font-weight:700; color:var(--primary);"><?= $req['actual_leave_days'] ?> วัน</div>
          </div>
          <div>
            <div style="color:var(--text-muted); font-size:0.75rem;">วันที่ยื่น</div>
            <div style="color:var(--text-muted);"><?= date('d/m/Y', strtotime($req['submitted_date'])) ?></div>
          </div>
        </div>
        <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
          <a href="leave_detail.php?id=<?= $req['leave_request_id'] ?>" class="btn btn-ghost btn-sm">
            <i class="fas fa-eye"></i> ดูรายละเอียด
          </a>
          <?php if ($req['status'] === 'approved'): ?>
          <a href="/leave_management/api/generate_pdf.php?id=<?= $req['leave_request_id'] ?>" class="btn btn-primary btn-sm">
            <i class="fas fa-download"></i> ดาวน์โหลด
          </a>
          <?php endif; ?>
          <?php if ($req['status'] === 'pending'): ?>
          <a href="cancel_request.php?id=<?= $req['leave_request_id'] ?>" class="btn btn-danger btn-sm"
             onclick="return confirm('ยืนยันการยกเลิก?')">
            <i class="fas fa-times"></i> ยกเลิก
          </a>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <style>
    .show-mobile { display:none; }
    @media(max-width:640px){
      .hide-mobile { display:none !important; }
      .show-mobile { display:flex !important; }
    }
    </style>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div style="padding:1rem 1.25rem;">
      <nav class="pagination">
        <?php if ($page > 1): ?>
        <a href="?page=<?= $page-1 ?>&leave_type_id=<?= $filterType ?>&status=<?= $filterStatus ?>&year=<?= $filterYear ?>">
          <i class="fas fa-chevron-left"></i>
        </a>
        <?php endif; ?>
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
        <?php if ($p === $page): ?>
        <span class="active"><span><?= $p ?></span></span>
        <?php else: ?>
        <a href="?page=<?= $p ?>&leave_type_id=<?= $filterType ?>&status=<?= $filterStatus ?>&year=<?= $filterYear ?>"><?= $p ?></a>
        <?php endif; ?>
        <?php endfor; ?>
        <?php if ($page < $totalPages): ?>
        <a href="?page=<?= $page+1 ?>&leave_type_id=<?= $filterType ?>&status=<?= $filterStatus ?>&year=<?= $filterYear ?>">
          <i class="fas fa-chevron-right"></i>
        </a>
        <?php endif; ?>
      </nav>
    </div>
    <?php endif; ?>

    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>