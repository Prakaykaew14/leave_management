<?php
$pageTitle = 'ประวัติการอนุมัติ';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';

if (!hasRole('dept_head') && !hasRole('vice_dean') && !hasRole('dean') && !hasRole('sub_admin')) {
    header('Location: /leave_management/login.php?error=unauthorized'); exit;
}

$db     = getDB();
$userId = $_SESSION['user_id'];

$filterStatus = $_GET['status'] ?? '';
$filterType   = intval($_GET['leave_type_id'] ?? 0);
$page   = max(1, intval($_GET['page'] ?? 1));
$perPage = 15; $offset = ($page-1)*$perPage;

$where  = "aw.approver_user_id = ? AND aw.status IN ('approved','rejected')";
$params = [$userId]; $types = 'i';
if ($filterStatus) { $where .= " AND aw.status=?"; $params[]=$filterStatus; $types.='s'; }
if ($filterType)   { $where .= " AND lr.leave_type_id=?"; $params[]=$filterType; $types.='i'; }

$cntStmt = $db->prepare("
    SELECT COUNT(*) FROM approval_workflow aw
    JOIN leave_request lr ON lr.leave_request_id = aw.leave_request_id
    WHERE $where
");
$cntStmt->bind_param($types, ...$params);
$cntStmt->execute();
$total = $cntStmt->get_result()->fetch_row()[0];
$totalPages = ceil($total/$perPage);

$params[] = $perPage; $params[] = $offset;
$stmt = $db->prepare("
    SELECT aw.*, lr.start_date, lr.end_date, lr.actual_leave_days,
           lr.leave_request_id, lt.name AS leave_name,
           u.first_name, u.last_name, u.position, d.name AS dept_name
    FROM approval_workflow aw
    JOIN leave_request lr ON lr.leave_request_id = aw.leave_request_id
    JOIN leave_type lt    ON lt.leave_type_id = lr.leave_type_id
    JOIN user u           ON u.user_id = lr.user_id
    JOIN department d     ON d.department_id = u.department_id
    WHERE $where
    ORDER BY aw.actioned_at DESC
    LIMIT ? OFFSET ?
");
$stmt->bind_param($types.'ii', ...$params);
$stmt->execute();
$records = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$ltAll = $db->query("SELECT leave_type_id, name FROM leave_type")->fetch_all(MYSQLI_ASSOC);

// สถิติ
$statStmt = $db->prepare("
    SELECT status, COUNT(*) AS cnt FROM approval_workflow
    WHERE approver_user_id=? AND status IN ('approved','rejected')
    GROUP BY status
");
$statStmt->bind_param('i', $userId);
$statStmt->execute();
$stats = [];
foreach ($statStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $s) {
    $stats[$s['status']] = $s['cnt'];
}
$db->close();
?>

<div class="page-header">
  <div class="page-header-left">
    <div class="breadcrumb">
      <span>ผู้อนุมัติ</span>
      <span class="breadcrumb-sep"><i class="fas fa-chevron-right"></i></span>
      <span>ประวัติการอนุมัติ</span>
    </div>
    <h1>
      <i class="fas fa-history" style="background:var(--gradient-accent);border-radius:10px;width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;color:white;font-size:1rem;"></i>
      ประวัติการอนุมัติ
    </h1>
  </div>
  <a href="pending.php" class="btn btn-accent">
    <i class="fas fa-tasks"></i> รออนุมัติ
  </a>
</div>

<!-- สถิติ -->
<div class="stat-grid" style="margin-bottom:1.5rem;">
  <div class="stat-card blue">
    <div class="stat-card-inner">
      <div class="stat-icon"><i class="fas fa-clipboard-list"></i></div>
      <div class="stat-info">
        <div class="label">ดำเนินการทั้งหมด</div>
        <div class="value"><?= $total ?></div>
        <div class="unit">รายการ</div>
      </div>
    </div>
    <i class="fas fa-clipboard-list stat-card-bg-icon"></i>
  </div>
  <div class="stat-card green">
    <div class="stat-card-inner">
      <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
      <div class="stat-info">
        <div class="label">อนุมัติแล้ว</div>
        <div class="value"><?= $stats['approved'] ?? 0 ?></div>
        <div class="unit">รายการ</div>
      </div>
    </div>
    <i class="fas fa-check-circle stat-card-bg-icon"></i>
  </div>
  <div class="stat-card red">
    <div class="stat-card-inner">
      <div class="stat-icon"><i class="fas fa-times-circle"></i></div>
      <div class="stat-info">
        <div class="label">ไม่อนุมัติ</div>
        <div class="value"><?= $stats['rejected'] ?? 0 ?></div>
        <div class="unit">รายการ</div>
      </div>
    </div>
    <i class="fas fa-times-circle stat-card-bg-icon"></i>
  </div>
</div>

<!-- Filter -->
<div class="card" style="margin-bottom:1.25rem;">
  <div class="card-body" style="padding:1rem 1.25rem;">
    <form method="GET" style="display:flex; gap:0.75rem; flex-wrap:wrap; align-items:flex-end;">
      <div style="flex:1; min-width:160px;">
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
      <div style="flex:1; min-width:140px;">
        <label class="form-label" style="font-size:0.82rem;">สถานะ</label>
        <select name="status" class="form-control">
          <option value="">ทั้งหมด</option>
          <option value="approved" <?= $filterStatus==='approved'?'selected':'' ?>>อนุมัติแล้ว</option>
          <option value="rejected" <?= $filterStatus==='rejected'?'selected':'' ?>>ไม่อนุมัติ</option>
        </select>
      </div>
      <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> ค้นหา</button>
      <a href="?" class="btn btn-ghost"><i class="fas fa-undo"></i> รีเซ็ต</a>
    </form>
  </div>
</div>

<!-- ตาราง -->
<div class="card">
  <div class="card-header">
    <h2><div class="h2-icon"><i class="fas fa-list"></i></div> รายการทั้งหมด</h2>
    <span style="font-size:0.85rem; color:var(--text-muted);">ทั้งหมด <?= $total ?> รายการ</span>
  </div>
  <div class="card-body" style="padding:0;">
    <?php if (empty($records)): ?>
    <div style="padding:2.5rem; text-align:center; color:var(--text-muted);">
      ไม่พบรายการ
    </div>
    <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>ผู้ยื่นลา</th>
            <th>ประเภทการลา</th>
            <th>ช่วงวันที่</th>
            <th>จำนวนวัน</th>
            <th>วันที่ดำเนินการ</th>
            <th>สถานะ</th>
            <th>หมายเหตุ</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($records as $r): ?>
          <tr>
            <td>
              <div style="font-weight:700;"><?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?></div>
              <div style="font-size:0.8rem; color:var(--text-muted);"><?= htmlspecialchars($r['dept_name']) ?></div>
            </td>
            <td><?= htmlspecialchars($r['leave_name']) ?></td>
            <td style="font-size:0.85rem; white-space:nowrap;">
              <?= date('d/m/Y',strtotime($r['start_date'])) ?><br>
              <span style="color:var(--text-muted);">– <?= date('d/m/Y',strtotime($r['end_date'])) ?></span>
            </td>
            <td><span style="font-weight:700; color:var(--primary);"><?= $r['actual_leave_days'] ?></span> วัน</td>
            <td style="font-size:0.85rem; color:var(--text-muted); white-space:nowrap;">
              <?= $r['actioned_at'] ? date('d/m/Y H:i',strtotime($r['actioned_at'])) : '-' ?>
            </td>
            <td>
              <?php if ($r['status']==='approved'): ?>
              <span class="badge badge-approved"><i class="fas fa-check-circle"></i> อนุมัติแล้ว</span>
              <?php else: ?>
              <span class="badge badge-rejected"><i class="fas fa-times-circle"></i> ไม่อนุมัติ</span>
              <?php endif; ?>
            </td>
            <td style="font-size:0.82rem; color:var(--text-muted); max-width:150px;">
              <?= $r['remark'] ? htmlspecialchars(mb_substr($r['remark'],0,50)).(mb_strlen($r['remark'])>50?'...':'') : '-' ?>
            </td>
            <td style="white-space:nowrap;">
              <a href="approve_action.php?id=<?= $r['leave_request_id'] ?>" class="btn btn-ghost btn-sm">
                <i class="fas fa-eye"></i>
              </a>
              <button onclick="previewForm(<?= $r['leave_request_id'] ?>)" class="btn btn-ghost btn-sm" title="ดูแบบฟอร์ม">
                <i class="fas fa-file-pdf" style="color:#e53e3e;"></i>
              </button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div style="padding:1rem 1.25rem;">
      <nav class="pagination">
        <?php if ($page>1): ?><a href="?page=<?=$page-1?>&status=<?=$filterStatus?>&leave_type_id=<?=$filterType?>"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
        <?php for($p=1;$p<=$totalPages;$p++): ?>
          <?php if($p===$page): ?><span class="active"><span><?=$p?></span></span>
          <?php else: ?><a href="?page=<?=$p?>&status=<?=$filterStatus?>&leave_type_id=<?=$filterType?>"><?=$p?></a><?php endif; ?>
        <?php endfor; ?>
        <?php if($page<$totalPages): ?><a href="?page=<?=$page+1?>&status=<?=$filterStatus?>&leave_type_id=<?=$filterType?>"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
      </nav>
    </div>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<!-- PDF Preview Modal -->
<div id="pdfModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.7); z-index:9999; align-items:center; justify-content:center;">
  <div style="background:#fff; border-radius:12px; width:90vw; max-width:900px; height:90vh; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 20px 60px rgba(0,0,0,0.4);">
    <div style="display:flex; align-items:center; justify-content:space-between; padding:1rem 1.25rem; border-bottom:1px solid #e2e8f0; background:#f8fafc;">
      <div style="font-weight:700; color:#1a3a6b;"><i class="fas fa-file-pdf" style="color:#e53e3e; margin-right:0.5rem;"></i> แบบฟอร์มใบลา</div>
      <button onclick="document.getElementById('pdfModal').style.display='none'; document.getElementById('pdfImg').src='';" style="background:none; border:none; cursor:pointer; font-size:1.25rem; color:#666;"><i class="fas fa-times"></i></button>
    </div>
    <div id="pdfLoading" style="flex:1; display:flex; align-items:center; justify-content:center; flex-direction:column; gap:1rem; background:#f8fafc;">
      <div style="width:48px;height:48px;border:4px solid #e2e8f0;border-top-color:#1a3a6b;border-radius:50%;animation:spin 0.8s linear infinite;"></div>
      <div style="color:#666; font-size:0.9rem;">กำลังโหลดแบบฟอร์ม...</div>
    </div>
    <div style="flex:1; overflow-y:auto; background:#525659; padding:1rem; text-align:center; display:none;" id="pdfImgWrap">
      <img id="pdfImg" src="" style="width:100%; max-width:860px; box-shadow:0 4px 20px rgba(0,0,0,0.4); background:#fff;">
    </div>
  </div>
</div>
<style>@keyframes spin{to{transform:rotate(360deg)}}</style>
<script>
function previewForm(id) {
  document.getElementById('pdfModal').style.display = 'flex';
  document.getElementById('pdfLoading').style.display = 'flex';
  document.getElementById('pdfImgWrap').style.display = 'none';
  const img = document.getElementById('pdfImg');
  img.onload = function() {
    document.getElementById('pdfLoading').style.display = 'none';
    document.getElementById('pdfImgWrap').style.display = 'block';
  };
  img.src = '/leave_management/api/generate_pdf.php?id=' + id + '&format=image&t=' + Date.now();
}
function closeModal() {
  document.getElementById('pdfModal').style.display = 'none';
  document.getElementById('pdfImg').src = '';
}
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>