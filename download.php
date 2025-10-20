<?php
require __DIR__.'/core.php';
login_required();
$pdo = db();
$me  = current_user();

$id = (int)($_GET['id'] ?? 0);
$inline = isset($_GET['inline']);

if ($id<=0) { http_response_code(404); exit("Not found"); }

$st=$pdo->prepare("SELECT a.*, r.type_id, r.creator_user_id
                   FROM request_attachments a
                   JOIN requests r ON r.id = a.request_id
                   WHERE a.id=?");
$st->execute([$id]);
$att = $st->fetch();
if (!$att) { http_response_code(404); exit("Not found"); }

// very simple access: creator OR approver of any step OR approvals.view
$allowed = false;
if ((int)$att['creator_user_id'] === (int)$me['id']) $allowed = true;
if (can('approvals.view')) $allowed = true;
if (!$allowed) {
  // check if my role is one of approvers for that type
  $roleId = (int)($me['role_id'] ?? 0);
  $c=$pdo->prepare("SELECT COUNT(*) FROM request_flows WHERE type_id=? AND approver_role_id=?");
  $c->execute([(int)$att['type_id'],$roleId]);
  if ((int)$c->fetchColumn()>0) $allowed = true;
}
if (!$allowed) { http_response_code(403); exit("Forbidden"); }

$path = __DIR__."/uploads/requests/{$att['request_id']}/".$att['stored_name'];
if (!is_file($path)) { http_response_code(404); exit("Missing file"); }

$mime = $att['mime'] ?: 'application/octet-stream';
$disp = $inline ? 'inline' : 'attachment';
header("Content-Type: $mime");
header("Content-Disposition: $disp; filename*=UTF-8''".rawurlencode($att['original_name']));
header("Content-Length: ".filesize($path));
readfile($path);
