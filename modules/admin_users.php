<?php
login_required();
if (!can('users.manage')) { http_response_code(403); echo "<h3>403 — ნებართვა აკლია</h3>"; return; }

$pdo = db();

/* ---- Helpers ---- */
function email_ok($s){ 
  // ვუშვებთ local-domain ელფოსტებსაც (მაგ: user@local)
  return (bool)preg_match('/^[^@\s]+@[^@\s]+$/u', trim($s ?? ''));
}
function split_name($full){
  $parts = preg_split('/\s+/', trim((string)$full));
  $first = $parts ? array_shift($parts) : '';
  $last  = $parts ? implode(' ', $parts) : '';
  return [$first,$last];
}

/* ---- CREATE ---- */
if (is_post() && ($_POST['__action'] ?? '') === 'create') {
  $first = trim($_POST['first_name'] ?? '');
  $last  = trim($_POST['last_name'] ?? '');
  $email = trim($_POST['email'] ?? '');
  $pass  = (string)($_POST['password'] ?? '');
  $role  = (int)($_POST['role_id'] ?? 0);
  $active = isset($_POST['is_active']) ? 1 : 0;

  $errs = [];
  if ($first === '') $errs[] = "სახელი აუცილებელია.";
  if ($last  === '') $errs[] = "გვარი აუცილებელია.";
  if (!email_ok($email)) $errs[] = "ელფოსტის ფორმატი არასწორია.";
  if ($pass === '') $errs[] = "პაროლი აუცილებელია.";
  if ($role <= 0) $errs[] = "როლი აირჩიე.";

  if ($errs) {
    echo "<div class='alert'>".htmlspecialchars(implode(' ', $errs))."</div>";
  } else {
    try {
      $hash = password_hash($pass, PASSWORD_BCRYPT);
      $full = trim($first.' '.$last);
      $st = $pdo->prepare("INSERT INTO users (full_name,email,password_hash,role_id,is_active) VALUES (?,?,?,?,?)");
      $st->execute([$full,$email,$hash,$role,$active]);
      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>მომხმარებელი შექმნილია.</div>";
    } catch (Throwable $e) {
      // სავარაუდოდ დუბლიკატი ელფოსტა ან სხვა SQL შეცდომა
      $msg = $e->getMessage();
      if (stripos($msg,'duplicate') !== false || stripos($msg,'unique') !== false) {
        $msg = "ეს ელფოსტა უკვე გამოყენებულია.";
      }
      echo "<div class='alert'>შეცდომა: ".htmlspecialchars($msg)."</div>";
    }
  }
}

/* ---- TOGGLE ACTIVE ---- */
if (is_post() && ($_POST['__action'] ?? '') === 'toggle' && isset($_POST['uid'])) {
  $uid = (int)$_POST['uid'];
  $pdo->prepare("UPDATE users SET is_active = 1 - is_active WHERE id=?")->execute([$uid]);
  echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>სტატუსი შეიცვალა.</div>";
}

/* ---- RESET PASSWORD ---- */
if (is_post() && ($_POST['__action'] ?? '') === 'resetpw' && isset($_POST['uid'], $_POST['newpass'])) {
  $uid = (int)$_POST['uid'];
  $np  = (string)$_POST['newpass'];
  if ($np !== '') {
    $hash = password_hash($np, PASSWORD_BCRYPT);
    $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([$hash,$uid]);
    echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>პაროლი განახლდა.</div>";
  } else {
    echo "<div class='alert'>ცარიელი პაროლი დაუშვებელია.</div>";
  }
}

/* ---- UPDATE (edit: name/email/role/active) ---- */
if (is_post() && ($_POST['__action'] ?? '') === 'update' && isset($_POST['uid'])) {
  $uid   = (int)$_POST['uid'];
  $first = trim($_POST['first_name'] ?? '');
  $last  = trim($_POST['last_name'] ?? '');
  $email = trim($_POST['email'] ?? '');
  $role  = (int)($_POST['role_id'] ?? 0);
  $active = isset($_POST['is_active']) ? 1 : 0;

  $errs = [];
  if ($first === '') $errs[] = "სახელი აუცილებელია.";
  if ($last  === '') $errs[] = "გვარი აუცილებელია.";
  if (!email_ok($email)) $errs[] = "ელფოსტის ფორმატი არასწორია.";
  if ($role <= 0) $errs[] = "როლი აირჩიე.";

  if ($errs) {
    echo "<div class='alert'>".htmlspecialchars(implode(' ', $errs))."</div>";
  } else {
    try {
      $full = trim($first.' '.$last);
      $st = $pdo->prepare("UPDATE users SET full_name=?, email=?, role_id=?, is_active=? WHERE id=?");
      $st->execute([$full,$email,$role,$active,$uid]);
      echo "<div class='alert' style='background:#ecfdf5;border-color:#bbf7d0;color:#065F46'>ცვლილებები შენახულია.</div>";
    } catch (Throwable $e) {
      $msg = $e->getMessage();
      if (stripos($msg,'duplicate') !== false || stripos($msg,'unique') !== false) {
        $msg = "ეს ელფოსტა უკვე გამოყენებულია.";
      }
      echo "<div class='alert'>შეცდომა: ".htmlspecialchars($msg)."</div>";
    }
  }
}

/* ---- Data ---- */
$roles = $pdo->query("SELECT id,name FROM roles ORDER BY name")->fetchAll();
$roleOptions = function($currentId) use ($roles){
  $html = '<option value="">— აირჩიე —</option>';
  foreach ($roles as $r) {
    $sel = ((int)$currentId === (int)$r['id']) ? 'selected' : '';
    $html .= '<option value="'.$r['id'].'" '.$sel.'>'.htmlspecialchars($r['name']).'</option>';
  }
  return $html;
};

$users = $pdo->query("SELECT u.id,u.full_name,u.email,u.is_active,u.created_at,u.role_id,r.name AS role_name
                      FROM users u JOIN roles r ON r.id=u.role_id ORDER BY u.id DESC")->fetchAll();
?>
<h2 class="m0 mb12">მომხმარებლების მართვა</h2>

<div class="card mb12">
  <h3 class="m0 mb8">ახალი მომხმარებელი</h3>
  <form method="post" class="grid grid-3">
    <input type="hidden" name="__action" value="create">
    <div>
      <label>სახელი</label>
      <input name="first_name" required placeholder="ზურა">
    </div>
    <div>
      <label>გვარი</label>
      <input name="last_name" required placeholder="ბოლქვაძე">
    </div>
    <div>
      <label>ელფოსტა</label>
      <input name="email" type="text" required placeholder="user@local">
    </div>
    <div>
      <label>პაროლი</label>
      <input name="password" type="password" required>
    </div>
    <div>
      <label>როლი</label>
      <select name="role_id" required>
        <?= $roleOptions(null) ?>
      </select>
    </div>
    <div>
      <label>&nbsp;</label>
      <label style="display:flex; gap:6px; align-items:center">
        <input type="checkbox" name="is_active" checked> აქტიური
      </label>
    </div>
    <div style="align-self:end">
      <button type="submit">შექმნა</button>
    </div>
  </form>
</div>

<div class="card" style="padding:0">
  <table class="table">
    <thead>
      <tr>
        <th>ID</th><th>სახელი/გვარი</th><th>ელფოსტა</th><th>როლი</th><th>სტატუსი</th><th>დრო</th><th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($users as $u): list($fn,$ln)=split_name($u['full_name']); ?>
        <tr>
          <td><?= (int)$u['id'] ?></td>
          <td><?= htmlspecialchars($u['full_name']) ?></td>
          <td><?= htmlspecialchars($u['email']) ?></td>
          <td><?= htmlspecialchars($u['role_name']) ?></td>
          <td><?= $u['is_active'] ? 'აქტიური' : 'გათიშული' ?></td>
          <td><?= htmlspecialchars($u['created_at']) ?></td>
          <td>
            <form method="post" style="display:inline">
              <input type="hidden" name="__action" value="toggle">
              <input type="hidden" name="uid" value="<?=$u['id']?>">
              <button type="submit"><?= $u['is_active'] ? 'დეაქტივაცია' : 'აქტივაცია' ?></button>
            </form>

            <details style="display:inline-block; margin-left:6px">
              <summary class="btn" style="cursor:pointer">პაროლი</summary>
              <form method="post" style="display:flex; gap:6px; align-items:center; margin-top:6px">
                <input type="hidden" name="__action" value="resetpw">
                <input type="hidden" name="uid" value="<?=$u['id']?>">
                <input name="newpass" placeholder="ახალი პაროლი">
                <button type="submit">შენახვა</button>
              </form>
            </details>

            <details style="display:inline-block; margin-left:6px">
              <summary class="btn" style="cursor:pointer">რედაქტირება</summary>
              <form method="post" class="grid grid-3" style="margin-top:6px; min-width:560px">
                <input type="hidden" name="__action" value="update">
                <input type="hidden" name="uid" value="<?=$u['id']?>">
                <div>
                  <label>სახელი</label>
                  <input name="first_name" value="<?=htmlspecialchars($fn)?>">
                </div>
                <div>
                  <label>გვარი</label>
                  <input name="last_name" value="<?=htmlspecialchars($ln)?>">
                </div>
                <div>
                  <label>ელფოსტა</label>
                  <input name="email" value="<?=htmlspecialchars($u['email'])?>">
                </div>
                <div>
                  <label>როლი</label>
                  <select name="role_id">
                    <?= $roleOptions($u['role_id']) ?>
                  </select>
                </div>
                <div>
                  <label>&nbsp;</label>
                  <label style="display:flex; gap:6px; align-items:center">
                    <input type="checkbox" name="is_active" <?= $u['is_active']?'checked':'' ?>> აქტიური
                  </label>
                </div>
                <div style="align-self:end">
                  <button type="submit">შენახვა</button>
                </div>
              </form>
            </details>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$users): ?>
        <tr><td colspan="7" style="color:#64748b; padding:12px">მომხმარებლები ჯერ არ არის.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
