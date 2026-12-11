<?php
require_once __DIR__ . '/helpers.php';
$pageTitle = $pageTitle ?? 'Buffet Reservation';
$nav = $nav ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($pageTitle) ?> · Buffet Desk</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="index.php">
        <span class="brand-mark">BD</span>
        <span>
            <strong>Buffet Desk</strong>
            <small>Reservation queries</small>
        </span>
    </a>
    <nav>
        <a class="<?= $nav === 'dashboard' ? 'active' : '' ?>" href="index.php">Dashboard</a>
        <a class="<?= $nav === 'customers' ? 'active' : '' ?>" href="customers.php">Customers</a>
        <a class="<?= $nav === 'tables' ? 'active' : '' ?>" href="tables.php">Tables</a>
        <a class="<?= $nav === 'packages' ? 'active' : '' ?>" href="packages.php">Packages</a>
        <a class="<?= $nav === 'reservations' ? 'active' : '' ?>" href="reservations.php">Reservations</a>
        <a class="<?= $nav === 'reports' ? 'active' : '' ?>" href="reports.php">Reports</a>
    </nav>
</header>
<main class="wrap">
<?php $flash = take_flash(); if ($flash): ?>
    <div class="flash flash-<?= h($flash['type']) ?>"><?= h($flash['message']) ?></div>
<?php endif; ?>
