<?php
session_start();
session_destroy();
header('Location: /leave_management/login.php');
exit;
