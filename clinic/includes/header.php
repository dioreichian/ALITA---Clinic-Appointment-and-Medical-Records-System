<?php
declare(strict_types=1);
/** @var string $pageTitle */
$pageTitle = $pageTitle ?? APP_NAME;
$themeUserId = isset($currentUser) && $currentUser instanceof User ? (int) $currentUser->getId() : null;
$themeKey = $themeUserId !== null ? 'alita_theme_user_' . $themeUserId : 'alita_theme_guest';
$sidebarKey = $themeUserId !== null ? 'alita_sidebar_user_' . $themeUserId : '';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="light dark">
  <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
  <script>
    (function () {
      var themeKey = <?= json_encode($themeKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
      var sidebarKey = <?= json_encode($sidebarKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
      var root = document.documentElement;
      var theme = 'light';
      try {
        var savedTheme = localStorage.getItem(themeKey);
        if (savedTheme === 'dark' || savedTheme === 'light') theme = savedTheme;
        if (sidebarKey && localStorage.getItem(sidebarKey) === 'collapsed') {
          root.setAttribute('data-sidebar-collapsed', 'true');
        }
      } catch (error) {}
      root.setAttribute('data-theme', theme);
      root.setAttribute('data-bs-theme', theme);
      window.ALITA_THEME_KEY = themeKey;
      window.ALITA_SIDEBAR_KEY = sidebarKey;
    })();
  </script>
  <link rel="icon" type="image/svg+xml" href="<?= e(BASE_URL) ?>/assets/img/alita-mark.svg">
  <link href="<?= e(BASE_URL) ?>/assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
  <link href="<?= e(BASE_URL) ?>/assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/app.css') ?>">
</head>
<body>
