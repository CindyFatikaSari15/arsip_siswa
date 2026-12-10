<?php
session_start();
session_destroy();
header('Location: ../admin/login.php?role=guru');
exit;
