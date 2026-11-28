<?php
require __DIR__ . '/inc/bootstrap.php';
redirect(current_user() ? 'dashboard.php' : 'report.php');
