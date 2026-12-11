<?php
// Run ONCE in the browser after importing database.sql, then DELETE this file.
require __DIR__ . '/bootstrap.php';
$pdo = db();
if ((int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() > 0) exit('Already set up. Delete setup.php.');
$ins = $pdo->prepare('INSERT INTO users (name,email,password_hash,role) VALUES (?,?,?,?)');
$ins->execute(['System Admin', 'admin@club.test', password_hash('Admin@12345', PASSWORD_DEFAULT), 'admin']);
$ins->execute(['Booking Staff', 'staff@club.test', password_hash('Staff@12345', PASSWORD_DEFAULT), 'staff']);
echo 'Created admin@club.test / Admin@12345 and staff@club.test / Staff@12345. Change these passwords, then delete setup.php.';
