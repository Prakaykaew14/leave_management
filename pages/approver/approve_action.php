<?php
$pageTitle = 'พิจารณาใบลา';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';

if (!in_array($_SESSION['active_role'] ?? '', ['dept_head','vice_dean','dean','sub_admin'])) {
    header('Location: /leave_management/login.php?error=unauthorized'); exit;
}

$db     = getDB();
$userId = $_SESSION['user_id'];
$lrId   = intval($_GET['id'] ?? 0);

if (!$lrId) { header('Location: pending.php'); exit; }

// หา step ของผู้อนุมัติคนนี้ — ใช้ active_role เสมอ (ไม่ใช่ roles array)
$roleStepMap = ['dept_head'=>1,'sub_admin'=>2,'vice_dean'=>3,'dean'=>4];
$activeRole  = $_SESSION['active_role'] ?? '';
$myStep      = $roleStepMap[$activeRole] ?? null;

// ดึง workflow ของตัวเอง (pending หรือ waiting หรือสถานะอื่น)
$wfStmt = $db->prepare("
    SELECT * FROM approval_workflow
    WHERE leave_request_id=? AND approver_user_id=? AND step_order=?
");
$wfStmt->bind_param('iii', $lrId, $userId, $myStep);
$wfStmt->execute();
$myWf = $wfStmt->get_result()->fetch_assoc();

if (!$myWf) { header('Location: pending.php'); exit; }

// ถ้า status เป็น waiting = ยังไม่ถึงคิวของตัวเอง ไม่ควรเข้ามาหน้านี้
if ($myWf['status'] === 'waiting') { header('Location: pending.php'); exit; }

// ดึงใบลา + ผู้ยื่น
$stmt = $db->prepare("
    SELECT lr.*, lt.name AS leave_name,
           u.first_name, u.last_name, u.position, u.phone, u.email, u.signature_image,
           d.name AS dept_name, c.name AS campus_name, pt.name AS ptype_name
    FROM leave_request lr
    JOIN leave_type lt    ON lt.leave_type_id    = lr.leave_type_id
    JOIN user u           ON u.user_id           = lr.user_id
    JOIN department d     ON d.department_id     = u.department_id
    JOIN campus_center c  ON c.campus_center_id  = u.campus_center_id
    JOIN personnel_type pt ON pt.personnel_type_id = u.personnel_type_id
    WHERE lr.leave_request_id = ?
");
$stmt->bind_param('i', $lrId);
$stmt->execute();
$req = $stmt->get_result()->fetch_assoc();

if (!$req) { header('Location: pending.php'); exit; }

// ดึง leave_balance
$balStmt = $db->prepare("
    SELECT lb.*, lt.name AS leave_name
    FROM leave_balance lb
    JOIN leave_type lt ON lt.leave_type_id = lb.leave_type_id
    WHERE lb.user_id = ? AND lb.leave_type_id = ?
    ORDER BY lb.fiscal_year DESC LIMIT 1
");
$balStmt->bind_param('ii', $req['user_id'], $req['leave_type_id']);
$balStmt->execute();
$balance = $balStmt->get_result()->fetch_assoc();

// ดึง workflow ทั้งหมดของใบลานี้
$allWfStmt = $db->prepare("
    SELECT aw.*, u.first_name, u.last_name, u.position
    FROM approval_workflow aw
    JOIN user u ON u.user_id = aw.approver_user_id
    WHERE aw.leave_request_id = ?
    ORDER BY aw.step_order
");
$allWfStmt->bind_param('i', $lrId);
$allWfStmt->execute();
$allWorkflows = $allWfStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ดึงไฟล์แนบ
$attStmt = $db->prepare("SELECT * FROM leave_request_attachment WHERE leave_request_id=?");
$attStmt->bind_param('i', $lrId);
$attStmt->execute();
$attachments = $attStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ดึงลายเซ็นผู้อนุมัติ (ตัวเอง)
$approverStmt = $db->prepare("SELECT signature_image FROM user WHERE user_id=?");
$approverStmt->bind_param('i', $userId);
$approverStmt->execute();
$approverSig = $approverStmt->get_result()->fetch_assoc()['signature_image'] ?? null;

$success = ''; $error = '';

// ── POST: อนุมัติ / ไม่อนุมัติ ─────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $remark = trim($_POST['remark'] ?? '');

    if (!in_array($action, ['approve','reject'])) {
        $error = 'การดำเนินการไม่ถูกต้อง';
    } elseif ($action === 'reject' && !$remark) {
        $error = 'กรุณาระบุหมายเหตุการไม่อนุมัติ';
    } else {
        $db->begin_transaction();
        try {
            $now = date('Y-m-d H:i:s');
            $wfStatus = $action === 'approve' ? 'approved' : 'rejected';

            // อัปเดต approval_workflow
            $updWf = $db->prepare("
                UPDATE approval_workflow
                SET status=?, remark=?, signature_image=?, actioned_at=?
                WHERE workflow_id=?
            ");
            $sigToSave = $action === 'approve' ? ($approverSig ?? null) : null;
            $updWf->bind_param('ssssi', $wfStatus, $remark, $sigToSave, $now, $myWf['workflow_id']);
            $updWf->execute();

            if ($action === 'approve') {
                // หา step ถัดไปที่ยัง 'waiting' (รอคิว)
                $nextWf = null;
                foreach ($allWorkflows as $wf) {
                    if ($wf['step_order'] > $myStep && $wf['status'] === 'waiting') {
                        $nextWf = $wf; break;
                    }
                }

                // สถานะใบลาหลังอนุมัติแต่ละขั้น
                $statusAfterStep = [
                    1 => 'approved_dept',
                    2 => 'approved_subadmin',
                    3 => 'approved_vice_dean',
                    4 => 'approved',
                ];
                $newLrStatus = $statusAfterStep[$myStep] ?? 'approved';

                // ถ้าไม่มี step ถัดไป = อนุมัติสมบูรณ์
                if (!$nextWf) $newLrStatus = 'approved';

                $updLr = $db->prepare("UPDATE leave_request SET status=?, updated_at=? WHERE leave_request_id=?");
                $updLr->bind_param('ssi', $newLrStatus, $now, $lrId);
                $updLr->execute();

                // ปลด step ถัดไป: waiting → pending (เปิดคิวให้อนุมัติได้)
                if ($nextWf) {
                    $unlockStmt = $db->prepare("
                        UPDATE approval_workflow SET status='pending'
                        WHERE workflow_id=?
                    ");
                    $unlockStmt->bind_param('i', $nextWf['workflow_id']);
                    $unlockStmt->execute();
                }

                // ถ้าอนุมัติสมบูรณ์ (step สุดท้าย) → หักวันลา
                if ($newLrStatus === 'approved') {
                    $fiscalYear = (date('m') >= 10) ? date('Y') + 543 : date('Y') + 542;
                    $updBal = $db->prepare("
                        UPDATE leave_balance
                        SET used_days = used_days + ?,
                            remaining_days = remaining_days - ?,
                            updated_at = NOW()
                        WHERE user_id=? AND leave_type_id=? AND fiscal_year=?
                    ");
                    $days = $req['actual_leave_days'];
                    $updBal->bind_param('iiiii', $days, $days,
                        $req['user_id'], $req['leave_type_id'], $fiscalYear);
                    $updBal->execute();
                }

            } else {
                // ไม่อนุมัติ → อัปเดตสถานะใบลาเป็น rejected
                $updLr = $db->prepare("UPDATE leave_request SET status='rejected', updated_at=? WHERE leave_request_id=?");
                $updLr->bind_param('si', $now, $lrId);
                $updLr->execute();
            }

            $db->commit();
            $success = $action === 'approve' ? 'อนุมัติใบลาสำเร็จ' : 'บันทึกการไม่อนุมัติสำเร็จ';
            // Redirect หลัง 2 วิ
            header("refresh:2;url=pending.php");

        } catch (Exception $e) {
            $db->rollback();
            $error = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
    }
}

$db->close();

$wfStatusMap = [
    'waiting'  => ['label'=>'รอคิว',        'class'=>'waiting', 'icon'=>'fa-hourglass-start'],
    'pending'  => ['label'=>'รอดำเนินการ',  'class'=>'pending', 'icon'=>'fa-clock'],
    'approved' => ['label'=>'อนุมัติแล้ว',  'class'=>'approved','icon'=>'fa-check'],
    'rejected' => ['label'=>'ไม่อนุมัติ',   'class'=>'rejected','icon'=>'fa-times'],
];
?>

<div class="page-header">
  <div class="page-header-left">
    <div class="breadcrumb">
      <a href="pending.php">รออนุมัติ</a>
      <span class="breadcrumb-sep"><i class="fas fa-chevron-right"></i></span>
      <span>พิจารณาใบลา</span>
    </div>
    <h1>
      <i class="fas fa-clipboard-check" style="background:var(--gradient-accent);border-radius:10px;width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;color:white;font-size:1rem;"></i>
      พิจารณาใบลา
    </h1>
  </div>
  <a href="pending.php" class="btn btn-ghost">
    <i class="fas fa-arrow-left"></i> กลับ
  </a>
</div>

<?php if ($success): ?>
<div class="alert alert-success">
  <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?> — กำลังกลับหน้ารออนุมัติ...
</div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger">
  <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
</div>
<?php endif; ?>

<?php if ($myWf['status'] !== 'pending'): ?>
<div class="alert alert-info">
  <i class="fas fa-info-circle"></i>
  คุณได้ดำเนินการใบลานี้แล้ว
  (<strong><?= $wfStatusMap[$myWf['status']]['label'] ?></strong>)
  เมื่อ <?= date('d/m/Y H:i', strtotime($myWf['actioned_at'])) ?>
</div>
<?php endif; ?>

<div style="display:grid; grid-template-columns:minmax(0,1fr) 320px; gap:1.5rem; align-items:start;">

  <!-- ข้อมูลใบลา -->
  <div style="display:flex; flex-direction:column; gap:1.25rem;">

    <!-- ผู้ยื่น -->
    <div class="card">
      <div class="card-header">
        <h2><div class="h2-icon"><i class="fas fa-user"></i></div> ผู้ยื่นใบลา</h2>
      </div>
      <div class="card-body">
        <div style="display:flex; gap:1.25rem; flex-wrap:wrap; align-items:center;">
          <div style="width:56px;height:56px;background:var(--gradient-primary);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1.4rem;color:white;font-weight:800;flex-shrink:0;">
            <?= mb_substr($req['first_name'],0,1) ?>
          </div>
          <div style="flex:1;">
            <div style="font-size:1.1rem; font-weight:800; color:var(--primary);">
              <?= htmlspecialchars($req['first_name'].' '.$req['last_name']) ?>
            </div>
            <div style="color:var(--text-muted); font-size:0.88rem;">
              <?= htmlspecialchars($req['position']) ?> · <?= htmlspecialchars($req['ptype_name']) ?>
            </div>
            <div style="color:var(--text-muted); font-size:0.85rem;">
              <?= htmlspecialchars($req['dept_name']) ?> · <?= htmlspecialchars($req['campus_name']) ?>
            </div>
            <?php if ($req['phone'] || $req['email']): ?>
            <div style="margin-top:0.4rem; display:flex; gap:0.75rem; font-size:0.82rem;">
              <?php if ($req['phone']): ?>
              <a href="tel:<?= $req['phone'] ?>" style="color:var(--accent);"><i class="fas fa-phone"></i> <?= $req['phone'] ?></a>
              <?php endif; ?>
              <?php if ($req['email']): ?>
              <a href="mailto:<?= $req['email'] ?>" style="color:var(--accent);"><i class="fas fa-envelope"></i> <?= $req['email'] ?></a>
              <?php endif; ?>
            </div>
            <?php endif; ?>
          </div>
          <?php if ($req['signature_image']): ?>
          <div style="text-align:center;">
            <div style="font-size:0.75rem; color:var(--text-muted); margin-bottom:0.3rem;">ลายเซ็นผู้ยื่น</div>
            <div style="border:1px dashed var(--border); border-radius:var(--radius); padding:0.5rem; background:var(--bg);">
              <img src="/leave_management/<?= htmlspecialchars($req['signature_image']) ?>"
                   style="max-height:50px; max-width:120px;" alt="ลายเซ็น">
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- รายละเอียดการลา -->
    <div class="card">
      <div class="card-header">
        <h2><div class="h2-icon"><i class="fas fa-file-alt"></i></div> รายละเอียดการลา</h2>
        <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
          <span style="background:var(--accent-light); color:var(--primary); padding:0.25rem 0.75rem; border-radius:20px; font-size:0.82rem; font-weight:700;">
            <?= htmlspecialchars($req['leave_name']) ?>
          </span>
          <button type="button" class="btn btn-ghost btn-sm" onclick="previewLeaveForm()" style="font-size:0.82rem;">
            <i class="fas fa-file-pdf" style="color:#e53e3e;"></i> ดูแบบฟอร์มใบลา
          </button>
        </div>
      </div>
      <div class="card-body">
        <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(160px,1fr)); gap:1rem; margin-bottom:1rem;">
          <div style="background:var(--bg); border-radius:var(--radius); padding:0.75rem; text-align:center;">
            <div style="font-size:0.75rem; color:var(--text-muted); margin-bottom:0.2rem;">วันที่เริ่มลา</div>
            <div style="font-weight:700; color:var(--primary);"><?= date('d/m/Y', strtotime($req['start_date'])) ?></div>
          </div>
          <div style="background:var(--bg); border-radius:var(--radius); padding:0.75rem; text-align:center;">
            <div style="font-size:0.75rem; color:var(--text-muted); margin-bottom:0.2rem;">วันที่สิ้นสุด</div>
            <div style="font-weight:700; color:var(--primary);"><?= date('d/m/Y', strtotime($req['end_date'])) ?></div>
          </div>
          <div style="background:var(--gradient-accent); border-radius:var(--radius); padding:0.75rem; text-align:center;">
            <div style="font-size:0.75rem; color:rgba(255,255,255,0.8); margin-bottom:0.2rem;">จำนวนวันลาจริง</div>
            <div style="font-size:1.5rem; font-weight:800; color:white; line-height:1;"><?= $req['actual_leave_days'] ?></div>
            <div style="font-size:0.72rem; color:rgba(255,255,255,0.7);">วัน</div>
          </div>
          <?php if ($balance): ?>
          <div style="background:<?= $balance['remaining_days'] < $req['actual_leave_days'] ? 'var(--danger-bg)' : 'var(--success-bg)' ?>; border-radius:var(--radius); padding:0.75rem; text-align:center; border:1px solid <?= $balance['remaining_days'] < $req['actual_leave_days'] ? 'var(--danger-light)' : 'var(--success-light)' ?>;">
            <div style="font-size:0.75rem; color:var(--text-muted); margin-bottom:0.2rem;">วันลาคงเหลือ</div>
            <div style="font-size:1.3rem; font-weight:800; color:<?= $balance['remaining_days'] < $req['actual_leave_days'] ? 'var(--danger)' : 'var(--success)' ?>;"><?= $balance['remaining_days'] ?></div>
            <div style="font-size:0.72rem; color:var(--text-muted);">วัน</div>
          </div>
          <?php endif; ?>
        </div>

        <div style="background:var(--bg); border-radius:var(--radius); padding:0.85rem 1rem; border-left:3px solid var(--accent);">
          <div style="font-size:0.78rem; color:var(--text-muted); margin-bottom:0.25rem;"><i class="fas fa-align-left"></i> เหตุผลการลา</div>
          <div style="font-size:0.92rem;"><?= nl2br(htmlspecialchars($req['reason'])) ?></div>
        </div>

        <?php if (!empty($attachments)): ?>
        <div style="margin-top:1rem;">
          <div style="font-size:0.78rem; color:var(--text-muted); margin-bottom:0.4rem;"><i class="fas fa-paperclip"></i> ไฟล์แนบ</div>
          <?php foreach ($attachments as $att): ?>
          <a href="/leave_management/<?= htmlspecialchars($att['file_path']) ?>" target="_blank" class="btn btn-ghost btn-sm">
            <i class="fas fa-file"></i> <?= htmlspecialchars($att['file_name']) ?>
          </a>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- ฟอร์มอนุมัติ (ถ้ายังไม่ดำเนินการ) -->
    <?php if ($myWf['status'] === 'pending' && !$success): ?>
    <div class="card" style="border:2px solid var(--primary);">
      <div class="card-header" style="background:linear-gradient(135deg,#e8f1fd,#d4e6f8);">
        <h2><div class="h2-icon"><i class="fas fa-gavel"></i></div> พิจารณาใบลา</h2>
        <?php if ($approverSig): ?>
        <div style="text-align:center;">
          <div style="font-size:0.72rem; color:var(--text-muted);">ลายเซ็นของคุณ</div>
          <img src="/leave_management/<?= htmlspecialchars($approverSig) ?>"
               style="max-height:40px; max-width:100px; border:1px dashed var(--border); padding:2px; border-radius:4px; background:white;">
        </div>
        <?php else: ?>
        <a href="/leave_management/pages/personnel/profile.php" class="btn btn-ghost btn-sm">
          <i class="fas fa-signature"></i> อัปโหลดลายเซ็น
        </a>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <form method="POST" id="approveForm">
          <div class="form-group">
            <label class="form-label">หมายเหตุ <span style="color:var(--text-muted); font-weight:400;">(กรณีไม่อนุมัติต้องระบุ)</span></label>
            <textarea name="remark" class="form-control" rows="3"
                      placeholder="ระบุหมายเหตุ (ถ้ามี)..." id="remarkField"></textarea>
          </div>

          <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(140px,1fr)); gap:0.75rem; margin-top:0.5rem;">
            <button type="button" class="btn btn-danger" onclick="previewBeforeReject()" style="justify-content:center;">
              <i class="fas fa-times-circle"></i> ไม่อนุมัติ
            </button>
            <button type="button" class="btn btn-success" onclick="previewBeforeApprove()" style="justify-content:center;">
              <i class="fas fa-check-circle"></i> อนุมัติ
            </button>
          </div>
          <input type="hidden" name="action" id="actionField" value="">
        </form>
      </div>
    </div>
    <?php endif; ?>

  </div>

  <!-- Timeline ขั้นตอน -->
  <div class="card" style="position:sticky; top:80px;">
    <div class="card-header">
      <h2><div class="h2-icon"><i class="fas fa-stream"></i></div> ขั้นตอน</h2>
    </div>
    <div class="card-body">
      <div class="timeline">
        <?php foreach ($allWorkflows as $wf):
          $ws = $wfStatusMap[$wf['status']] ?? $wfStatusMap['pending'];
          $isMe = $wf['approver_user_id'] == $userId;
        ?>
        <div class="timeline-step">
          <div class="step-icon <?= $ws['class'] ?>" style="<?= $isMe ? 'border-width:3px; box-shadow:0 0 0 3px rgba(41,121,216,0.2);' : '' ?>">
            <i class="fas <?= $ws['icon'] ?>"></i>
          </div>
          <div class="step-body" style="<?= $isMe ? 'border:1.5px solid var(--accent);' : '' ?>">
            <div class="step-title">
              ขั้นที่ <?= $wf['step_order'] ?>: <?= htmlspecialchars($wf['step_name']) ?>
              <?php if ($isMe): ?><span style="font-size:0.72rem; color:var(--accent); font-weight:600;"> (คุณ)</span><?php endif; ?>
            </div>
            <div class="step-meta">
              <?= htmlspecialchars($wf['first_name'].' '.$wf['last_name']) ?>
            </div>
            <?php if ($wf['actioned_at']): ?>
            <div class="step-meta"><?= date('d/m/Y H:i', strtotime($wf['actioned_at'])) ?></div>
            <?php endif; ?>
            <?php if ($wf['remark']): ?>
            <div class="step-remark"><i class="fas fa-comment-alt"></i> <?= htmlspecialchars($wf['remark']) ?></div>
            <?php endif; ?>
            <?php if ($wf['signature_image']): ?>
            <div style="margin-top:0.4rem;">
              <img src="/leave_management/<?= htmlspecialchars($wf['signature_image']) ?>"
                   style="max-height:36px; max-width:90px; border:1px dashed var(--border); padding:2px; border-radius:4px; background:white;">
            </div>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

</div>

<!-- Confirm Modal -->
<div class="modal-overlay" id="confirmModal">
  <div class="modal">
    <div class="modal-header">
      <h3 id="modalTitle"><i class="fas fa-question-circle"></i> ยืนยันการดำเนินการ</h3>
      <button class="modal-close" onclick="closeModal('confirmModal')"><i class="fas fa-times"></i></button>
    </div>
    <div class="modal-body">
      <div id="modalBody" style="font-size:0.95rem; color:var(--text);"></div>
      <?php if (!$approverSig): ?>
      <div class="alert alert-warning" style="margin-top:1rem;">
        <i class="fas fa-exclamation-triangle"></i>
        คุณยังไม่ได้อัปโหลดลายเซ็น ลายเซ็นจะไม่ปรากฏในใบลา
        <a href="/leave_management/pages/personnel/profile.php">อัปโหลดลายเซ็น →</a>
      </div>
      <?php endif; ?>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('confirmModal')">ยกเลิก</button>
      <button class="btn" id="confirmBtn" onclick="submitAction()">ยืนยัน</button>
    </div>
  </div>
</div>

<script>
let pendingAction = '';
function confirmAction(action) {
  pendingAction = action;
  const remark = document.getElementById('remarkField').value.trim();
  if (action === 'reject' && !remark) {
    document.getElementById('remarkField').focus();
    document.getElementById('remarkField').style.borderColor = 'var(--danger)';
    alert('กรุณาระบุหมายเหตุการไม่อนุมัติก่อน');
    return;
  }
  document.getElementById('remarkField').style.borderColor = '';
  const isApprove = action === 'approve';
  document.getElementById('modalTitle').innerHTML =
    `<i class="fas fa-${isApprove?'check-circle':'times-circle'}" style="color:var(--${isApprove?'success':'danger'})"></i> ยืนยัน${isApprove?'การอนุมัติ':'การไม่อนุมัติ'}`;
  document.getElementById('modalBody').innerHTML =
    `<p>คุณต้องการ<strong style="color:var(--${isApprove?'success':'danger'})">${isApprove?'อนุมัติ':'ไม่อนุมัติ'}</strong>ใบลานี้ใช่หรือไม่?</p>
     <div style="background:var(--bg);border-radius:var(--radius);padding:0.75rem 1rem;margin-top:0.75rem;font-size:0.88rem;">
       <strong><?= htmlspecialchars($req['first_name'].' '.$req['last_name']) ?></strong>
       ลา <?= htmlspecialchars($req['leave_name']) ?> <?= $req['actual_leave_days'] ?> วัน
       (<?= date('d/m/Y',strtotime($req['start_date'])) ?> – <?= date('d/m/Y',strtotime($req['end_date'])) ?>)
     </div>`;
  const btn = document.getElementById('confirmBtn');
  btn.className = `btn btn-${isApprove?'success':'danger'}`;
  btn.innerHTML = `<i class="fas fa-${isApprove?'check':'times'}"></i> ${isApprove?'อนุมัติ':'ไม่อนุมัติ'}`;
  openModal('confirmModal');
}
function submitAction() {
  document.getElementById('actionField').value = pendingAction;
  closeModal('confirmModal');
  setLoading(document.getElementById('confirmBtn'), true);
  document.getElementById('approveForm').submit();
}

function loadPdfPreview(url, showFooter, action) {
  const modal = document.getElementById('pdfPreviewModal');
  const img = document.getElementById('pdfPreviewImg');
  const loading = document.getElementById('pdfPreviewLoading');
  const footer = document.getElementById('pdfPreviewFooter');
  const wrap = document.getElementById('pdfImgWrap');

  // อัปเดตปุ่มใน footer ตาม action
  if (showFooter && action) {
    const isApprove = action === 'approve';
    document.getElementById('previewConfirmBtn').className = `btn btn-${isApprove ? 'success' : 'danger'}`;
    document.getElementById('previewConfirmBtn').innerHTML = `<i class="fas fa-${isApprove ? 'check-circle' : 'times-circle'}"></i> ยืนยัน${isApprove ? 'อนุมัติ' : 'ไม่อนุมัติ'}`;
    document.getElementById('previewConfirmBtn').onclick = () => confirmFromPreview(action);
  }

  modal.style.display = 'flex';
  loading.style.display = 'flex';
  wrap.style.display = 'none';
  footer.style.display = 'none';

  img.onload = function() {
    loading.style.display = 'none';
    wrap.style.display = 'block';
    if (showFooter) footer.style.display = 'flex';
  };
  img.onerror = function() {
    loading.innerHTML = '<div style="color:red;padding:1rem;">เกิดข้อผิดพลาดในการโหลดแบบฟอร์ม</div>';
  };
  img.src = url + '&t=' + Date.now();
}

function previewLeaveForm() {
  loadPdfPreview('/leave_management/api/generate_pdf.php?id=<?= $lrId ?>&format=image', false);
}

function previewBeforeReject() {
  const remark = document.getElementById('remarkField').value.trim();
  if (!remark) {
    document.getElementById('remarkField').focus();
    document.getElementById('remarkField').style.borderColor = 'var(--danger)';
    alert('กรุณาระบุหมายเหตุการไม่อนุมัติก่อน');
    return;
  }
  document.getElementById('remarkField').style.borderColor = '';
  <?php if ($approverSig): ?>
  loadPdfPreview('/leave_management/api/generate_pdf.php?id=<?= $lrId ?>&format=image&approver_step=<?= $myStep ?>&approver_sig=<?= urlencode($approverSig ?? '') ?>&action=reject', true, 'reject');
  <?php else: ?>
  loadPdfPreview('/leave_management/api/generate_pdf.php?id=<?= $lrId ?>&format=image&approver_step=<?= $myStep ?>&action=reject', true, 'reject');
  <?php endif; ?>
}

function previewBeforeApprove() {
  <?php if ($approverSig): ?>
  loadPdfPreview('/leave_management/api/generate_pdf.php?id=<?= $lrId ?>&format=image&approver_step=<?= $myStep ?>&approver_sig=<?= urlencode($approverSig ?? '') ?>', true, 'approve');
  <?php else: ?>
  if (confirm('คุณยังไม่มีลายเซ็น ต้องการอัปโหลดลายเซ็นก่อนหรือไม่?')) {
    window.location.href = '/leave_management/pages/approver/profile.php';
  }
  <?php endif; ?>
}

function closePdfPreview() {
  document.getElementById('pdfPreviewModal').style.display = 'none';
  document.getElementById('pdfPreviewImg').src = '';
}

function confirmFromPreview(action) {
  closePdfPreview();
  confirmAction(action || 'approve');
}
</script>

<!-- PDF Preview Modal -->
<div id="pdfPreviewModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.7); z-index:9999; align-items:center; justify-content:center;">
  <div style="background:#fff; border-radius:12px; width:90vw; max-width:900px; height:90vh; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 20px 60px rgba(0,0,0,0.4);">
    <div style="display:flex; align-items:center; justify-content:space-between; padding:1rem 1.25rem; border-bottom:1px solid #e2e8f0; background:#f8fafc;">
      <div style="font-weight:700; color:#1a3a6b; font-size:1rem;">
        <i class="fas fa-file-pdf" style="color:#e53e3e; margin-right:0.5rem;"></i>
        แบบฟอร์มใบลา
      </div>
      <button onclick="closePdfPreview()" style="background:none; border:none; cursor:pointer; font-size:1.25rem; color:#666; padding:0.25rem 0.5rem;">
        <i class="fas fa-times"></i>
      </button>
    </div>
    <div id="pdfPreviewLoading" style="flex:1; display:flex; align-items:center; justify-content:center; flex-direction:column; gap:1rem; background:#f8fafc;">
      <div style="width:48px; height:48px; border:4px solid #e2e8f0; border-top-color:#1a3a6b; border-radius:50%; animation:spin 0.8s linear infinite;"></div>
      <div style="color:#666; font-size:0.9rem;">กำลังโหลดแบบฟอร์ม...</div>
    </div>
    <div id="pdfImgWrap" style="flex:1; overflow-y:auto; background:#525659; padding:1rem; text-align:center; display:none;">
      <img id="pdfPreviewImg" src="" style="width:100%; max-width:860px; box-shadow:0 4px 20px rgba(0,0,0,0.4); background:#fff;" alt="แบบฟอร์มใบลา">
    </div>
    <div id="pdfPreviewFooter" style="display:none; gap:0.75rem; justify-content:flex-end; padding:1rem 1.25rem; border-top:1px solid #e2e8f0; background:#f8fafc;">
      <button onclick="closePdfPreview()" class="btn btn-ghost">
        <i class="fas fa-times"></i> ยกเลิก
      </button>
      <button id="previewConfirmBtn" onclick="confirmFromPreview('approve')" class="btn btn-success">
        <i class="fas fa-check-circle"></i> ยืนยันอนุมัติ
      </button>
    </div>
  </div>
</div>
<style>@keyframes spin{to{transform:rotate(360deg)}}</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>