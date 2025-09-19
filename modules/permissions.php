<?php
login_required();
if (!can('permissions.manage')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

$pdo = db();

if (is_post() && isset($_POST['code'], $_POST['label'])) {
  $code  = trim($_POST['code']);
  $label = trim($_POST['label']);
  if ($code !== '' && $label !== '') {
    try {
      $st = $pdo->prepare("INSERT INTO permissions (code,label) VALUES (?,?)");
      $st->execute([$code,$label]);
      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>დამატებულია.</div>";
    } catch (Throwable $e) {
      echo "<div class='alert'>შეცდომა: ".htmlspecialchars($e->getMessage())."</div>";
    }
  }
}

$perms = $pdo->query("SELECT id,code,label FROM permissions ORDER BY code")->fetchAll();
?>
<h2 class="m0 mb12">პერმიშენები</h2>

<div class="row mb12">
  <form method="post" class="row" style="flex:1">
    <div class="col">
      <label>კოდი</label>
      <input name="code" placeholder="e.g. users.manage" required>
    </div>
    <div class="col">
      <label>ლეიბლი</label>
      <input name="label" placeholder="მომხმარებლების მართვა" required>
    </div>
    <div style="align-self:end">
      <button type="submit">დამატება</button>
    </div>
  </form>
  <div class="col">
    <label>ძებნა</label>
    <input id="permSearch" placeholder="ძებნა კოდ/ლეიბლით...">
  </div>
</div>

<div class="card" style="padding:0">
  <table class="table" id="permTbl">
    <thead>
      <tr>
        <th>ID</th><th>კოდი</th><th>ლეიბლი</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($perms as $p): ?>
        <tr>
          <td><?= (int)$p['id'] ?></td>
          <td class="perm-code"><?= htmlspecialchars($p['code']) ?></td>
          <td class="perm-label"><?= htmlspecialchars($p['label']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<script>
  const q = document.getElementById('permSearch');
  const rows = [...document.querySelectorAll('#permTbl tbody tr')];
  q?.addEventListener('input', () => {
    const s = q.value.trim().toLowerCase();
    rows.forEach(tr => {
      const code = tr.querySelector('.perm-code')?.textContent.toLowerCase() || '';
      const label = tr.querySelector('.perm-label')?.textContent.toLowerCase() || '';
      tr.style.display = (code.includes(s) || label.includes(s)) ? '' : 'none';
    });
  });
</script>
