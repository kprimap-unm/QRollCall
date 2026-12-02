<?php
require 'db.php';

if (!empty($_SESSION['lecturer_id'])) {
    header("Location: dashboard.php");
} else {
    header("Location: login.php");
}
exit;