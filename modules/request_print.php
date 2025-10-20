<?php
// modules/request_print.php — A4 universal HR request sheet (print-safe)
login_required();
if (!can('request.export')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

$pdo = db();
$rid = isset($_GET['id']) ? (int)$_GET['id'] : 0;

/* --- Fetch request, type, creator (supports creator_user_id/requester_id) --- */
$stmt = $pdo->prepare("
  SELECT r.*,
         rt.code  AS type_code,
         rt.label AS type_label,
         u.full_name AS creator_name,
         u.email     AS creator_email
  FROM requests r
  LEFT JOIN request_types rt ON rt.id = r.type_id
  LEFT JOIN users u ON u.id = COALESCE(r.creator_user_id, r.requester_id)
  WHERE r.id = ?
");
$stmt->execute([$rid]);
$req = $stmt->fetch();
if (!$req) { http_response_code(404); echo "<div class='alert'>განაცხადი ვერ მოიძებნა.</div>"; return; }

/* --- Decode payload --- */
$payload = $req['payload_json'] ? (json_decode($req['payload_json'], true) ?: []) : [];

/* --- If target_user exists (for sanction etc.), resolve name --- */
$targetUser = null;
if (!empty($payload['target_user_id'])) {
  $uu = $pdo->prepare("SELECT id, full_name, email FROM users WHERE id=?");
  $uu->execute([(int)$payload['target_user_id']]);
  $targetUser = $uu->fetch() ?: null;
}

/* --- Branding assets --- */
$logo = '';
$logoPath = __DIR__ . '/../assets/logo.png';
if (is_file($logoPath)) {
  $b64 = base64_encode(file_get_contents($logoPath));
  $logo = "data:image/png;base64,$b64";
}
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* --- Type/title helpers --- */
$typeCode  = strtolower((string)($req['type_code'] ?? ''));
$typeLabel = trim((string)($req['type_label'] ?? $typeCode));
$status    = strtolower((string)$req['status']);
$creator   = trim((string)($req['creator_name'] ?? ''));

/* --- Smart sentence generator (ka) ----------------------------------------- */
$lcTitle = mb_strtolower($typeLabel, 'UTF-8');
$has = fn($k) => array_key_exists($k, $payload) && $payload[$k] !== '' && $payload[$k] !== null;

$start   = $payload['start_date'] ?? '';
$end     = $payload['end_date']   ?? '';
$date    = $payload['date']       ?? ($start ?: '');
$t1      = $payload['time_from']  ?? '';
$t2      = $payload['time_to']    ?? '';
$comment = trim((string)($payload['comment'] ?? ''));

function sentence_vacation($creator,$start,$end,$comment){
  $s = "გთხოვთ მომანიჭოთ შვებულება {$start}–{$end} პერიოდით.";
  if ($comment!=='') $s .= " დამატებითი ინფორმაცია: {$comment}.";
  return $s;
}
function sentence_dayoff($creator,$date,$t1,$t2,$comment){
  if ($t1 && $t2) {
    $s = "გთხოვთ დამეთვლოთ Day-Off {$date} თარიღს, დროით {$t1}–{$t2}.";
  } else {
    $s = "გთხოვთ დამეთვლოთ Day-Off {$date} თარიღზე.";
  }
  if ($comment!=='') $s .= " კომენტარი: {$comment}.";
  return $s;
}
function sentence_absence($creator,$date,$comment){
  $s = "გთხოვთ განვმარტო გაცდენა {$date} თარიღზე.";
  if ($comment!=='') $s .= " მიზეზი: {$comment}.";
  return $s;
}
function sentence_termination($creator,$date,$comment){
  $when = $date ?: '___';
  $s = "გთხოვთ მე, {$creator}, გამანთავისუფლოთ დაკავებული თანამდებობიდან {$when} რიცხვიდან.";
  if ($comment!=='') $s .= " დამატებითი განმარტება: {$comment}.";
  return $s;
}
function sentence_generic($typeLabel,$comment,$date,$start,$end,$t1,$t2){
  if ($start && $end) {
    $s = "გთხოვთ დაამტკიცოთ {$typeLabel} {$start}–{$end} პერიოდში.";
  } elseif ($date && $t1 && $t2) {
    $s = "გთხოვთ დაამტკიცოთ {$typeLabel} {$date} თარიღს, დროით {$t1}–{$t2}.";
  } elseif ($date) {
    $s = "გთხოვთ დაამტკიცოთ {$typeLabel} {$date} თარიღზე.";
  } else {
    $s = "გთხოვთ დაამტკიცოთ განაცხადი — {$typeLabel}.";
  }
  if ($comment!=='') $s .= " კომენტარი: {$comment}.";
  return $s;
}

$isVacation   = (str_contains($typeCode,'vacation') || str_contains($lcTitle,'შვებულ'));
$isDayOff     = (str_contains($typeCode,'day') || str_contains($lcTitle,'day') || str_contains($lcTitle,'დრო'));
$isAbsence    = (str_contains($typeCode,'absence') || str_contains($lcTitle,'გაცდენ'));
$isTerminate  = (str_contains($typeCode,'terminate') || str_contains($lcTitle,'განთავისუფლ'));

$mainSentence = '';
$isSanction   = !empty($payload['sanction_type']) || !empty($payload['reason']) || !empty($payload['deduction_amount']) || !empty($payload['target_user_id']);

if ($isSanction) {
  $mainSentence = "სანქციის დაფიქსირების ფორმა.";
} elseif ($isVacation && $start && $end) {
  $mainSentence = sentence_vacation($creator,$start,$end,$comment);
} elseif ($isDayOff && ($date || $start) ) {
  $mainSentence = sentence_dayoff($creator, ($date ?: $start), $t1, $t2, $comment);
} elseif ($isAbsence && ($date || $start)) {
  $mainSentence = sentence_absence($creator, ($date ?: $start), $comment);
} elseif ($isTerminate) {
  $mainSentence = sentence_termination($creator, ($date ?: $start), $comment);
} else {
  $mainSentence = sentence_generic($typeLabel,$comment,$date,$start,$end,$t1,$t2);
}

/* --- Pretty labels (used only for fields that actually exist) --- */
$nice = [
  'start_date'       => 'დაწყების თარიღი',
  'end_date'         => 'დასრულების თარიღი',
  'date'             => 'თარიღი',
  'time_from'        => 'დასაწყისი დრო',
  'time_to'          => 'დასრულება დრო',
  'comment'          => 'კომენტარი',
  'target_user_id'   => 'სამიზნე თანამშრომელი',
  'sanction_type'    => 'სანქციის ტიპი',
  'reason'           => 'მიზეზი',
  'deduction_amount' => 'დაკლებული თანხა',
];

/* --- Status badge class --- */
$statusClass = $status==='approved' ? 's-ok' : ($status==='pending' ? 's-warn' : 's-err');
?>
<!doctype html>
<html lang="ka">
<head>
  <meta charset="utf-8">
  <title>A4 • განაცხადი #<?= (int)$req['id'] ?> — <?= e($typeLabel) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <style>
    :root{
      --brand:#0e9488;
      --brand-dark:#0b7a71;
      --ink:#0f172a;
      --muted:#475569;
      --border:#e2e8f0;
      --paper:#ffffff;
      --bg1:#0b3a3a;  /* darker screen bg */
      --bg2:#0e5f5f;
      --ok:#16a34a; --warn:#f59e0b; --err:#dc2626;
    }

    /* Page & print config */
    @page { size: A4; margin: 12mm; }
    @media print {
      html, body { margin:0 !important; padding:0 !important; background:#fff !important; }
      /* Hide everything but our print-root */
      body * { visibility: hidden !important; }
      .print-root, .print-root * { visibility: visible !important; }
      .print-root { position: static !important; }
      /* Remove shadows/roundings on print */
      .sheet { width:auto !important; min-height:auto !important; box-shadow:none !important; border-radius:0 !important; background:#fff !important; }
      .foot { display:none !important; }
    }

    /* Screen styling */
    body{ margin:0; background:linear-gradient(180deg, var(--bg1), var(--bg2)); font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial; color:var(--ink) }
    .wrap.print-root{ display:flex; justify-content:center; padding:24px }
    .sheet{ width:210mm; min-height:297mm; background: var(--paper); box-shadow: 0 14px 36px rgba(0,0,0,.25); border-radius:14px; overflow:hidden; position:relative; }

    /* Header band */
    .band{ background: linear-gradient(90deg, var(--brand-dark), var(--brand)); color:#fff; padding:16px 20px; display:flex; align-items:center; justify-content:space-between; }
    .brand-left{ display:flex; gap:12px; align-items:center }
    .brand-left img{ height:36px }
    .title{ margin:0; font-size:20px; font-weight:800; letter-spacing:.2px }
    .subtitle{ font-size:12px; opacity:.95 }

    .status{ display:inline-flex; align-items:center; gap:8px; padding:7px 12px; border-radius:999px; background:#fff; color:var(--brand-dark); font-weight:800; box-shadow:0 1px 0 rgba(0,0,0,.06) }
    .dot{ width:9px; height:9px; border-radius:50%; background:var(--brand-dark) }
    .s-ok .dot{ background:var(--ok) } .s-warn .dot{ background:var(--warn) } .s-err .dot{ background:var(--err) }

    /* Content */
    .pad{ padding:18px }
    .grid{ display:grid; grid-template-columns: 1fr 1fr; gap:14px }
    .card{ border:1px solid var(--border); border-radius:12px; padding:14px; box-shadow:0 2px 8px rgba(15,23,42,.04); background:#fff }
    .card h3{ margin:0 0 8px 0; font-size:14px; text-transform:uppercase; letter-spacing:.5px; color:#0b132b }

    table.meta{ width:100%; border-collapse:collapse; font-size:13px }
    .meta td{ padding:7px 9px; border-bottom:1px solid var(--border) }
    .meta td:first-child{ width:36%; color:#1f2937; font-weight:600 }

    .p{ font-size:14px; line-height:1.6; margin:0 }

    .kv{ display:grid; grid-template-columns: 180px 1fr; gap:10px 14px; font-size:13px }
    .k{ color:#1f2937; font-weight:600 } .v{ color:#0f172a }

    .sigs{ display:grid; grid-template-columns: 1fr 1fr 1fr; gap:16px }
    .sig{ border:1px dashed #cbd5e1; border-radius:12px; padding:14px; min-height:100px; background:#f8fafc }
    .sig .role{ font-size:12px; color:#334155; font-weight:600 }
    .line{ height:46px; border-bottom:1.5px solid #64748b; margin-top:22px }
    .dt{ font-size:12px; color:#334155; margin-top:8px }

    .foot{ padding:12px 18px 16px 18px; display:flex; justify-content:space-between; color:#475569; font-size:11px }
    .btns{ display:flex; gap:8px }
    .btn{ border:0; background:var(--brand-dark); color:#fff; padding:9px 14px; border-radius:9px; cursor:pointer }
    .btn.outline{ background:#fff; color:var(--brand-dark); border:1px solid var(--brand-dark) }

    .mb14{ margin-bottom:14px }
  </style>
</head>
<body>
  <!-- print-root ensures ONLY this block prints -->
  <div class="wrap print-root">
    <section class="sheet">

      <div class="band">
        <div class="brand-left">
          <?php if ($logo): ?><img src="<?= $logo ?>" alt="logo"><?php endif; ?>
          <div>
            <h1 class="title">HR Request • #<?= (int)$req['id'] ?></h1>
            <div class="subtitle"><?= e($typeLabel) ?></div>
          </div>
        </div>
        <div class="status <?= $statusClass ?>">
          <span class="dot"></span>
          <span style="text-transform:capitalize"><?= e($status) ?></span>
        </div>
      </div>

      <div class="pad">
        <div class="grid mb14">
          <div class="card">
            <h3>მეტა</h3>
            <table class="meta">
              <tr>
                <td>თანამშრომელი</td>
                <td><?= e($req['creator_name']) ?> &lt;<?= e($req['creator_email']) ?>&gt;</td>
              </tr>
              <tr>
                <td>ტიპი</td>
                <td><?= e($typeLabel) ?></td>
              </tr>
              <tr>
                <td>შექმნის დრო</td>
                <td><?= e($req['created_at']) ?></td>
              </tr>
              <tr>
                <td>ბოლო განახლება</td>
                <td><?= e($req['updated_at']) ?></td>
              </tr>
            </table>
          </div>

          <div class="card">
            <h3>მთავარი განაცხადი</h3>
            <p class="p"><?= e($mainSentence) ?></p>
          </div>
        </div>

        <?php if ($isSanction): ?>
          <div class="card mb14">
            <h3>სანქციის დეტალები</h3>
            <div class="kv">
              <div class="k">სამიზნე თანამშრომელი</div>
              <div class="v">
                <?php if ($targetUser): ?>
                  <?= e($targetUser['full_name']) ?> <?= $targetUser['email'] ? ' &lt;'.e($targetUser['email']).'&gt;' : '' ?>
                <?php else: ?>
                  <?= e($payload['target_user_id']) ?>
                <?php endif; ?>
              </div>
              <?php if ($has('sanction_type')): ?><div class="k">სანქციის ტიპი</div><div class="v"><?= e($payload['sanction_type']) ?></div><?php endif; ?>
              <?php if ($has('reason')):        ?><div class="k">მიზეზი</div><div class="v"><?= e($payload['reason']) ?></div><?php endif; ?>
              <?php if ($has('deduction_amount')): ?><div class="k">დაკლებული თანხა</div><div class="v"><?= e($payload['deduction_amount']) ?></div><?php endif; ?>
              <?php if ($has('comment')):       ?><div class="k">კომენტარი</div><div class="v"><?= nl2br(e($payload['comment'])) ?></div><?php endif; ?>
            </div>
          </div>
        <?php else: ?>
          <div class="card mb14">
            <h3>დეტალები</h3>
            <div class="kv">
              <?php foreach (['start_date','end_date','date','time_from','time_to','comment'] as $k): ?>
                <?php if ($has($k)): ?>
                  <div class="k"><?= e($nice[$k]) ?></div>
                  <div class="v"><?= $k==='comment' ? nl2br(e($payload[$k])) : e($payload[$k]) ?></div>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <div class="card">
          <h3>ხელმოწერები</h3>
          <div class="sigs">
            <div class="sig">
              <div class="role">Employee</div>
              <div class="line"></div>
              <div class="dt">Date: ____________</div>
            </div>
            <div class="sig">
              <div class="role">Manager / HR</div>
              <div class="line"></div>
              <div class="dt">Date: ____________</div>
            </div>
            <div class="sig">
              <div class="role">Director</div>
              <div class="line"></div>
              <div class="dt">Date: ____________</div>
            </div>
          </div>
        </div>
      </div>

      <div class="foot noprint">
        <div>დოკ. ID: #<?= (int)$req['id'] ?> • შექმნა: <?= e($req['created_at']) ?> • HR Department — Confidential</div>
        <div class="btns">
          <button class="btn outline"
            onclick="if(document.referrer && document.referrer.includes(location.host)){history.back();}else{location.href='?page=requests';}">
            უკან
          </button>
          <button class="btn" onclick="window.print()">ბეჭდვა</button>
        </div>
      </div>

    </section>
  </div>
</body>
</html>
