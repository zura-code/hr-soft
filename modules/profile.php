<?php
login_required();
$pdo = db();
$me = current_user();

function split_name_local($full){
  $parts = preg_split('/\s+/', trim((string)$full));
  $first = $parts ? array_shift($parts) : '';
  $last  = $parts ? implode(' ', $parts) : '';
  return [$first,$last];
}
function email_ok_local($s){
  return (bool)preg_match('/^[^@\s]+@[^@\s]+$/u', trim($s ?? ''));
}

[$first,$last] = split_name_local($me['full_name'] ?? '');
$canEditContact = is_admin() || can('profile.edit.contact'); // ← ნაგულისხმევად false (თუ არ მიანიჭებ).

$msgs = [];

/* -------- მხოლოდ მაშინ შევინახოთ სახელი/ელფოსტა, თუ უფლება არსებობს -------- */
if ($canEditContact && is_post() && ($_POST['__action'] ?? '')==='save_profile') {
  $newFirst = trim($_POST['first_name'] ?? '');
  $newLast  = trim($_POST['last_name'] ?? '');
  $newEmail = trim($_POST['email'] ?? '');

  $errs = [];
  if ($newFirst==='') $errs[] = 'სახელი აუცილებელია.';
  if ($newLast==='')  $errs[] = 'გვარი აუცილებელია.';
  if (!email_ok_local($newEmail)) $errs[] = 'ელფოსტის ფორმატი არასწორია.';

  if (!$errs) {
    try {
      $st = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email=? AND id<>?");
      $st->execute([$newEmail, $me['id']]);
      if ((int)$st->fetchColumn() > 0) {
        $errs[] = 'ეს ელფოსტა უკვე გამოყენებულია.';
      } else {
        $full = trim($newFirst.' '.$newLast);
        $upd = $pdo->prepare("UPDATE users SET full_name=?, email=? WHERE id=?");
        $upd->execute([$full, $newEmail, $me['id']]);

        // თუ გაქვს ასეთი ჰელპერი, განაახლე session-cache
        if (function_exists('refresh_current_user')) { refresh_current_user(); }

        $msgs[] = ['ok','პროფილი განახლდა.'];
        $first=$newFirst; $last=$newLast; $me['email']=$newEmail;
      }
    } catch (Throwable $e) {
      $msgs[] = ['err','შეცდომა: '.htmlspecialchars($e->getMessage())];
    }
  }
  if ($errs) $msgs[] = ['err', implode(' ', $errs)];
}

/* -------- პაროლის შეცვლა ყველასთვის დაშვებულია -------- */
if (is_post() && ($_POST['__action'] ?? '')==='change_password') {
  $old = (string)($_POST['old_password'] ?? '');
  $new = (string)($_POST['new_password'] ?? '');
  $rep = (string)($_POST['repeat_password'] ?? '');

  $errs = [];
  if ($new==='') $errs[] = 'ახალი პაროლი სავალდებულოა.';
  if ($new !== $rep) $errs[] = 'პაროლები არ ემთხვევა.';
  // თუ გაქვს ძველი პაროლის შემოწმება
  $st = $pdo->prepare("SELECT password_hash FROM users WHERE id=?");
  $st->execute([$me['id']]);
  $hash = (string)$st->fetchColumn();
  if ($hash && !password_verify($old, $hash)) $errs[] = 'ძველი პაროლი არასწორია.';

  if (!$errs) {
    $newHash = password_hash($new, PASSWORD_BCRYPT);
    $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([$newHash,$me['id']]);
    $msgs[] = ['ok','პაროლი განახლდა.'];
  } else {
    $msgs[] = ['err', implode(' ', $errs)];
  }
}
?>
<h2 class="m0 mb12">ჩემი პროფილი</h2>

<?php foreach ($msgs as [$type,$text]): ?>
  <div class="alert" style="<?= $type==='ok' ? 'background:#ecfdf5;border-color:#bbf7d0;color:#065F46' : '' ?>">
    <?= htmlspecialchars($text) ?>
  </div>
<?php endforeach; ?>

<div class="grid grid-2">
  <div class="card">
    <h3 class="m0 mb8">პირადი მონაცემები</h3>
    <form method="post" class="grid grid-2">
      <input type="hidden" name="__action" value="save_profile">
      <div>
        <label>სახელი</label>
        <input name="first_name" value="<?=htmlspecialchars($first)?>" <?= $canEditContact? '' : 'readonly' ?>>
      </div>
      <div>
        <label>გვარი</label>
        <input name="last_name" value="<?=htmlspecialchars($last)?>" <?= $canEditContact? '' : 'readonly' ?>>
      </div>
      <div class="col" style="grid-column:1/-1">
        <label>ელფოსტა</label>
        <input name="email" value="<?=htmlspecialchars($me['email'] ?? '')?>" <?= $canEditContact? '' : 'readonly' ?>>
      </div>

      <?php if ($canEditContact): ?>
        <div style="grid-column:1/-1; text-align:right">
          <button type="submit">შენახვა</button>
        </div>
      <?php else: ?>
        <div style="grid-column:1/-1; color:#64748b">
          <small>სახელი/გვარი/ელფოსტა იცვლება მხოლოდ ადმინისტრატორის მიერ.</small>
        </div>
      <?php endif; ?>
    </form>
  </div>

  <div class="card">
    <h3 class="m0 mb8">პაროლის შეცვლა</h3>
    <form method="post" class="grid grid-2">
      <input type="hidden" name="__action" value="change_password">
      <div class="col" style="grid-column:1/-1">
        <label>ძველი პაროლი</label>
        <input name="old_password" type="password" required>
      </div>
      <div>
        <label>ახალი პაროლი</label>
        <input name="new_password" type="password" required>
      </div>
      <div>
        <label>გაიმეორე პაროლი</label>
        <input name="repeat_password" type="password" required>
      </div>
      <div style="grid-column:1/-1; text-align:right">
        <button type="submit">განახლება</button>
      </div>
    </form>
  </div>
</div>

<div class="card" style="margin-top:12px">
  <b>როლი:</b> <?= htmlspecialchars($me['role_name'] ?? '') ?> 
  <span class="badge">ნახვადი / შეუცვლელი პროფილიდან</span>
</div>
