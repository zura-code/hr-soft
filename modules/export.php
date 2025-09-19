<?php
login_required();
if (!can('requests.export.pdf')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

$pdo = db();
$rid = isset($_GET['rid']) ? (int)$_GET['rid'] : 0;
$downloadPdf = isset($_GET['pdf']) && $_GET['pdf'] == '1';

$req = null; $steps=[]; $typeName='';

function render_list(PDO $pdo) {
  // აჩვენე დამტკიცებული განცხადებების სია, თუ rid არ არის მოწოდებული
  $rows = $pdo->query("
    SELECT r.id, r.type, r.created_at, u.full_name AS requester
    FROM requests r
    JOIN users u ON u.id=r.requester_id
    WHERE r.status='approved'
    ORDER BY r.id DESC
  ")->fetchAll();

  echo "<h2 class='m0 mb12'>ბეჭდვა / ექსპორტი (HR)</h2>";
  echo "<div class='card' style='padding:0'><table class='table'>";
  echo "<thead><tr><th>ID</th><th>ტიპი</th><th>განმცხადებელი</th><th>დრო</th><th></th></tr></thead><tbody>";
  foreach ($rows as $r) {
    $id = (int)$r['id'];
    echo "<tr>
      <td>{$id}</td>
      <td>".htmlspecialchars($r['type'])."</td>
      <td>".htmlspecialchars($r['requester'])."</td>
      <td>".htmlspecialchars($r['created_at'])."</td>
      <td><a class='btn' href='?page=export&rid={$id}'>გახსნა</a></td>
    </tr>";
  }
  if (!$rows) {
    echo "<tr><td colspan='5' style='color:#64748b; padding:12px'>ჯერ დამტკიცებული არაფერია.</td></tr>";
  }
  echo "</tbody></table></div>";
}

// თუ rid არ გვაქვს -> აჩვენე სია და გაჩერდი
if ($rid <= 0) { render_list($pdo); return; }

$st = $pdo->prepare("SELECT r.*, u.full_name AS requester_name, u.email AS requester_email
                     FROM requests r JOIN users u ON u.id=r.requester_id WHERE r.id=?");
$st->execute([$rid]); $req = $st->fetch();

if ($req) {
  $st2 = $pdo->prepare("SELECT * FROM request_steps WHERE request_id=? ORDER BY step_order");
  $st2->execute([$rid]); $steps = $st2->fetchAll();

  $tn = $pdo->prepare("SELECT name FROM types WHERE code=?");
  $tn->execute([$req['type']]); $typeName = (string)$tn->fetchColumn();
} else {
  echo "<div class='alert'>განაცხადი ვერ მოიძებნა.</div>"; return;
}

$payload = json_decode($req['payload'] ?? '[]', true) ?: [];

$companyName = 'Your Company';
$logoPath    = __DIR__ . '/../assets/logo.png';
$logoDataUrl = '';
if (is_file($logoPath)) {
  $mime = mime_content_type($logoPath) ?: 'image/png';
  $b64  = base64_encode(file_get_contents($logoPath));
  $logoDataUrl = "data:$mime;base64,$b64";
}

$createdISO = preg_replace('/[^0-9T:\- ]/','', (string)$req['created_at']);
$fileName   = sprintf('request-%d-%s.pdf', (int)$req['id'], date('Ymd', strtotime($createdISO ?: 'now')));

ob_start();
?>
<!doctype html>
<html lang="ka">
<head>
  <meta charset="utf-8">
  <title>HR Request — #<?= (int)$req['id'] ?></title>
  <style>
    @page { margin: 24px; }
    body{font-family:"DejaVu Sans",Arial,sans-serif;color:#0f172a;font-size:12.5px}
    .sheet{background:#fff;padding:0;margin:0}
    .row{display:flex;gap:16px}.col{flex:1}
    .h{font-size:20px;font-weight:700;margin:0 0 4px}.m{margin:0 0 10px;color:#475569}
    .box{border:1px solid #e2e8f0;border-radius:10px;padding:12px;margin:10px 0}
    .sig{height:64px;border-bottom:1px solid #cbd5e1;margin-top:22px}
    .badge{display:inline-block;padding:3px 8px;border-radius:999px;background:#eef2ff;color:#3730a3;font-size:12px}
    .muted{color:#64748b}
    .headerline{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:10px}
    .logo{height:40px}
    table.meta{width:100%;border-collapse:collapse;margin-top:6px}
    table.meta td{padding:4px 6px;border-bottom:1px solid #e5e7eb}
    ol{margin:8px 0 0 20px}
    .noprint{margin:10px 0 16px}
    @media print{.noprint{display:none}}
  </style>
</head>
<body>
  <div class="sheet">
    <div class="headerline">
      <div class="col">
        <div class="h">HR Request — #<?= (int)$req['id'] ?></div>
        <div class="m"><?= htmlspecialchars($typeName ?: $req['type']) ?> | <?= htmlspecialchars($req['created_at']) ?></div>
      </div>
      <div class="col" style="text-align:right">
        <?php if ($logoDataUrl): ?>
          <img class="logo" src="<?= $logoDataUrl ?>" alt="logo">
        <?php else: ?>
          <div class="muted"><?= htmlspecialchars($companyName) ?></div>
        <?php endif; ?>
        <div><span class="badge"><?= htmlspecialchars($req['status']) ?></span></div>
      </div>
    </div>

    <table class="meta">
      <tr>
        <td><b>Requester:</b> <?= htmlspecialchars($req['requester_name']) ?></td>
        <td><b>Email:</b> <?= htmlspecialchars($req['requester_email']) ?></td>
      </tr>
      <tr>
        <td><b>Type:</b> <?= htmlspecialchars($typeName ?: $req['type']) ?></td>
        <td><b>Created At:</b> <?= htmlspecialchars($req['created_at']) ?></td>
      </tr>
    </table>

    <div class="box">
      <b>Details</b><br>
      <?php if (empty($payload)): ?>
        <span class="muted">— არ არის დამატებითი ველები —</span>
      <?php else: ?>
        <?php foreach ($payload as $k=>$v): ?>
          <b><?= htmlspecialchars($k) ?>:</b> <?= htmlspecialchars((string)$v) ?><br>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <h3 style="margin:14px 0 6px">Approvals</h3>
    <div class="box">
      <ol>
        <?php foreach ($steps as $s): ?>
          <li>
            <b><?= (int)$s['step_order'] ?>. <?= htmlspecialchars($s['approver_role']) ?></b> —
            <?= htmlspecialchars($s['decision']) ?>
            <?php if ($s['decided_at']): ?> • <?= htmlspecialchars($s['decided_at']) ?><?php endif; ?>
            <?php if ($s['comment']): ?> • “<?= htmlspecialchars($s['comment']) ?>”<?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>
    </div>

    <div class="row" style="margin-top:18px">
      <div class="col">
        <div>Employee Signature</div>
        <div class="sig"></div>
        <div>Date: ___________</div>
      </div>
      <div class="col">
        <div>HR Signature</div>
        <div class="sig"></div>
        <div>Date: ___________</div>
      </div>
    </div>

    <div class="noprint">
      <button onclick="window.print()">Print</button>
      <a href="?page=export&rid=<?= (int)$req['id'] ?>&pdf=1" style="margin-left:8px; text-decoration:none">
        <button type="button">Download PDF</button>
      </a>
    </div>
  </div>
</body>
</html>
<?php
$html = ob_get_clean();

if ($downloadPdf) {
  $autoload = __DIR__ . '/../vendor/autoload.php';
  if (!is_file($autoload)) {
    header('Content-Type: text/html; charset=utf-8');
    echo "<div class='alert'>PDF გენერაციისთვის საჭიროა <code>composer require dompdf/dompdf:^2.0</code></div>";
    echo $html; return;
  }
  require $autoload;
  $options = new Dompdf\Options();
  $options->set('isRemoteEnabled', true);
  $options->set('defaultFont', 'DejaVu Sans');

  $dompdf = new Dompdf\Dompdf($options);
  $dompdf->loadHtml($html, 'UTF-8');
  $dompdf->setPaper('A4', 'portrait');
  $dompdf->render();
  $dompdf->stream($fileName, ['Attachment' => true]);
  return;
}

header('Content-Type: text/html; charset=utf-8');
echo $html;
