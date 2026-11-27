<?php
require_once __DIR__ . '/includes/khaosat.php';
unset($_SESSION['ks']);
header('Location: ' . ks_link('login'));
