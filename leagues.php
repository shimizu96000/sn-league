<?php
// 個別リーグの一覧と作成
require_once 'includes/init.php';
check_permission('view_scores');
require_once 'db_connect.php';
require_once 'includes/private_league.php';
pl_ensure_tables($pdo);

$can_edit = check_permission('submit_scores', false);
$errors = [];
$name_input = '';
$rules = PL_DEFAULT_RULES;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_permission('submit_scores');
    pl_check_csrf();
    [$rules, $errors] = pl_validate_rules($_POST);
    $name_input = is_string($_POST['name'] ?? null) ? $_POST['name'] : '';
    $name = pl_clean_name($name_input);
    if ($name === null) $errors[] = 'リーグ名を' . PL_NAME_MAX . '文字以内で入力してください。';
    if (!$errors) {
        $id = pl_save_league($pdo, $name, $rules);
        pl_redirect("league.php?id=$id", 'リーグを作成しました。');
    }
}

$leagues = $pdo->query(
    'SELECT l.*, COUNT(g.id) AS games, MAX(g.played_on) AS last_played
     FROM pl_leagues l LEFT JOIN pl_games g ON g.league_id = l.id
     GROUP BY l.id ORDER BY l.id DESC'
)->fetchAll();

$page_title = '個別リーグ';
include 'includes/league_header.php';
?>
            <?php if (!$leagues): ?>
                <p class="pl-center">個別リーグはまだありません。</p>
            <?php else: ?>
                <ul class="pl-list">
                    <?php foreach ($leagues as $row): ?>
                        <li><a href="league.php?id=<?php echo (int)$row['id']; ?>">
                            <strong><?php echo h($row['name']); ?></strong>
                            <small><?php echo (int)$row['games']; ?>試合<?php if ($row['last_played']) echo '／最終 ' . h($row['last_played']); ?></small>
                        </a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ($can_edit): ?>
                <h2>新しいリーグを作る</h2>
                <?php pl_render_errors($errors); ?>
                <form method="post" action="leagues.php">
                    <?php echo pl_csrf_field(); ?>
                    <div class="form-group">
                        <label for="name">リーグ名</label>
                        <input type="text" id="name" name="name" maxlength="<?php echo PL_NAME_MAX; ?>" value="<?php echo h($name_input); ?>" required>
                    </div>
                    <?php pl_render_rule_fields($rules); ?>
                    <button type="submit" class="submit-btn">リーグを作る</button>
                </form>
            <?php endif; ?>
<?php include 'includes/league_footer.php'; ?>
