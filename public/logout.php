<?php
require __DIR__ . '/../src/bootstrap.php';
// Chỉ đăng xuất bằng POST có mã CSRF, để một đường link lạ không thể đăng xuất người dùng
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('index.php');
verify_csrf();
logout_user();
session_start();
flash('Bạn đã đăng xuất.');
redirect('login.php');
