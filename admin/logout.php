<?php
require_once '../config.php';
require_once '../functions.php';

start_secure_session();
$_SESSION = array();
session_destroy();
redirect('admin/index.php');
?>