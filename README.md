# Sports Club Membership and Booking System
PHP 8.2 · MySQL 8 · Apache (XAMPP) — built from the project report and StarUML model.

## Install (XAMPP)
1. Copy this folder to `C:\xampp\htdocs\sports_club`.
2. Start Apache + MySQL. In phpMyAdmin → Import → `database.sql`.
3. Edit `config.php` if your MySQL password isn't empty.
4. Open http://localhost/sports_club/setup.php once (creates admin + staff), then DELETE `setup.php`.
5. Log in at http://localhost/sports_club/ — admin@club.test / Admin@12345 (change immediately).

## Roles
Admin (users, members, memberships, payments, facilities, all bookings, reports) · Booking Staff (review/confirm/reject/cancel bookings only) ·
Member (own membership + payments) · Client (create/track/cancel own bookings).

## Before going live
Use HTTPS, a non-root MySQL user with a strong password, regular backups, and delete setup.php.
