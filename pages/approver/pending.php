<?php
$pageTitle = 'รายการรออนุมัติ';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';

// ต้องเป็นผู้อนุมัติ
if (!hasRole('dept_head') && !hasRole('vice_dean') && !hasRole('dean') && !hasRole('sub_admin')) {
    header('Location: /leave_management/login.php?error=unauthorized'); exit;
}

$db     = getDB();
$userId = $_SESSION['user_id'];

// หา role ปัจจุบันและ step ที่ดูแล
$roleStepMap = [
    'dept_head'  => ['step'=>1, 'label'=>'หัวหน้างาน/สาขาวิชา'],
    'sub_admin'  => ['step'=>2, 'label'=>'เจ้าหน้าที่ HR ศูนย์'],
    'vice_dean'  => ['step'=>3, 'label'=>'รองคณบดี'],
    'dean'       => ['step'=>4, 'label'=>'คณบดี'],
];
$myRoles = $_SESSION['roles'] ?? [];
$myStep  = null; $myRoleLabel = '';
foreach (['dept_head','sub_admin','vice_dean','dean'] as $r) {
    if (in_array($r, $myRoles)) {
        $myStep = $roleStepMap[$r]['step'];
        $myRoleLabel = $roleStepMap[$r]['label'];
        break;
    }
}

// Filter
$filterType   = intval($_GET['leave_type_id'] ?? 0);
$filterCampus = intval($_GET['campus_center_id'] ?? 0);
$page  = max(1, intval($_GET['page'] ?? 1));
$perPage = 10; $offset = ($page-1)*$perPage;

// ดึง campus ของผู้อนุมัติ
$campusStmt = $db->prepare("SELECT campus_center_id FROM user WHERE user_id=?");
$campusStmt->bind_param('i', $userId);
$campusStmt->execute();
$myCampus = $campusStmt->get_result()->fetch_assoc()['campus_center_id'];

// ดึงใบลาที่รออนุมัติในขั้นของตัวเอง
$where  = "aw.approver_user_id = ? AND aw.step_order = ? AND aw.status = 'pending'
           AND lr.status NOT IN ('rejected','cancelled')";
$params = [$userId, $myStep];
$types  = 'ii';

if ($filterType) { $where .= " AND lr.leave_type_id=?"; $params[]=$filterType; $types.='i'; }

// count
$cntStmt = $db->prepare("
    SELECT COUNT(*) FROM approval_workflow aw
    JOIN leave_request lr ON lr.leave_request_id = aw.leave_request_id
    WHERE $where
");
$cntStmt->bind_param($types, ...$params);
$cntStmt->execute();
$total = $cntStmt->get_result()->fetch_row()[0];
$totalPages = ceil($total / $perPage);

$params[] = $perPage; $params[] = $offset;
$stmt = $db->prepare("
    SELECT lr.*, lt.name AS leave_name,
           u.first_name, u.last_name, u.position,
           d.name AS dept_name, c.name AS campus_name,
           aw.workflow_id
    FROM approval_workflow aw
    JOIN leave_request lr ON lr.leave_request_id = aw.leave_request_id
    JOIN leave_type lt    ON lt.leave_type_id = lr.leave_type_id
    JOIN user u           ON u.user_id = lr.user_id
    JOIN department d     ON d.department_id = u.department_id
    JOIN campus_center c  ON c.campus_center_id = u.campus_center_id
    WHERE $where
    ORDER BY lr.created_at ASC
    LIMIT ? OFFSET ?
");
$stmt->bind_param($types.'ii', ...$params);
$stmt->execute();
$requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$ltAll = $db->query("SELECT leave_type_id, name FROM leave_type ORDER BY leave_type_id")->fetch_all(MYSQLI_ASSOC);
$db->close();
?>

<div class="page-header">
  <div class="page-header-left">
    <div class="breadcrumb">
      <span>ผู้อนุมัติ</span>
      <span class="breadcrumb-sep"><i class="fas fa-chevron-right"></i></span>
      <span>รออนุมัติ</span>
    </div>
    <h1>
      <i class="fas fa-tasks" style="background:var(--gradient-accent);border-radius:10px;width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;color:white;font-size:1rem;"></i>
      รายการรออนุมัติ
    </h1>
    <p>บทบาท: <strong style="color:var(--primary);"><?= $myRoleLabel ?></strong> · ขั้นตอนที่ <?= $myStep ?></p>
  </div>
  <div style="background:var(--warning-bg); border:1px solid var(--warning-light); border-radius:var(--radius); padding:0.6rem 1rem; display:flex; align-items:center; gap:0.5rem; font-size:0.9rem; color:var(--warning); font-weight:700;">
    <i class="fas fa-clock"></i>
    รอดำเนินการ <?= $total ?> รายการ
  </div>
</div>

<!-- Filter -->
<div class="card" style="margin-bottom:1.25rem;">
  <div class="card-body" style="padding:1rem 1.25rem;">
    <form method="GET" style="display:flex; gap:0.75rem; flex-wrap:wrap; align-items:flex-end;">
      <div style="flex:1; min-width:180px;">
        <label class="form-label" style="font-size:0.82rem;">ประเภทการลา</label>
        <select name="leave_type_id" class="form-control">
          <option value="">ทั้งหมด</option>
          <?php foreach ($ltAll as $lt): ?>
          <option value="<?= $lt['leave_type_id'] ?>" <?= $filterType==$lt['leave_type_id']?'selected':'' ?>>
            <?= htmlspecialchars($lt['name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> ค้นหา</button>
      <a href="?" class="btn btn-ghost"><i class="fas fa-undo"></i> รีเซ็ต</a>
    </form>
  </div>
</div>

<!-- รายการ -->
<?php if (empty($requests)): ?>
<div class="card">
  <div class="card-body" style="text-align:center; padding:3rem 2rem;">
    <div style="width:72px;height:72px;background:var(--success-bg);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 1rem;font-size:1.8rem;color:var(--success);">
      <i class="fas fa-check-double"></i>
    </div>
    <div style="font-size:1.05rem; font-weight:700; color:var(--success);">ไม่มีรายการรออนุมัติ</div>
    <div style="color:var(--text-muted); font-size:0.9rem; margin-top:0.25rem;">คุณได้ดำเนินการทุกรายการแล้ว</div>
  </div>
</div>
<?php else: ?>

<div style="display:flex; flex-direction:column; gap:1rem;">
<?php foreach ($requests as $req): ?>
<div class="card" style="border-left:4px solid var(--warning);">
  <div class="card-body">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:1rem;">

      <!-- ข้อมูลใบลา -->
      <div style="flex:1; min-width:250px;">
        <div style="display:flex; align-items:center; gap:0.6rem; margin-bottom:0.6rem; flex-wrap:wrap;">
          <span style="background:var(--accent-light); color:var(--primary); padding:0.2rem 0.65rem; border-radius:20px; font-size:0.8rem; font-weight:700;">
            <?= htmlspecialchars($req['leave_name']) ?>
          </span>
          <span style="background:var(--warning-bg); color:var(--warning); padding:0.2rem 0.65rem; border-radius:20px; font-size:0.78rem; font-weight:600; border:1px solid var(--warning-light);">
            <i class="fas fa-clock"></i> รอการอนุมัติ
          </span>
        </div>

        <div style="font-size:1rem; font-weight:800; color:var(--primary); margin-bottom:0.2rem;">
          <?= htmlspecialchars($req['first_name'].' '.$req['last_name']) ?>
        </div>
        <div style="font-size:0.85rem; color:var(--text-muted); margin-bottom:0.6rem;">
          <?= htmlspecialchars($req['position']) ?> · <?= htmlspecialchars($req['dept_name']) ?> · <?= htmlspecialchars($req['campus_name']) ?>
        </div>

        <div style="display:flex; gap:1.5rem; flex-wrap:wrap; font-size:0.88rem;">
          <div>
            <span style="color:var(--text-muted);">ช่วงวันที่:</span>
            <strong><?= date('d/m/Y', strtotime($req['start_date'])) ?> – <?= date('d/m/Y', strtotime($req['end_date'])) ?></strong>
          </div>
          <div>
            <span style="color:var(--text-muted);">จำนวน:</span>
            <strong style="color:var(--primary); font-size:1rem;"><?= $req['actual_leave_days'] ?> วัน</strong>
          </div>
          <div>
            <span style="color:var(--text-muted);">ยื่นเมื่อ:</span>
            <strong><?= date('d/m/Y', strtotime($req['submitted_date'])) ?></strong>
          </div>
        </div>

        <div style="margin-top:0.6rem; background:var(--bg); padding:0.5rem 0.75rem; border-radius:var(--radius); font-size:0.85rem; border-left:3px solid var(--border);">
          <i class="fas fa-align-left" style="color:var(--text-muted);"></i>
          <?= htmlspecialchars($req['reason']) ?>
        </div>
      </div>

      <!-- ปุ่ม -->
      <div style="display:flex; flex-direction:column; gap:0.6rem; min-width:140px;">
        <a href="approve_action.php?id=<?= $req['leave_request_id'] ?>"
           class="btn btn-primary" style="justify-content:center;">
          <i class="fas fa-check-circle"></i> พิจารณา
        </a>
        <a href="/leave_management/pages/personnel/leave_detail.php?id=<?= $req['leave_request_id'] ?>"
           class="btn btn-ghost btn-sm" style="justify-content:center;">
          <i class="fas fa-eye"></i> รายละเอียด
        </a>
      </div>

    </div>
  </div>
</div>
<?php endforeach; ?>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:1.25rem;">
  <?php if ($page>1): ?><a href="?page=<?=$page-1?>&leave_type_id=<?=$filterType?>"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
  <?php for($p=1;$p<=$totalPages;$p++): ?>
    <?php if($p===$page): ?><span class="active"><span><?=$p?></span></span>
    <?php else: ?><a href="?page=<?=$p?>&leave_type_id=<?=$filterType?>"><?=$p?></a><?php endif; ?>
  <?php endfor; ?>
  <?php if ($page<$totalPages): ?><a href="?page=<?=$page+1?>&leave_type_id=<?=$filterType?>"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
</div>
<?php endif; ?>

<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
