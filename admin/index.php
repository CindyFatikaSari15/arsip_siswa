<?php
require "config.php";
$u = wajib_login();
header("Location: dashboard.php");
exit;
