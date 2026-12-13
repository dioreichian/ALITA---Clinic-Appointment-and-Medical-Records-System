<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

AccessGuard::logout();
session_start();
flash('info', 'You have been signed out safely.');
header('Location: ' . BASE_URL . '/index.php');
exit;
