<?php
require __DIR__ . '/core.php';
$_SESSION = [];
session_destroy();
redirect('login.php');
