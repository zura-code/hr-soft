<?php
login_required();
if (!can('roles.manage')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

$pdo = db();

if (is_post() && isset($_POST['name'])) {
  $name = trim($_POST['name']);
  if ($name !== '') {
    try {
      $st = $pdo->prepare("INSERT INTO roles (name) VALUES (?)");
      $st->execute([$name]);
      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>დამატებულია.</div>";
    } catch (Throwable $e) {
      echo "<div class='alert'>შეცდომა: ".htmlspecialchars($e->getMessage())."</div>";
    }
  }
}

$roles = $pdo->query("SELECT id,name,created_at FROM roles ORDER BY id")->fetchAll();
?>
<h2 class="m0 mb12">როლები</h2>

<div class="row mb12">
  <div class="col">
    <form method="post" class="row">
      <div class="col">
        <label>როლის სახელი</label>
        <input name="name" placeholder="e.g. Director" required>
      </div>
      <div style="align-self:end">
        <button type="submit">დამატება</button>
      </div>
    </form>
  </div>
  <div class="col">
    <label>ძებნა</label>
    <input id="roleSearch" placeholder="ძებნა სახელით...">
  </div>
</div>

<div class="card" style="padding:0">
  <table class="table" id="rolesTbl">
    <thead>
      <tr>
        <th>ID</th><th>სახელი</th><th>შექმნა</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($roles as $r): ?>
        <tr>
          <td><?= (int)$r['id'] ?></td>
          <td class="role-name"><?= htmlspecialchars($r['name']) ?></td>
          <td><?= htmlspecialchars($r['created_at']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<script>
  const q = document.getElementById('roleSearch');
  const rows = [...document.querySelectorAll('#rolesTbl tbody tr')];
  q?.addEventListener('input', () => {
    const s = q.value.trim().toLowerCase();
    rows.forEach(tr => {
      const name = tr.querySelector('.role-name')?.textContent.toLowerCase() || '';
      tr.style.display = name.includes(s) ? '' : 'none';
    });
  });
</script>
