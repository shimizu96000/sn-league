<?php
// 個別リーグ・リーグ選択画面のヘッダー。$page_title と、リーグ内のページでは $league を使う
$pl_logged_in = is_user_logged_in(false);
$pl_flash = $_SESSION['pl_flash'] ?? null;
unset($_SESSION['pl_flash']);
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - SN LEAGUE</title>
    <link rel="icon" href="assets/img/favicon.ico">
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
    <link rel="stylesheet" href="assets/css/league.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/league.css'); ?>">
</head>
<body class="pl-page">
    <div class="container">
        <nav class="pl-nav" aria-label="メニュー">
            <a href="index.php">リーグ選択</a>
            <a href="leagues.php">個別リーグ一覧</a>
            <?php if (isset($league['id'])): ?>
                <a href="league.php?id=<?php echo $league['id']; ?>">成績</a>
                <?php if (check_permission('submit_scores', false)): ?>
                    <a href="league_game.php?league=<?php echo $league['id']; ?>">成績入力</a>
                    <a href="league_settings.php?id=<?php echo $league['id']; ?>">設定</a>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($pl_logged_in): ?>
                <a href="logout.php" class="pl-nav-end">ログアウト（<?php echo htmlspecialchars(get_username()); ?>）</a>
            <?php else: ?>
                <a href="login.php" class="pl-nav-end">ログイン</a>
            <?php endif; ?>
        </nav>
        <main>
            <h1><?php echo htmlspecialchars($page_title); ?></h1>
            <?php if ($pl_flash !== null): ?><p class="status-message success" role="status"><?php echo htmlspecialchars($pl_flash); ?></p><?php endif; ?>
