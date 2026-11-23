<?php /** @var string $title */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<script>/* theme before first paint: saved choice, else the computer setting */ document.documentElement.dataset.theme = localStorage.getItem("theme") || (matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light");</script>
<title><?= htmlspecialchars($title) ?> — Strata Staff</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= base_url('frontend/css/base.css') ?>?v=<?= filemtime(ROOT . '/frontend/css/base.css') ?>">
</head>
<body>
