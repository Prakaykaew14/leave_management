<?php
$pageTitle = 'ติดตามสถานะใบลา';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';
requireRole('personnel');

$db     = getDB();
$userId = $_SESSION['user_id'];

// ดึงใบลาที่ยังไม่เสร็จสิ้น (pending / in-progress)
$activeStmt = $db->prepare("
    SELECT lr.*, lt.name AS leave_name
    FROM leave_request lr
    JOIN leave_type lt ON lt.leave_type_id = lr.leave_type_id
    WHERE lr.user_id = ?
      AND lr.status NOT IN ('approved','rejected','cancelled')
    ORDER BY lr.created_at DESC
");
$activeStmt->bind_param('i', $userId);
$activeStmt->execute();
$activeRequests = $activeStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ดึงใบลาที่เสร็จสิ้นแล้ว 10 รายการล่าสุด
$doneStmt = $db->prepare("
    SELECT lr.*, lt.name AS leave_name
    FROM leave_request lr
    JOIN leave_type lt ON lt.leave_type_id = lr.leave_type_id
    WHERE lr.user_id = ?
      AND lr.status IN ('approved','rejected','cancelled')
    ORDER BY lr.updated_at DESC
    LIMIT 10
");
$doneStmt->bind_param('i', $userId);
$doneStmt->execute();
$doneRequests = $doneStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ดึง workflow ทุกใบที่ active
$allIds = array_column($activeRequests, 'leave_request_id');
$workflows = [];
if (!empty($allIds)) {
    $in = implode(',', array_fill(0, count($allIds), '?'));
    $wfStmt = $db->prepare("
        SELECT aw.*, u.first_name, u.last_name, u.position
        FROM approval_workflow aw
        JOIN user u ON u.user_id = aw.approver_user_id
        WHERE aw.leave_request_id IN ($in)
        ORDER BY aw.leave_request_id, aw.step_order
    ");
    $wfStmt->bind_param(str_repeat('i', count($allIds)), ...$allIds);
    $wfStmt->execute();
    foreach ($wfStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $wf) {
        $workflows[$wf['leave_request_id']][] = $wf;
    }
}

$db->close();

$statusConfig = [
    'pending'            => ['label'=>'รอหัวหน้างาน',    'step'=>1, 'color'=>'#b45309', 'bg'=>'#fef6e4'],
    'approved_dept'      => ['label'=>'รอ HR ศูนย์',      'step'=>2, 'color'=>'#0369a1', 'bg'=>'#e0f2fe'],
    'approved_subadmin'  => ['label'=>'รอรองคณบดี',       'step'=>3, 'color'=>'#7c3aed', 'bg'=>'#f3e8ff'],
    'approved_vice_dean' => ['label'=>'รอคณบดี',          'step'=>4, 'color'=>'#0d7a4e', 'bg'=>'#e3f5ec'],
    'approved'           => ['label'=>'อนุมัติแล้ว',       'step'=>5, 'color'=>'#0d7a4e', 'bg'=>'#e3f5ec'],
    'rejected'           => ['label'=>'ไม่อนุมัติ',        'step'=>0, 'color'=>'#c0152b', 'bg'=>'#fde8eb'],
    'cancelled'          => ['label'=>'ยกเลิกแล้ว',        'step'=>0, 'color'=>'#64748b', 'bg'=>'#f1f5f9'],
];

$steps = [
    1 => ['name'=>'หัวหน้างาน/สาขา',   'icon'=>'fa-user-tie'],
    2 => ['name'=>'เจ้าหน้าที่ HR ศูนย์','icon'=>'fa-user-shield'],
    3 => ['name'=>'รองคณบดี',           'icon'=>'fa-user-graduate'],
    4 => ['name'=>'คณบดี',              'icon'=>'fa-crown'],
];
?>

<div class="page-header">
  <div class="page-header-left">
    <div class="breadcrumb">
      <a href="/leave_management/pages/personnel/dashboard.php">หน้าหลัก</a>
      <span class="breadcrumb-sep"><i class="fas fa-chevron-right"></i></span>
      <span>ติดตามสถานะ</span>
    </div>
    <h1>
      <i class="fas fa-map-marker-alt" style="background:var(--gradient-accent);border-radius:10px;width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;color:white;font-size:1rem;"></i>
      ติดตามสถานะใบลา
    </h1>
    <p>ตรวจสอบความคืบหน้าของใบลาแต่ละขั้นตอน</p>
  </div>
  <a href="/leave_management/pages/personnel/leave_request.php" class="btn btn-accent">
    <i class="fas fa-plus"></i> ยื่นใบลาใหม่
  </a>
</div>

<!-- ── ใบลาที่กำลังดำเนินการ ── -->
<?php if (empty($activeRequests)): ?>
<div class="card" style="margin-bottom:1.5rem;">
  <div class="card-body" style="text-align:center; padding:3rem 2rem;">
    <div style="width:72px;height:72px;background:var(--bg);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 1rem;font-size:1.8rem;color:var(--text-light);">
      <i class="fas fa-check-double"></i>
    </div>
    <div style="font-size:1.05rem; font-weight:700; color:var(--primary); margin-bottom:0.3rem;">ไม่มีใบลาที่รอดำเนินการ</div>
    <div style="color:var(--text-muted); font-size:0.9rem;">ใบลาทั้งหมดของคุณได้รับการดำเนินการแล้ว</div>
    <a href="/leave_management/pages/personnel/leave_request.php" class="btn btn-accent" style="margin-top:1rem;">
      <i class="fas fa-plus"></i> ยื่นใบลาใหม่
    </a>
  </div>
</div>
<?php else: ?>

<div class="section-title">
  <i class="fas fa-spinner fa-spin" style="color:var(--warning);"></i>
  กำลังดำเนินการ (<?= count($activeRequests) ?> รายการ)
</div>

<?php foreach ($activeRequests as $req):
  $sc = $statusConfig[$req['status']] ?? $statusConfig['pending'];
  $currentStep = $sc['step'];
  $wfList = $workflows[$req['leave_request_id']] ?? [];
?>
<div class="card" style="margin-bottom:1.25rem; border-left:4px solid <?= $sc['color'] ?>;">
  <div class="card-header" style="background:<?= $sc['bg'] ?>;">
    <div style="display:flex; align-items:center; gap:0.75rem; flex-wrap:wrap;">
      <div style="background:<?= $sc['color'] ?>22; color:<?= $sc['color'] ?>; border:1px solid <?= $sc['color'] ?>44; padding:0.3rem 0.8rem; border-radius:20px; font-size:0.82rem; font-weight:700; display:flex; align-items:center; gap:0.4rem;">
        <i class="fas fa-circle" style="font-size:0.5rem;"></i>
        <?= $sc['label'] ?>
      </div>
      <div>
        <span style="font-weight:700; color:var(--primary); font-size:0.95rem;">
          <?= htmlspecialchars($req['leave_name']) ?>
        </span>
        <span style="color:var(--text-muted); font-size:0.85rem; margin-left:0.5rem;">
          <?= date('d/m/Y', strtotime($req['start_date'])) ?> – <?= date('d/m/Y', strtotime($req['end_date'])) ?>
          (<?= $req['actual_leave_days'] ?> วัน)
        </span>
      </div>
    </div>
    <div style="display:flex; gap:0.5rem;">
      <a href="leave_detail.php?id=<?= $req['leave_request_id'] ?>" class="btn btn-ghost btn-sm">
        <i class="fas fa-eye"></i> รายละเอียด
      </a>
      <button onclick="previewForm(<?= $req['leave_request_id'] ?>)" class="btn btn-ghost btn-sm">
        <i class="fas fa-file-pdf" style="color:#e53e3e;"></i> ดูฟอร์ม
      </button>
    </div>
  </div>

  <div class="card-body">
    <!-- Progress bar -->
    <div style="margin-bottom:1.5rem;">
      <div style="display:flex; justify-content:space-between; margin-bottom:0.4rem; font-size:0.8rem; color:var(--text-muted);">
        <span>ความคืบหน้า</span>
        <span style="color:<?= $sc['color'] ?>; font-weight:700;"><?= $currentStep ?>/4 ขั้นตอน</span>
      </div>
      <div style="background:var(--border); border-radius:20px; height:8px; overflow:hidden;">
        <div style="height:100%; width:<?= ($currentStep/4)*100 ?>%; background:<?= $sc['color'] ?>; border-radius:20px; transition:width 0.5s;"></div>
      </div>
    </div>

    <!-- Steps horizontal -->
    <div class="status-steps">
      <?php foreach ($steps as $stepNum => $stepInfo):
        // หา workflow ของ step นี้
        $wfStep = null;
        foreach ($wfList as $wf) {
            if ($wf['step_order'] == $stepNum) { $wfStep = $wf; break; }
        }
        $isDone    = $wfStep && $wfStep['status'] === 'approved';
        $isRejected= $wfStep && $wfStep['status'] === 'rejected';
        $isCurrent = $currentStep === $stepNum;
        $isPending = $currentStep < $stepNum;
      ?>
      <div class="status-step <?= $isDone ? 'done' : ($isRejected ? 'rejected' : ($isCurrent ? 'current' : 'pending')) ?>">
        <div class="status-step-circle">
          <?php if ($isDone): ?>
            <i class="fas fa-check"></i>
          <?php elseif ($isRejected): ?>
            <i class="fas fa-times"></i>
          <?php elseif ($isCurrent): ?>
            <i class="fas fa-spinner fa-spin"></i>
          <?php else: ?>
            <?= $stepNum ?>
          <?php endif; ?>
        </div>
        <div class="status-step-info">
          <div class="status-step-name"><?= $stepInfo['name'] ?></div>
          <?php if ($wfStep): ?>
          <div class="status-step-person">
            <?= htmlspecialchars($wfStep['first_name'].' '.$wfStep['last_name']) ?>
          </div>
          <?php if ($wfStep['actioned_at']): ?>
          <div class="status-step-date"><?= date('d/m/Y H:i', strtotime($wfStep['actioned_at'])) ?></div>
          <?php endif; ?>
          <?php if ($wfStep['remark']): ?>
          <div class="status-step-remark">
            <i class="fas fa-comment-alt"></i> <?= htmlspecialchars($wfStep['remark']) ?>
          </div>
          <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($stepNum < 4): ?>
      <div class="status-connector <?= $isDone ? 'done' : '' ?>"></div>
      <?php endif; ?>
      <?php endforeach; ?>
    </div>

    <!-- เหตุผล -->
    <div style="margin-top:1rem; padding-top:1rem; border-top:1px solid var(--border-light); font-size:0.85rem; color:var(--text-muted);">
      <i class="fas fa-align-left"></i> เหตุผล: <?= htmlspecialchars($req['reason']) ?>
      &nbsp;·&nbsp;
      <i class="fas fa-calendar-alt"></i> ยื่นเมื่อ: <?= date('d/m/Y', strtotime($req['submitted_date'])) ?>
    </div>
  </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<!-- ── ใบลาที่เสร็จสิ้นแล้ว ── -->
<?php if (!empty($doneRequests)): ?>
<div class="section-title" style="margin-top:0.5rem;">
  <i class="fas fa-history" style="color:var(--text-muted);"></i>
  ประวัติล่าสุด
</div>
<div class="card">
  <div class="card-body" style="padding:0;">
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>ประเภทการลา</th>
            <th>ช่วงวันที่</th>
            <th>จำนวนวัน</th>
            <th>วันที่ยื่น</th>
            <th>สถานะ</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($doneRequests as $req):
            $sc = $statusConfig[$req['status']] ?? $statusConfig['cancelled'];
          ?>
          <tr>
            <td><strong><?= htmlspecialchars($req['leave_name']) ?></strong></td>
            <td style="font-size:0.88rem; color:var(--text-muted);">
              <?= date('d/m/Y', strtotime($req['start_date'])) ?> – <?= date('d/m/Y', strtotime($req['end_date'])) ?>
            </td>
            <td><span style="font-weight:700; color:var(--primary);"><?= $req['actual_leave_days'] ?></span> วัน</td>
            <td style="font-size:0.85rem; color:var(--text-muted);"><?= date('d/m/Y', strtotime($req['submitted_date'])) ?></td>
            <td>
              <span style="background:<?= $sc['bg'] ?>; color:<?= $sc['color'] ?>; border:1px solid <?= $sc['color'] ?>33; padding:0.25rem 0.7rem; border-radius:20px; font-size:0.8rem; font-weight:600; white-space:nowrap;">
                <?= $sc['label'] ?>
              </span>
            </td>
            <td>
              <a href="leave_detail.php?id=<?= $req['leave_request_id'] ?>" class="btn btn-ghost btn-sm">
                <i class="fas fa-eye"></i>
              </a>
              <button onclick="previewForm(<?= $req['leave_request_id'] ?>)" class="btn btn-ghost btn-sm" title="ดูแบบฟอร์ม">
                <i class="fas fa-file-pdf" style="color:#e53e3e;"></i>
              </button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div style="padding:0.75rem 1rem; text-align:right;">
      <a href="leave_history.php" class="btn btn-ghost btn-sm">
        <i class="fas fa-list"></i> ดูประวัติทั้งหมด
      </a>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- CSS เฉพาะหน้านี้ -->
<style>
.status-steps {
  display: flex;
  align-items: flex-start;
  gap: 0;
  overflow-x: auto;
  padding-bottom: 0.5rem;
}
.status-connector {
  flex: 1; height: 3px;
  background: var(--border);
  margin-top: 18px;
  min-width: 20px;
  border-radius: 2px;
  transition: background 0.3s;
}
.status-connector.done { background: var(--success); }

.status-step {
  display: flex; flex-direction: column;
  align-items: center; text-align: center;
  min-width: 90px; max-width: 110px;
  flex-shrink: 0;
}
.status-step-circle {
  width: 38px; height: 38px;
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-size: 0.9rem; font-weight: 700;
  border: 3px solid var(--border);
  background: var(--white);
  color: var(--text-muted);
  margin-bottom: 0.5rem;
  transition: all 0.3s;
  flex-shrink: 0;
}
.status-step.done    .status-step-circle { background: var(--success); border-color: var(--success); color: white; }
.status-step.current .status-step-circle { background: var(--warning-bg); border-color: var(--warning); color: var(--warning); border-width: 3px; }
.status-step.rejected.status-step-circle { background: var(--danger-bg); border-color: var(--danger); color: var(--danger); }
.status-step.rejected .status-step-circle { background: var(--danger-bg); border-color: var(--danger); color: var(--danger); }

.status-step-name {
  font-size: 0.78rem; font-weight: 700;
  color: var(--text); line-height: 1.3;
}
.status-step-person { font-size: 0.72rem; color: var(--text-muted); margin-top: 0.2rem; }
.status-step-date   { font-size: 0.68rem; color: var(--text-light); }
.status-step-remark {
  font-size: 0.7rem; color: var(--danger);
  background: var(--danger-bg);
  padding: 0.2rem 0.4rem;
  border-radius: 4px;
  margin-top: 0.25rem;
  max-width: 100px;
}
.status-step-info { padding: 0 0.25rem; }

@media (max-width: 600px) {
  .status-steps { flex-direction: column; gap: 0; overflow-x: visible; }
  .status-connector {
    width: 3px; height: 24px; min-width: unset;
    margin: 0 0 0 17px; flex: none;
  }
  .status-step { flex-direction: row; text-align: left; max-width: 100%; min-width: unset; width: 100%; gap: 0.75rem; }
  .status-step-circle { margin-bottom: 0; flex-shrink: 0; }
  .status-step-name { font-size: 0.85rem; }
  .status-step-person, .status-step-date { font-size: 0.78rem; }
}
</style>

<!-- PDF Preview Modal -->
<div id="pdfModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.7); z-index:9999; align-items:center; justify-content:center;">
  <div style="background:#fff; border-radius:12px; width:90vw; max-width:900px; height:90vh; display:flex; flex-direction:column; overflow:hidden;">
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