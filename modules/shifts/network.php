<?php
login_required();
if (!can('shift.assign')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

$pdo = db();
$flash = null;

// Simple IPv4 validation
function is_ipv4($ip){ return (bool)filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4); }

// Handle actions
if ($_SERVER['REQUEST_METHOD']==='POST') {
  $act = $_POST['__act'] ?? '';

  if ($act === 'add') {
    $label = trim($_POST['label'] ?? '');
    $ip    = trim($_POST['public_ip'] ?? '');
    if ($label !== '' && is_ipv4($ip)) {
      $st = $pdo->prepare("INSERT IGNORE INTO ip_whitelist (label, public_ip, active) VALUES (?,?,1)");
      $st->execute([$label, $ip]);
      $flash = ['type'=>'ok','text'=>'IP დაემატა whitelist-ს.'];
    } else {
      $flash = ['type'=>'error','text'=>'გთხოვ, შეიყვანე სწორი Label და IPv4.'];
    }
  }

  if ($act === 'toggle') {
    $id  = (int)($_POST['id'] ?? 0);
    $cur = (int)($_POST['active'] ?? 1);
    $st  = $pdo->prepare("UPDATE ip_whitelist SET active=? WHERE id=?");
    $st->execute([$cur?0:1, $id]);
    $flash = ['type'=>'ok','text'=>'სტატუსი განახლდა.'];
  }

  if ($act === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    $st = $pdo->prepare("DELETE FROM ip_whitelist WHERE id=?");
    $st->execute([$id]);
    $flash = ['type'=>'ok','text'=>'ჩანაწერი წაიშალა.'];
  }
}

// Load data
$list = $pdo->query("SELECT id, label, public_ip, active, created_at FROM ip_whitelist ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<h2 class="m0 mb12">ქსელი — IP Whitelist</h2>

<?php if ($flash): ?>
  <div class="alert" style="<?= $flash['type']==='ok' ? 'background:#ecfdf5;border-color:#bbf7d0;color:#065F46' : '' ?>">
    <?=htmlspecialchars($flash['text'])?>
  </div>
<?php endif; ?>

<div class="card">
  <form method="post" class="row" style="align-items:end">
    <input type="hidden" name="__act" value="add">
    <div class="col">
      <label>Label</label>
      <input name="label" placeholder="Main Office" required>
    </div>
    <div class="col">
      <label>Public IPv4</label>
      <input name="public_ip" placeholder="94.11.12.12" pattern="\d{1,3}(\.\d{1,3}){3}" required>
    </div>
    <div>
      <button type="submit">დამატება</button>
    </div>
  </form>
</div>

<div class="card" style="padding:0; margin-top:12px; overflow:auto">
  <table class="table">
    <thead>
      <tr>
        <th>ID</th>
        <th>Label</th>
        <th>Public IP</th>
        <th>Active</th>
        <th>Created</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($list as $row): ?>
      <tr>
        <td><?=$row['id']?></td>
        <td><?=htmlspecialchars($row['label'])?></td>
        <td><?=htmlspecialchars($row['public_ip'])?></td>
        <td><?= $row['active'] ? '✓' : '—' ?></td>
        <td><?=htmlspecialchars($row['created_at'])?></td>
        <td style="white-space:nowrap">
          <form method="post" style="display:inline">
            <input type="hidden" name="__act" value="toggle">
            <input type="hidden" name="id" value="<?=$row['id']?>">
            <input type="hidden" name="active" value="<?=$row['active']?>">
            <button type="submit"><?= $row['active'] ? 'დაინაქტივება' : 'გააქტიურება' ?></button>
          </form>
          <form method="post" style="display:inline" onsubmit="return confirm('წაშლა?')">
            <input type="hidden" name="__act" value="delete">
            <input type="hidden" name="id" value="<?=$row['id']?>">
            <button class="danger">წაშლა</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$list): ?>
      <tr><td colspan="6">ჩანაწერები ჯერ არ არის.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<div class="muted" style="margin-top:8px">
  შენიშვნა: Clock ქმედებები იმუშავებს მხოლოდ აქ მითითებული აქტიური IP-ებიდან.
</div>
