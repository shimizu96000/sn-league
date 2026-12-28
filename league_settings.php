<?php
// 個別リーグの設定: 名前・ルール・選手・削除
require_once 'includes/init.php';
check_permission('submit_scores');
require_once 'db_connect.php';
require_once 'includes/private_league.php';
pl_ensure_tables($pdo);

$league = pl_require_league($pdo, $_GET['id'] ?? 0);
$can_delete = check_permission('manage_system', false);
$self = 'league_settings.php?id=' . $league['id'];
$form = $league;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pl_check_csrf();
    $action = $_POST['action'] ?? '';
    $name = pl_clean_name($_POST['name'] ?? null);
    $player_id = (int)($_POST['player_id'] ?? 0);
    $name_error = '名前を' . PL_NAME_MAX . '文字以内で入力してください。';

    if ($action === 'save') {
        [$rules, $errors] = pl_validate_rules($_POST);
        if ($name === null) $errors[] = $name_error;
        $registered = count(pl_fetch_players($pdo, $league['id']));
        if ($rules['member_count'] < $registered) {
            $errors[] = "登録済みの選手が{$registered}人いるため、参加人数をそれより少なくできません。";
        }
        if (!$errors) {
            pl_save_league($pdo, $name, $rules, $league['id']);
            pl_redirect($self, '設定を保存しました。過去の試合も新しいルールで計算されます。');
        }
        $form = ['name' => is_string($_POST['name'] ?? null) ? $_POST['name'] : ''] + $rules;
    } elseif ($action === 'add_player' || $action === 'rename_player') {
        if ($name === null) {
            $errors[] = $name_error;
        } elseif ($action === 'add_player' && count(pl_fetch_players($pdo, $league['id'])) >= $league['member_count']) {
            $errors[] = "参加人数（{$league['member_count']}人）分の選手が登録済みです。追加するには、先に参加人数を増やしてください。";
        } else {
            try {
                if ($action === 'add_player') {
                    $pdo->prepare('INSERT INTO pl_players (league_id, name) VALUES (?, ?)')->execute([$league['id'], $name]);
                    pl_redirect($self, '選手を追加しました。');
                }
                $pdo->prepare('UPDATE pl_players SET name = ? WHERE id = ? AND league_id = ?')->execute([$name, $player_id, $league['id']]);
                pl_redirect($self, '名前を変更しました。');
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') throw $e;
                $errors[] = "「{$name}」はすでに登録されています。";
            }
        }
    } elseif ($action === 'delete_player') {
        $stmt = $pdo->prepare('DELETE FROM pl_players WHERE id = ? AND league_id = ? AND NOT EXISTS (SELECT 1 FROM pl_game_scores WHERE player_id = ?)');
        $stmt->execute([$player_id, $league['id'], $player_id]);
        if ($stmt->rowCount()) pl_redirect($self, '選手を削除しました。');
        $errors[] = '試合の記録がある選手は削除できません。';
    } elseif ($action === 'delete_league') {
        check_permission('manage_system');
        pl_delete_league($pdo, $league['id']);
        pl_redirect('leagues.php', "「{$league['name']}」を削除しました。");
    }
}

$page_title = $league['name'] . ' 設定';
include 'includes/league_header.php';
pl_render_errors($errors);
?>
            <h2>リーグ名とルール</h2>
            <form method="post">
                <?php echo pl_csrf_field(); ?>
                <input type="hidden" name="action" value="save">
                <div class="form-group">
                    <label for="name">リーグ名</label>
                    <input type="text" id="name" name="name" maxlength="<?php echo PL_NAME_MAX; ?>" value="<?php echo h($form['name']); ?>" required>
                </div>
                <?php pl_render_rule_fields($form); ?>
                <p class="pl-note">ルールを変えると、記録済みの試合も新しいルールで計算し直されます。</p>
                <button type="submit" class="submit-btn">設定を保存する</button>
            </form>

            <h2>選手</h2>
            <?php foreach (pl_fetch_players($pdo, $league['id']) as $player): ?>
                <form method="post" class="pl-player">
                    <?php echo pl_csrf_field(); ?>
                    <input type="hidden" name="player_id" value="<?php echo (int)$player['id']; ?>">
                    <input type="text" name="name" maxlength="<?php echo PL_NAME_MAX; ?>" value="<?php echo h($player['name']); ?>" aria-label="選手名" required>
                    <span class="pl-note"><?php echo (int)$player['games']; ?>試合</span>
                    <button type="submit" name="action" value="rename_player" class="pl-button">名前を変更</button>
                    <?php if (!$player['games']): ?><button type="submit" name="action" value="delete_player" class="pl-button pl-danger">削除</button><?php endif; ?>
                </form>
            <?php endforeach; ?>
            <form method="post" class="pl-player">
                <?php echo pl_csrf_field(); ?>
                <input type="text" name="name" maxlength="<?php echo PL_NAME_MAX; ?>" placeholder="新しい選手の名前" aria-label="新しい選手の名前" required>
                <button type="submit" name="action" value="add_player" class="pl-button">選手を追加</button>
            </form>

            <?php if ($can_delete): ?>
                <h2>リーグの削除</h2>
                <form method="post" class="pl-center" onsubmit="return confirm('このリーグの選手と試合をすべて削除しますか？元に戻せません。');">
                    <?php echo pl_csrf_field(); ?>
                    <input type="hidden" name="action" value="delete_league">
                    <button type="submit" class="pl-button pl-danger">このリーグを削除する</button>
                </form>
            <?php endif; ?>
<?php include 'includes/league_footer.php'; ?>
