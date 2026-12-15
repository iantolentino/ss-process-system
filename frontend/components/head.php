<?php /** @var string $title */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<script>/* theme and look before first paint: this account's saved choice (per user id), else light. Sign-in pages are always light. */
document.documentElement.dataset.uid = "<?= (int) ($user['id'] ?? 0) ?>";
document.documentElement.dataset.mode = localStorage.getItem("theme:<?= (int) ($user['id'] ?? 0) ?>") || "light";   /* light, dark or auto (follows the device) */
document.documentElement.dataset.theme = document.documentElement.dataset.mode === "auto" ? (matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light") : document.documentElement.dataset.mode;
document.documentElement.dataset.palette = localStorage.getItem("palette:<?= (int) ($user['id'] ?? 0) ?>") || "default";</script>
<title><?= htmlspecialchars($title) ?> - PPS</title>
<link rel="icon" type="image/png" href="<?= base_url('frontend/assets/favicon.png') ?>">
<link rel="apple-touch-icon" href="<?= base_url('frontend/assets/apple-touch-icon.png') ?>">
<link rel="shortcut icon" href="<?= base_url('favicon.ico') ?>">
<link rel="stylesheet" href="<?= base_url('frontend/css/base.css') ?>?v=<?= filemtime(ROOT . '/frontend/css/base.css') ?>">
<link rel="stylesheet" href="<?= base_url('frontend/css/mac.css') ?>?v=<?= filemtime(ROOT . '/frontend/css/mac.css') ?>">
</head>
<body>
