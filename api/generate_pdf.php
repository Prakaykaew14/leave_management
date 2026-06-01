<?php
/**
 * Generate PDF ใบลา
 * URL: /leave_management/api/generate_pdf.php?id=LEAVE_REQUEST_ID&type=sick|vacation|study|ordination
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
requireLogin();

// ── Preview Mode (ยังไม่บันทึก DB) ──────────────────────────
$isPreview = isset($_GET['preview']) && $_GET['preview'] == 1;

if ($isPreview) {
    $leaveTypeId  = intval($_GET['leave_type_id'] ?? 1);
    $startDate    = $_GET['start_date'] ?? date('Y-m-d');
    $endDate      = $_GET['end_date']   ?? date('Y-m-d');
    $reason       = $_GET['reason']     ?? '';
    $actualDays   = intval($_GET['actual_leave_days'] ?? 0);
    $db = getDB();
    $userId = $_SESSION['user_id'];
    date_default_timezone_set('Asia/Bangkok');

    // ดึงข้อมูลผู้ใช้
    $uStmt = $db->prepare("
        SELECT u.*, d.name AS dept_name, c.name AS campus_name, lt.name AS leave_name
        FROM user u
        JOIN department d ON d.department_id = u.department_id
        JOIN campus_center c ON c.campus_center_id = u.campus_center_id
        JOIN leave_type lt ON lt.leave_type_id = ?
        WHERE u.user_id = ?
    ");
    $uStmt->bind_param('ii', $leaveTypeId, $userId);
    $uStmt->execute();
    $uInfo = $uStmt->get_result()->fetch_assoc();

    // ดึง balance
    $fiscalYear = (date('m') >= 10) ? date('Y') + 543 : date('Y') + 542;
    $bStmt = $db->prepare("SELECT * FROM leave_balance WHERE user_id=? AND fiscal_year=?");
    $bStmt->bind_param('ii', $userId, $fiscalYear);
    $bStmt->execute();
    $balances = [];
    foreach ($bStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $b) {
        $balances[$b['leave_type_id']] = $b;
    }

    // ดึงการลาครั้งก่อนหน้าล่าสุด (approved) ของประเภทนี้
    $prevStmt = $db->prepare("
        SELECT start_date, end_date, actual_leave_days
        FROM leave_request
        WHERE user_id=? AND leave_type_id=? AND status='approved'
        ORDER BY start_date DESC LIMIT 1
    ");
    $prevStmt->bind_param('ii', $userId, $leaveTypeId);
    $prevStmt->execute();
    $prevLeave = $prevStmt->get_result()->fetch_assoc();

    $db->close();

    // สร้าง $lr จำลอง
    $lr = [
        'leave_type_id'     => $leaveTypeId,
        'leave_name'        => $uInfo['leave_name'] ?? '',
        'first_name'        => $uInfo['first_name'] ?? '',
        'last_name'         => $uInfo['last_name']  ?? '',
        'position'          => $uInfo['position']   ?? '',
        'dept_name'         => $uInfo['dept_name']  ?? '',
        'phone'             => $uInfo['phone']      ?? '',
        'signature_image'   => $uInfo['signature_image'] ?? '',
        'reason'            => $reason,
        'start_date'        => $startDate,
        'end_date'          => $endDate,
        'actual_leave_days' => $actualDays,
        'submitted_date'    => date('Y-m-d'),
        'user_id'           => $userId,
        'prev_start_date'   => $prevLeave['start_date'] ?? '',
        'prev_end_date'     => $prevLeave['end_date'] ?? '',
        'prev_days'         => $prevLeave['actual_leave_days'] ?? '',
    ];
    $workflows = [];
} else {
$lrId = intval($_GET['id'] ?? 0);
if (!$lrId) { http_response_code(400); exit('Missing id'); }

$db = getDB();

// ดึงข้อมูลใบลา
$stmt = $db->prepare("
    SELECT lr.*, lt.name AS leave_name, lt.leave_type_id,
           u.first_name, u.last_name, u.position, u.phone, u.email,
           u.signature_image,
           d.name AS dept_name, c.name AS campus_name,
           pt.name AS ptype_name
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
$lr = $stmt->get_result()->fetch_assoc();

if (!$lr) { http_response_code(404); exit('Not found'); }

// ตรวจสิทธิ์: เจ้าของใบลา หรือ admin
$userId = $_SESSION['user_id'];
$activeRole = $_SESSION['active_role'] ?? 'personnel';
if ($lr['user_id'] != $userId && !in_array($activeRole, ['sub_admin','head_admin','dept_head','vice_dean','dean'])) {
    http_response_code(403); exit('Forbidden');
}

// ดึงสถิติการลา
$fiscalYear = (date('m') >= 10) ? date('Y') + 543 : date('Y') + 542;
$statStmt = $db->prepare("
    SELECT lb.leave_type_id, lb.used_days, lb.remaining_days
    FROM leave_balance lb
    WHERE lb.user_id = ? AND lb.fiscal_year = ?
");
$statStmt->bind_param('ii', $lr['user_id'], $fiscalYear);
$statStmt->execute();
$balances = [];
foreach ($statStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $b) {
    $balances[$b['leave_type_id']] = $b;
}

// ดึงข้อมูล workflow (ลายเซ็น)
$wfStmt = $db->prepare("
    SELECT aw.step_order, aw.status, aw.signature_image,
           CONVERT_TZ(aw.actioned_at, '+00:00', '+07:00') AS actioned_at,
           u.first_name, u.last_name, u.position
    FROM approval_workflow aw
    JOIN user u ON u.user_id = aw.approver_user_id
    WHERE aw.leave_request_id = ?
    ORDER BY aw.step_order
");
$wfStmt->bind_param('i', $lrId);
$wfStmt->execute();
$workflows = $wfStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$db->close();

} // end else (not preview)

// เลือก template และ fields ตามประเภทการลา
$leaveTypeId = $lr['leave_type_id'];
$templateMap = [
    1 => ['template' => 'sick',       'fields' => 'sick.json'],       // ลาป่วย
    2 => ['template' => 'sick',       'fields' => 'sick.json'],       // ลากิจ
    3 => ['template' => 'sick',       'fields' => 'sick.json'],       // ลาคลอด
    4 => ['template' => 'vacation',   'fields' => 'vacation.json'],   // ลาพักผ่อน
    5 => ['template' => 'study',      'fields' => 'study.json'],      // ลาไปศึกษา
    6 => ['template' => 'ordination', 'fields' => 'ordination.json'], // ลาอุปสมบท
];

$tmpl = $templateMap[$leaveTypeId] ?? $templateMap[1];

// path
$BASE   = __DIR__ . '/..';
$ASSETS = $BASE . '/pdf_assets';
$TEMPLATES = [
    'sick'       => $ASSETS . '/templates/sick.pdf',
    'vacation'   => $ASSETS . '/templates/vacation.pdf',
    'study'      => $ASSETS . '/templates/study.pdf',
    'ordination' => $ASSETS . '/templates/ordination.pdf',
];

// สร้าง Python script สำหรับ generate PDF
$pythonScript = <<<PYTHON
import json, io, sys, os
from reportlab.pdfgen import canvas
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from pypdf import PdfReader, PdfWriter

ASSETS = sys.argv[1]
TEMPLATE = sys.argv[2]
FIELDS_JSON = sys.argv[3]
DATA_JSON = sys.argv[4]
OUTPUT = sys.argv[5]

# Register Thai font
font_path = os.path.join(ASSETS, 'fonts', 'Sarabun.ttf')
pdfmetrics.registerFont(TTFont('Sarabun', font_path))
FONT = 'Sarabun'

with open(FIELDS_JSON, encoding='utf-8') as f:
    config = json.load(f)
with open(DATA_JSON, encoding='utf-8') as f:
    data = json.load(f)

reader = PdfReader(TEMPLATE)
page = reader.pages[0]
pdf_w = float(page.mediabox.width)
pdf_h = float(page.mediabox.height)

page_info = config['pages'][0]
use_image = 'image_width' in page_info

packet = io.BytesIO()
c = canvas.Canvas(packet, pagesize=(pdf_w, pdf_h))

for field in config['form_fields']:
    et = field['entry_text']
    text = et['text']
    font_size = et.get('font_size', 9)
    field_type = et.get('type', 'text')
    align = et.get('align', 'left')
    y_offset = et.get('y_offset', 0)

    for k, v in data.items():
        text = text.replace('{{' + k + '}}', str(v))

    eb = field['entry_bounding_box']
    if use_image:
        iw = page_info['image_width']
        ih = page_info['image_height']
        x1 = eb[0] * pdf_w / iw
        x2 = eb[2] * pdf_w / iw
        y1 = eb[1] * pdf_h / ih
        y2 = eb[3] * pdf_h / ih
    else:
        x1, y1, x2, y2 = eb[0], eb[1], eb[2], eb[3]

    box_w = x2 - x1
    box_h = y2 - y1
    rl_y = pdf_h - y2 + y_offset

    if field_type == 'signature':
        # อ่าน key จาก placeholder เช่น {{sig_step1}} หรือ {{signature_image}}
        import re
        keys = re.findall(r'\{\{(\w+)\}\}', et['text'])
        sig_path = ''
        for key in keys:
            val = data.get(key, '')
            if val and os.path.exists(val):
                sig_path = val
                break
        if sig_path:
            c.drawImage(sig_path, x1, rl_y, width=box_w, height=box_h, mask='auto', preserveAspectRatio=True)
        continue

    if not text.strip() or font_size == 0:
        continue

    c.setFont(FONT, font_size)
    c.setFillColorRGB(0, 0, 0)

    if align == 'center':
        text_w = c.stringWidth(text, FONT, font_size)
        x = x1 + (box_w - text_w) / 2
    elif align == 'right':
        text_w = c.stringWidth(text, FONT, font_size)
        x = x2 - text_w - 2
    else:
        x = x1 + 2

    c.drawString(x, rl_y, text)

c.save()
packet.seek(0)

overlay = PdfReader(packet)
writer = PdfWriter()
base = reader.pages[0]
base.merge_page(overlay.pages[0])
writer.add_page(base)
with open(OUTPUT, 'wb') as f:
    writer.write(f)

# ถ้า mode=image ให้แปลง PDF เป็นรูปภาพ
import sys
if len(sys.argv) > 6 and sys.argv[6] == 'image':
    import fitz
    doc = fitz.open(OUTPUT)
    page = doc[0]
    mat = fitz.Matrix(1.5, 1.5)  # zoom 1.5x
    pix = page.get_pixmap(matrix=mat)
    img_path = OUTPUT.replace('.pdf', '.png')
    pix.save(img_path)
    doc.close()
    print('IMAGE:' + img_path)
else:
    print('OK')
PYTHON;

// เตรียม data สำหรับ generate
$thMonths = ['','มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน',
             'กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];

function thDate($date) {
    global $thMonths;
    if (!$date) return '';
    date_default_timezone_set('Asia/Bangkok');
    $ts = strtotime($date);
    return date('j', $ts) . ' ' . $thMonths[(int)date('n', $ts)] . ' ' . (date('Y', $ts) + 543);
}
function thDateShort($date) {
    if (!$date) return '';
    $ts = strtotime($date);
    return date('j', $ts) . ' ' . date('M', $ts) . ' ' . (date('y', $ts) + 43);
}

$leaveTypeName = $lr['leave_name'];
$leaveTypeCheck = match($leaveTypeId) { 1=>1, 2=>2, 3=>3, default=>1 };

// ดึงสถิติ — นับจาก leave_request จริง (approved) ในปีงบประมาณนั้น
// ปีงบประมาณไทย: ต.ค. - ก.ย. เช่น 2568 = ต.ค.2025 - ก.ย.2026
date_default_timezone_set('Asia/Bangkok');
$currentMonth = (int)date('m');
$currentYear  = (int)date('Y'); // AD year
// ถ้าเดือน 10-12 = ปีงบเริ่มปีนี้, ถ้าเดือน 1-9 = ปีงบเริ่มปีที่แล้ว
$fiscalStartAD = ($currentMonth >= 10) ? $currentYear : $currentYear - 1;
$fiscalStart   = $fiscalStartAD . '-10-01';
$fiscalEnd     = ($fiscalStartAD + 1) . '-09-30';

$sickBal     = $balances[1] ?? ['used_days'=>0,'remaining_days'=>0];
$personalBal = $balances[2] ?? ['used_days'=>0,'remaining_days'=>0];
$maternityBal= $balances[3] ?? ['used_days'=>0,'remaining_days'=>0];
$vacBal      = $balances[4] ?? ['used_days'=>0,'remaining_days'=>0];

// ถ้า balance ไม่มีข้อมูล ให้นับจาก leave_request แทน
$calcUsed = function($uid, $ltid, $excludeId, $fs, $fe) {
    $conn = getDB();
    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(actual_leave_days),0) AS total
        FROM leave_request
        WHERE user_id=? AND leave_type_id=? AND status='approved'
          AND start_date >= ? AND start_date <= ?
          AND (? = 0 OR leave_request_id != ?)
    ");
    $stmt->bind_param('iissii', $uid, $ltid, $fs, $fe, $excludeId, $excludeId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $conn->close();
    return (int)($row['total'] ?? 0);
};

$uid = $lr['user_id'];
$excId = $isPreview ? 0 : ($lrId ?? 0);

if (empty($balances[1])) $sickBal['used_days']      = $calcUsed($uid, 1, $excId, $fiscalStart, $fiscalEnd);
if (empty($balances[2])) $personalBal['used_days']   = $calcUsed($uid, 2, $excId, $fiscalStart, $fiscalEnd);
if (empty($balances[3])) $maternityBal['used_days']  = $calcUsed($uid, 3, $excId, $fiscalStart, $fiscalEnd);
if (empty($balances[4])) $vacBal['used_days']        = $calcUsed($uid, 4, $excId, $fiscalStart, $fiscalEnd);

// วันที่ครั้งก่อนหน้า (สำหรับ preview มาจาก $lr, สำหรับ non-preview ดึงจาก DB)
$prevStart = $lr['prev_start_date'] ?? '';
$prevEnd   = $lr['prev_end_date']   ?? '';
$prevDays  = $lr['prev_days']       ?? '';
if (!$isPreview) {
    // ดึงการลาครั้งก่อนหน้าล่าสุดของประเภทนี้
    $db2 = getDB();
    $pStmt = $db2->prepare("
        SELECT start_date, end_date, actual_leave_days
        FROM leave_request
        WHERE user_id=? AND leave_type_id=? AND status='approved'
          AND leave_request_id != ?
        ORDER BY start_date DESC LIMIT 1
    ");
    $pStmt->bind_param('iii', $lr['user_id'], $leaveTypeId, $lrId);
    $pStmt->execute();
    $pRow = $pStmt->get_result()->fetch_assoc();
    $db2->close();
    if ($pRow) {
        $prevStart = $pRow['start_date'];
        $prevEnd   = $pRow['end_date'];
        $prevDays  = $pRow['actual_leave_days'];
    }
}

$data = [
    'written_date'  => thDate($lr['submitted_date'] ?? date('Y-m-d')),
    'full_name'     => ($lr['first_name'] ?? '') . ' ' . ($lr['last_name'] ?? ''),
    'position'      => $lr['position'] ?? '',
    'department'    => $lr['dept_name'] ?? '',
    'reason'        => $lr['reason'] ?? '',
    'start_date'    => thDate($lr['start_date']),
    'end_date'      => thDate($lr['end_date']),
    'days'          => $lr['actual_leave_days'] ?? '',
    'phone'         => $lr['phone'] ?? '',
    'check_sick'      => $leaveTypeId == 1 ? '/' : '',
    'check_personal'  => $leaveTypeId == 2 ? '/' : '',
    'check_maternity' => $leaveTypeId == 3 ? '/' : '',
    // ติ๊กประเภทลาครั้งก่อน (ทั้งนี้ข้าพเจ้าได้ลา)
    'prev_check_sick'      => $leaveTypeId == 1 ? '/' : '',
    'prev_check_personal'  => $leaveTypeId == 2 ? '/' : '',
    'prev_check_maternity' => $leaveTypeId == 3 ? '/' : '',
    // วันที่ครั้งก่อน
    'prev_start_date' => thDate($prevStart),
    'prev_end_date'   => thDate($prevEnd),
    'prev_days'       => $prevDays ?: '',
    // สถิติ: ลามาแล้ว = นับจาก approved requests (ไม่รวมครั้งนี้), curr = ครั้งนี้, total = รวม
    'stat_sick_prev'      => $sickBal['used_days'],
    'stat_sick_curr'      => $leaveTypeId == 1 ? $lr['actual_leave_days'] : 0,
    'stat_sick_total'     => $sickBal['used_days'] + ($leaveTypeId==1 ? $lr['actual_leave_days'] : 0),
    'stat_personal_prev'  => $personalBal['used_days'],
    'stat_personal_curr'  => $leaveTypeId == 2 ? $lr['actual_leave_days'] : 0,
    'stat_personal_total' => $personalBal['used_days'] + ($leaveTypeId==2 ? $lr['actual_leave_days'] : 0),
    'stat_maternity_prev' => $maternityBal['used_days'],
    'stat_maternity_curr' => $leaveTypeId == 3 ? $lr['actual_leave_days'] : 0,
    'stat_maternity_total'=> $maternityBal['used_days'] + ($leaveTypeId==3 ? $lr['actual_leave_days'] : 0),
    // vacation
    'accumulated_days'  => $vacBal['used_days'],
    'total_rights'      => ($vacBal['remaining_days'] ?? 0),
    'substitute'        => '',
    'stat_prev'         => $vacBal['used_days'],
    'stat_curr'         => $leaveTypeId == 4 ? $lr['actual_leave_days'] : 0,
    'stat_total'        => $vacBal['used_days'] + ($leaveTypeId==4 ? $lr['actual_leave_days'] : 0),
    // study
    'subject'           => 'ขออนุญาตลา' . $leaveTypeName,
    'to'                => 'คณบดี',
    'level'             => '',
    'birthday'          => '',
    'start_work_date'   => '',
    'salary'            => '',
    'purpose'           => $lr['reason'] ?? '',
    'country'           => '',
    'scholarship'       => '',
    // ordination
    'written_date'      => thDate($lr['submitted_date'] ?? date('Y-m-d')),
    // signature ผู้ยื่น + ชื่อ
    'signature_image'   => $lr['signature_image'] ? ($BASE . '/' . $lr['signature_image']) : '',
    'submitter_name'    => ($lr['first_name'] ?? '') . ' ' . ($lr['last_name'] ?? ''),
    // signature + วันที่อนุมัติแต่ละขั้น
    'sig_step1'  => '', 'date_step1' => '', 'name_step1' => '',
    'sig_step2'  => '', 'date_step2' => '', 'name_step2' => '',
    'sig_step3'  => '', 'date_step3' => '', 'name_step3' => '',
    'sig_step4'  => '', 'date_step4' => '', 'name_step4' => '',
    // ติ๊กอนุญาต/ไม่อนุญาต (คณบดี step4)
    'check_approved' => '',
    'check_rejected' => '',
];

// ใส่ลายเซ็น + วันที่ + ชื่อของผู้อนุมัติที่อนุมัติแล้ว
foreach ($workflows as $wf) {
    $step = $wf['step_order'];
    if ($wf['status'] === 'approved') {
        if (!empty($wf['signature_image'])) {
            $data['sig_step'  . $step] = $BASE . '/' . $wf['signature_image'];
        }
        if (!empty($wf['actioned_at'])) {
            $data['date_step' . $step] = thDate($wf['actioned_at']);
        }
        $data['name_step' . $step] = $wf['first_name'] . ' ' . $wf['last_name'];
        // ติ๊กอนุญาต เมื่อคณบดี (step4) อนุมัติ
        if ($step === 4) $data['check_approved'] = '/';
    }
    if ($wf['status'] === 'rejected' && $step === 4) {
        $data['check_rejected'] = '/';
    }
}

// ถ้าเป็น preview สำหรับ approver (มี approver_step) ให้ใส่ลายเซ็นตัวเองด้วย
if (isset($_GET['approver_step']) && isset($_GET['approver_sig'])) {
    $aStep = intval($_GET['approver_step']);
    $aSig  = $_GET['approver_sig'];
    $aAction = $_GET['action'] ?? 'approve';
    if ($aStep >= 1 && $aStep <= 4 && $aSig) {
        $data['sig_step'  . $aStep] = $BASE . '/' . $aSig;
        // ดึงจาก workflows ที่มีอยู่แล้ว
        foreach ($workflows as $wf) {
            if ($wf['step_order'] == $aStep) {
                $approveDate = !empty($wf['actioned_at']) ? $wf['actioned_at'] : date('Y-m-d', strtotime('now', strtotime('+7 hours', strtotime('UTC'))));
                $data['date_step' . $aStep] = thDate($approveDate);
                $data['name_step' . $aStep] = $wf['first_name'] . ' ' . $wf['last_name'];
                // ติ๊กอนุญาต/ไม่อนุญาต เฉพาะ step 4 (คณบดี)
                if ($aStep === 4) {
                    if ($aAction === 'reject') {
                        $data['check_rejected'] = '/';
                    } else {
                        $data['check_approved'] = '/';
                    }
                }
                break;
            }
        }
    }
}

// สร้าง temp files
$tmpData   = tempnam(sys_get_temp_dir(), 'leave_data_') . '.json';
$tmpScript = tempnam(sys_get_temp_dir(), 'gen_pdf_') . '.py';
$tmpOutput = tempnam(sys_get_temp_dir(), 'leave_pdf_') . '.pdf';
$fieldsPath = $ASSETS . '/fields/' . $tmpl['fields'];
$templatePath = $TEMPLATES[$tmpl['template']];

file_put_contents($tmpData, json_encode($data, JSON_UNESCAPED_UNICODE));
file_put_contents($tmpScript, $pythonScript);

// run python
$pythonPath = "C:\\Users\\Asus TUF\\AppData\\Local\\Programs\\Python\\Python313\\python.exe";
$imageMode = ($isPreview || isset($_GET['format']) && $_GET['format'] === 'image') ? 'image' : '';
$cmd = escapeshellarg($pythonPath) . " " . escapeshellarg($tmpScript) . " "
     . escapeshellarg($ASSETS) . " "
     . escapeshellarg($templatePath) . " "
     . escapeshellarg($fieldsPath) . " "
     . escapeshellarg($tmpData) . " "
     . escapeshellarg($tmpOutput) . " "
     . ($imageMode ? escapeshellarg($imageMode) : '') . " 2>&1";

$result = shell_exec($cmd);

if (!file_exists($tmpOutput) || filesize($tmpOutput) < 100) {
    http_response_code(500);
    header('Content-Type: text/plain');
    echo "Error generating PDF: $result";
    exit;
}

// ส่ง output
$wantImage = $isPreview || (isset($_GET['format']) && $_GET['format'] === 'image');

if ($wantImage) {
    $imgOutput = str_replace('.pdf', '.png', $tmpOutput);
    if (file_exists($imgOutput)) {
        header('Content-Type: image/png');
        header('Content-Length: ' . filesize($imgOutput));
        readfile($imgOutput);
        @unlink($imgOutput);
    } else {
        http_response_code(500);
        header('Content-Type: text/plain');
        echo "Image not generated. Python output: $result";
    }
} else {
    $filename = 'ใบลา_' . $lr['first_name'] . '_' . date('Ymd', strtotime($lr['start_date'])) . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
    header('Content-Length: ' . filesize($tmpOutput));
    readfile($tmpOutput);
}

// cleanup
@unlink($tmpData);
@unlink($tmpScript);
@unlink($tmpOutput);