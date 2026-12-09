<?php /** @var string $title */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<script>/* theme and look before first paint: saved choice, else the computer setting */
document.documentElement.dataset.theme = localStorage.getItem("theme") || (matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light");
document.documentElement.dataset.palette = localStorage.getItem("palette") || "default";</script>
<title><?= htmlspecialchars($title) ?> — Strata Staff</title>
<link rel="icon" type="image/png" href="<?= base_url('frontend/assets/favicon.png') ?>">
<link rel="apple-touch-icon" href="<?= base_url('frontend/assets/apple-touch-icon.png') ?>">
<link rel="shortcut icon" href="<?= base_url('favicon.ico') ?>">
<link rel="stylesheet" href="<?= base_url('frontend/css/base.css') ?>?v=<?= filemtime(ROOT . '/frontend/css/base.css') ?>">
</head>
<body>
