<?php
login_required();
if (!can('request.submit') && !can('requests.submit')) {
  http_response_code(403); echo "<h3>403 — უფლება არ გაქვს</h3>"; return;
}

$pdo = db();
$me  = current_user();

/* ------------ helpers ------------- */
function rt_get_types(PDO $pdo): array {
  return $pdo->query("SELECT id,code,label FROM request_types WHERE active=1 ORDER BY label")->fetchAll();
}
function rt_get_flags(PDO $pdo, int $type_id): array {
  $st = $pdo->prepare("SELECT label,
    COALESCE(has_comment,0) as has_comment,
    COALESCE(has_date_range,0) as has_date_range,
    COALESCE(has_time_range,0) as has_time_range,
    COALESCE(has_attachment,0) as has_attachment
  FROM request_types WHERE id=?");
  $st->execute([$type_id]);
  $r = $st->fetch() ?: [];
  return [
    'label'           => $r['label'] ?? null,
    'has_comment'     => (int)($r['has_comment'] ?? 0),
    'has_date_range'  => (int)($r['has_date_range'] ?? 0),
    'has_time_range'  => (int)($r['has_time_range'] ?? 0),
    'has_attachment'  => (int)($r['has_attachment'] ?? 0),
  ];
}
function rt_get_fields(PDO $pdo, int $type_id): array {
  $st = $pdo->prepare("SELECT id,type_id,field_key,label,input_type,required,options_json,order_index
                       FROM request_type_fields WHERE type_id=? ORDER BY order_index,id");
  $st->execute([$type_id]);
  $rows = $st->fetchAll();
  if ($rows) return $rows;

  // fallback to flags → generate synthetic fields
  $f = rt_get_flags($pdo, $type_id);
  $out = []; $ord=1;
  if ($f['has_date_range']) $out[] = ['field_key'=>'date_range','label'=>'თარიღების დიაპაზონი','input_type'=>'date_range','required'=>1,'options_json'=>null,'order_index'=>$ord++,'type_id'=>$type_id];
  if ($f['has_time_range']) $out[] = ['field_key'=>'time_range','label'=>'დროის დიაპაზონი','input_type'=>'time_range','required'=>0,'options_json'=>null,'order_index'=>$ord++,'type_id'=>$type_id];
  if ($f['has_comment'])    $out[] = ['field_key'=>'comment','label'=>'კომენტარი','input_type'=>'textarea','required'=>0,'options_json'=>null,'order_index'=>$ord++,'type_id'=>$type_id];
  return $out;
}
function all_active_users(PDO $pdo): array {
  return $pdo->query("SELECT id, full_name FROM users WHERE is_active=1 ORDER BY full_name")->fetchAll();
}
function perm_exists(PDO $pdo, string $code): bool {
  $s=$pdo->prepare("SELECT COUNT(*) FROM permissions WHERE code=?"); $s->execute([$code]); return (int)$s->fetchColumn()>0;
}
function ensure_dir(string $path): void { if (!is_dir($path)) @mkdir($path, 0775, true); }

/* ------------ choose type ------------- */
$types = rt_get_types($pdo);
$selected_type_id = (int)($_REQUEST['type_id'] ?? 0);
if ($selected_type_id<=0 && $types){
  foreach($types as $t){
    $pc='request.'.$t['code'].'.create';
    if (perm_exists($pdo,$pc) && !can($pc)) continue;
    $selected_type_id=(int)$t['id']; break;
  }
}

$flags   = $selected_type_id ? rt_get_flags($pdo,$selected_type_id) : ['has_attachment'=>0];
$users   = all_active_users($pdo);
$fields  = $selected_type_id ? rt_get_fields($pdo,$selected_type_id) : [];

$errors = [];

/* ------------- submit -------------- */
if (is_post() && ($_POST['__action'] ?? '')==='submit_request') {
  $type_id = (int)($_POST['type_id'] ?? 0);
  if ($type_id<=0) $errors[] = "ტიპი არასწორია.";

  // permissions per-type (optional)
  if (!$errors){
    $tr = $pdo->prepare("SELECT code,active FROM request_types WHERE id=?");
    $tr->execute([$type_id]);
    $td = $tr->fetch();
    if (!$td || (int)$td['active']!==1) $errors[]="ტიპი ინაქტიურია.";
    $pc = 'request.'.($td['code'] ?? '').'.create';
    if (perm_exists($pdo,$pc) && !can($pc)) $errors[]="ამ ტიპის შექმნის უფლება არ გაქვს.";
  }

  $fields = $errors? [] : rt_get_fields($pdo,$type_id);

  // collect payload
  $payload=[];
  if (!$errors){
    foreach($fields as $f){
      $key=$f['field_key']; $type=$f['input_type']; $req=((int)($f['required']??0)===1);
      $val=null;
      switch($type){
        case 'date':
          $val=trim($_POST[$key]??''); if($req && $val==='') $errors[]="$f[label] სავალდებულოა."; break;
        case 'date_range':
          $a=trim($_POST[$key.'_start']??''); $b=trim($_POST[$key.'_end']??'');
          if($req && (!$a||!$b)) $errors[]="$f[label] (დიაპაზონი) სავალდებულოა.";
          if($a && $b && $a>$b)  $errors[]="$f[label]: დასაწყისი დიდია დასრულებაზე.";
          $val=['start'=>$a,'end'=>$b]; break;
        case 'time_range':
          $a=trim($_POST[$key.'_from']??''); $b=trim($_POST[$key.'_to']??'');
          if($req && (!$a||!$b)) $errors[]="$f[label] (დროის დიაპაზონი) სავალდებულოა.";
          if($a && $b && $a>=$b) $errors[]="$f[label]: დასაწყისი უნდა იყოს დასრულებამდე.";
          $val=['from'=>$a,'to'=>$b]; break;
        case 'textarea':
          $val=trim($_POST[$key]??''); if($req && $val==='') $errors[]="$f[label] სავალდებულოა."; break;
        case 'number':
          $raw=trim($_POST[$key]??''); if($raw===''){ if($req) $errors[]="$f[label] სავალდებულოა."; }
          elseif(!is_numeric($raw)){ $errors[]="$f[label] რიცხვი უნდა იყოს."; }
          else {$val=0+$raw;} break;
        case 'user_picker':
          $uid=(int)($_POST[$key]??0); if($req && $uid<=0) $errors[]="$f[label] სავალდებულოა."; $val=$uid; break;
        case 'select':
          $val=trim($_POST[$key]??''); if($req && $val==='') $errors[]="$f[label] აირჩიე მნიშვნელობა."; break;
        case 'checkbox':
          $val= isset($_POST[$key]) ? 1 : 0; if($req && !$val) $errors[]="$f[label] უნდა იყოს მონიშნული."; break;
        default:
          $val=trim($_POST[$key]??''); if($req && $val==='') $errors[]="$f[label] სავალდებულოა.";
      }
      $payload[$key]=$val;
    }
  }

  // ფაილების მინიმალური ვალიდაცია (თუ ტიპს სჭირდება)
  $willAcceptFiles = (int)($_POST['__has_attachment'] ?? 0) === 1;
  if ($willAcceptFiles && !empty($_FILES['attachments']['name'])) {
    // ok (აქ შეგიძლია ზომის/ფორმატის შემოწმებებიც დაამატო სურვილისამებრ)
  }

  if (!$errors){
    $pdo->beginTransaction();
    try{
      // create request — ჩავწეროთ requester_id-ც, რომ FK არ დაეცეს
      $ins = $pdo->prepare(
        "INSERT INTO requests (
            type_id, creator_user_id, requester_id, status, current_step, payload_json, created_at, updated_at
         ) VALUES (?,?,?, 'pending', 1, ?, NOW(), NOW())"
      );
      $ins->execute([$type_id, (int)$me['id'], (int)$me['id'], json_encode($payload, JSON_UNESCAPED_UNICODE)]);
      $rid=(int)$pdo->lastInsertId();

      // audit
      $act=$pdo->prepare("INSERT INTO request_actions(request_id,step_order,actor_user_id,action,note,created_at)
                          VALUES(?,?,?,?,?,NOW())");
      $act->execute([$rid,1,(int)$me['id'],'submit',null]);

      // attachments
      if ($willAcceptFiles && isset($_FILES['attachments']) && is_array($_FILES['attachments']['name'])) {
        $base = __DIR__.'/../uploads/requests/'.$rid;
        ensure_dir($base);
        $names = $_FILES['attachments']['name'];
        $tmps  = $_FILES['attachments']['tmp_name'];
        $types = $_FILES['attachments']['type'];
        $sizes = $_FILES['attachments']['size'];
        for($i=0;$i<count($names);$i++){
          if ($tmps[$i]==='' || !is_uploaded_file($tmps[$i])) continue;
          $orig = $names[$i];
          $mime = $types[$i] ?? null;
          $size = (int)($sizes[$i] ?? 0);
          $ext  = pathinfo($orig, PATHINFO_EXTENSION);
          $store= uniqid('att_',true).($ext?'.'.$ext:'');
          $dest = $base.'/'.$store;
          @move_uploaded_file($tmps[$i], $dest);

          $ai=$pdo->prepare("INSERT INTO request_attachments(request_id,stored_name,original_name,mime,size,uploaded_by)
                             VALUES(?,?,?,?,?,?)");
          $ai->execute([$rid,$store,$orig,$mime,$size,(int)$me['id']]);
        }
      }

      $pdo->commit();

      // Redirect — headers already sent ფოლბექით
      $target = '?page=request_view&id='.$rid;
      if (!headers_sent()) {
        header('Location: '.$target);
        exit;
      } else {
        echo "<script>window.location.href = ".json_encode($target).";</script>";
        echo '<noscript><meta http-equiv="refresh" content="0;url='.htmlspecialchars($target,ENT_QUOTES).'"></noscript>';
        exit;
      }
    }catch(Throwable $e){
      $pdo->rollBack();
      $errors[]="შეცდომა შენახვისას: ".$e->getMessage();
    }
  }

  $selected_type_id = $type_id ?: $selected_type_id;
  $flags = rt_get_flags($pdo,$selected_type_id);
  $fields= rt_get_fields($pdo,$selected_type_id);
}

/* ------------ render ------------- */
?>
<h2 style="margin-top:0">ახალი განაცხადი</h2>

<?php if ($errors): ?>
  <div class="alert"><?= htmlspecialchars(implode(" ", $errors)) ?></div>
<?php endif; ?>

<!-- ტიპის არჩევა -->
<form method="get" class="row" style="margin-bottom:12px">
  <input type="hidden" name="page" value="requests_submit">
  <div class="col">
    <label>ტიპი</label>
    <select name="type_id" onchange="this.form.submit()">
      <?php foreach ($types as $t): ?>
        <?php $pc='request.'.$t['code'].'.create'; $allowed = !(perm_exists($pdo,$pc) && !can($pc)); ?>
        <?php if ($allowed): ?>
          <option value="<?=$t['id']?>" <?= $selected_type_id===$t['id']?'selected':'' ?>>
            <?= htmlspecialchars($t['label']) ?> (<?= htmlspecialchars($t['code']) ?>)
          </option>
        <?php endif; ?>
      <?php endforeach; ?>
    </select>
  </div>
</form>

<?php if ($selected_type_id): ?>
  <form method="post" enctype="multipart/form-data" class="grid grid-2">
    <input type="hidden" name="__action" value="submit_request">
    <input type="hidden" name="type_id" value="<?=$selected_type_id?>">
    <input type="hidden" name="__has_attachment" value="<?= (int)$flags['has_attachment'] ?>">

    <?php foreach ($fields as $f): ?>
      <?php
        $key   = $f['field_key'];
        $label = $f['label'];
        $type  = $f['input_type'];
        $req   = (int)($f['required'] ?? 0)===1;
        $val   = $_POST[$key] ?? '';
        $opt   = $f['options_json'] ? json_decode($f['options_json'], true) : null;
        $optList = [];
        if (is_array($opt)) $optList = isset($opt['options']) && is_array($opt['options']) ? $opt['options'] : $opt;
      ?>
      <div class="col" style="<?= ($type==='textarea') ? 'grid-column:1/-1' : '' ?>">
        <label><?= htmlspecialchars($label) ?><?= $req?' *':'' ?></label>

        <?php if ($type==='date'): ?>
          <input type="date" name="<?=$key?>" value="<?=htmlspecialchars((string)$val)?>">

        <?php elseif ($type==='date_range'): ?>
          <?php $vs=$_POST[$key.'_start']??''; $ve=$_POST[$key.'_end']??''; ?>
          <div class="row">
            <div class="col"><input type="date" name="<?=$key?>_start" value="<?=htmlspecialchars((string)$vs)?>"></div>
            <div class="col"><input type="date" name="<?=$key?>_end"   value="<?=htmlspecialchars((string)$ve)?>"></div>
          </div>

        <?php elseif ($type==='time_range'): ?>
          <?php $vf=$_POST[$key.'_from']??''; $vt=$_POST[$key.'_to']??''; ?>
          <div class="row">
            <div class="col"><input type="time" name="<?=$key?>_from" value="<?=htmlspecialchars((string)$vf)?>"></div>
            <div class="col"><input type="time" name="<?=$key?>_to"   value="<?=htmlspecialchars((string)$vt)?>"></div>
          </div>

        <?php elseif ($type==='textarea'): ?>
          <textarea name="<?=$key?>" rows="4"><?=htmlspecialchars((string)$val)?></textarea>

        <?php elseif ($type==='number'): ?>
          <input type="number" name="<?=$key?>" step="0.01" value="<?=htmlspecialchars((string)$val)?>">

        <?php elseif ($type==='user_picker'): ?>
          <select name="<?=$key?>">
            <option value="0">— აირჩიე მომხმარებელი —</option>
            <?php foreach ($users as $u): ?>
              <option value="<?=$u['id']?>" <?= (string)$val===(string)$u['id']?'selected':'' ?>>
                <?=htmlspecialchars($u['full_name'])?>
              </option>
            <?php endforeach; ?>
          </select>

        <?php elseif ($type==='select'): ?>
          <select name="<?=$key?>">
            <option value=""><?= $req ? '— აირჩიე —' : '—' ?></option>
            <?php foreach ($optList as $o): ?>
              <option value="<?=htmlspecialchars((string)$o)?>" <?= (string)$val===(string)$o?'selected':'' ?>>
                <?=htmlspecialchars((string)$o)?>
              </option>
            <?php endforeach; ?>
          </select>

        <?php elseif ($type==='checkbox'): ?>
          <?php $checked = isset($_POST[$key]) ? 'checked' : ''; ?>
          <label style="display:flex;align-items:center;gap:8px">
            <input type="checkbox" name="<?=$key?>" value="1" <?=$checked?>> მონიშვნა
          </label>

        <?php else: ?>
          <input name="<?=$key?>" value="<?=htmlspecialchars((string)$val)?>">
        <?php endif; ?>
      </div>
    <?php endforeach; ?>

    <?php if (!empty($flags['has_attachment'])): ?>
      <div class="col" style="grid-column:1/-1">
        <label>მიმაგრებული ფაილი(ები)</label>
        <input type="file" name="attachments[]" multiple accept="image/*,.pdf">
        <div class="muted" style="margin-top:6px">შეგიძლია ასატვირთად აირჩიო რამდენიმე სურათი ან PDF.</div>
      </div>
    <?php endif; ?>

    <div style="grid-column:1/-1; display:flex; gap:8px">
      <button type="submit">გაგზავნა</button>
    </div>
  </form>
<?php else: ?>
  <div class="card">აქტიური ტიპი არ მოიძებნა, ან არც ერთზე არ გაქვს უფლება.</div>
<?php endif; ?>
