<?php
require __DIR__ . '/core.php';
$pdo = db();
$pdo->prepare("INSERT IGNORE INTO permissions (code,label) VALUES (?,?)")
    ->execute(['profile.edit.contact','საკუთარი სახელის/ელფოსტის ცვლილება პროფილიდან']);
echo "OK\n";
