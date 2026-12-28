<?php
// 個別リーグの成績入力（?league=リーグID）と修正・削除（?game=試合ID）
require_once 'includes/init.php';
check_permission('submit_scores');
require_once 'db_connect.php';
require_once 'includes/private_league.php';
pl_ensure_tables($pdo);

$game_id = null;
$form = ['played_on' => date('Y-m-d'), 'name' => ['', '', '', ''], 'score' => ['', '', '', ''], 'seat' => ['', '', '', '']];

if (isset($_GET['game'])) {
    $stmt = $pdo->prepare(
        'SELECT g.id, g.league_id, g.played_on, p.name, s.score
         FROM pl_games g JOIN pl_game_scores s ON s.game_id = g.id JOIN pl_players p ON p.id = s.player_id
         WHERE g.id = ? ORDER BY s.seat'
    );
    $stmt->execute([(int)$_GET['game']]);
    $rows = $stmt->fetchAll();
    if (!$rows) pl_not_found('試合が見つかりません。');
    $game_id = (int)$rows[0]['id'];
    $league = pl_require_league($pdo, $rows[0]['league_id']);
    $form = [
        'played_on' => $rows[0]['played_on'],
        'name' => array_column($rows, 'name'),
        'score' => array_map(fn($s) => $s / 100, array_column($rows, 'score')),
        // 席を選んで記録したのは同点の試合だけ
        'seat' => pl_has_tie(array_column($rows, 'score')) ? [0, 1, 2, 3] : ['', '', '', ''],
    ];
} else {
    $league = pl_require_league($pdo, $_GET['league'] ?? 0);
}

$players = pl_fetch_players($pdo, $league['id']);
$registered = array_column($players, 'name', 'id');
ksort($registered); // 登録した順
$registered = array_values($registered);
// 4人のリーグで全員登録済みなら、名前は毎回同じなので入力を省く
$fixed_names = $league['member_count'] === 4 && count($registered) === 4;
if ($game_id === null && $league['member_count'] === 4) {
    $form['name'] = array_slice(array_pad($registered, 4, ''), 0, 4);
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pl_check_csrf();
    $league_url = 'league.php?id=' . $league['id'];
    if ($game_id !== null && ($_POST['action'] ?? '') === 'delete') {
        $pdo->prepare('DELETE FROM pl_games WHERE id = ?')->execute([$game_id]);
        pl_redirect($league_url, '試合を削除しました。');
    }
    [$date, $names, $scores, $errors] = pl_validate_game($_POST, $league, $registered);
    if (!$errors) {
        pl_save_game($pdo, $league['id'], $date, $names, $scores, $game_id);
        pl_redirect($league_url, $game_id === null ? '成績を記録しました。' : '試合を修正しました。');
    }
    // 入力内容を残して再表示
    $text = fn($v) => is_string($v) ? $v : '';
    $form['played_on'] = $text($_POST['played_on'] ?? '');
    for ($i = 0; $i < 4; $i++) {
        $form['name'][$i] = $text($_POST['name'][$i] ?? '');
        $form['score'][$i] = $text($_POST['score'][$i] ?? '');
        $form['seat'][$i] = $text($_POST['seat'][$i] ?? '');
    }
}

$page_title = $league['name'] . ($game_id === null ? ' 成績入力' : ' 試合の修正');
include 'includes/league_header.php';
?>
            <p class="pl-center pl-note"><?php echo h(pl_rule_summary($league)); ?></p>
            <?php pl_render_errors($errors); ?>
            <form method="post" id="pl-game-form">
                <?php echo pl_csrf_field(); ?>
                <div class="form-group">
                    <label for="played_on">日付</label>
                    <input type="date" id="played_on" name="played_on" value="<?php echo h($form['played_on']); ?>" required>
                </div>
                <p class="pl-note"><?php if ($fixed_names): ?>名前を変えるときは<a href="league_settings.php?id=<?php echo $league['id']; ?>">設定</a>から変更してください。<?php else: ?>名前は自由に入力できます。初めての名前は、このリーグの選手として登録されます（<?php echo count($registered); ?>/<?php echo $league['member_count']; ?>人登録済み）。<?php endif; ?>点数は下2桁の00を省いて入力してください（例: 36,400点 → 364）。</p>
                <datalist id="pl-names">
                    <?php foreach ($registered as $name): ?><option value="<?php echo h($name); ?>"><?php endforeach; ?>
                </datalist>
                <?php for ($i = 0; $i < 4; $i++): $who = $fixed_names ? $form['name'][$i] : ($i + 1) . '人目'; ?>
                    <div class="pl-seat">
                        <?php if ($fixed_names): ?>
                        <strong class="pl-fixed"><?php echo h($form['name'][$i]); ?></strong>
                        <input type="hidden" name="name[<?php echo $i; ?>]" value="<?php echo h($form['name'][$i]); ?>">
                        <?php else: ?>
                        <input type="text" name="name[<?php echo $i; ?>]" list="pl-names" maxlength="<?php echo PL_NAME_MAX; ?>" autocomplete="off" placeholder="名前" aria-label="<?php echo $who; ?>の名前" value="<?php echo h($form['name'][$i]); ?>" required>
                        <?php endif; ?>
                        <input type="number" name="score[<?php echo $i; ?>]" class="pl-score" step="1" min="-9999" max="9999" placeholder="点数" aria-label="<?php echo h($who); ?>の点数（100点単位）" value="<?php echo h($form['score'][$i]); ?>" required>
                        <span>00</span>
                        <select name="seat[<?php echo $i; ?>]" class="pl-seat-select" aria-label="<?php echo h($who); ?>の席">
                            <option value="">席を選ぶ</option>
                            <?php foreach (PL_SEATS as $n => $seat): ?><option value="<?php echo $n; ?>" <?php if ((string)$form['seat'][$i] === (string)$n) echo 'selected'; ?>><?php echo $seat; ?></option><?php endforeach; ?>
                        </select>
                    </div>
                <?php endfor; ?>
                <p id="pl-total" class="pl-center" aria-live="polite"></p>
                <p id="pl-tie" class="pl-center pl-warn" aria-live="polite"></p>
                <button type="submit" class="submit-btn"><?php echo $game_id === null ? 'この内容で記録する' : 'この内容に修正する'; ?></button>
            </form>
            <?php if ($game_id !== null): ?>
                <form method="post" class="pl-center" style="margin-top:24px" onsubmit="return confirm('この試合を削除しますか？元に戻せません。');">
                    <?php echo pl_csrf_field(); ?>
                    <input type="hidden" name="action" value="delete">
                    <button type="submit" class="pl-button pl-danger">この試合を削除する</button>
                </form>
            <?php endif; ?>
            <script>
            (function () {
                const target = <?php echo $league['start_points'] * 4 / 100; ?>;
                const inputs = Array.from(document.querySelectorAll('.pl-score'));
                const seats = Array.from(document.querySelectorAll('.pl-seat-select'));
                const total = document.getElementById('pl-total');
                const tie = document.getElementById('pl-tie');
                const sum = () => inputs.reduce((acc, input) => acc + (parseInt(input.value, 10) || 0), 0);
                function update() {
                    const filled = inputs.every(input => input.value !== '');
                    const diff = target - sum();
                    total.textContent = '合計 ' + (sum() * 100).toLocaleString() + '点 / ' + (target * 100).toLocaleString() + '点'
                        + (filled && diff !== 0 ? '（差 ' + (diff * 100).toLocaleString() + '点）' : '');
                    total.classList.toggle('pl-warn', filled && diff !== 0);

                    // 4人の点数がそろって同点があるときだけ、席を選んでもらう
                    const tied = filled && diff === 0 && new Set(inputs.map(input => parseInt(input.value, 10))).size < 4;
                    seats.forEach(select => {
                        select.hidden = select.disabled = !tied;
                        select.required = tied;
                    });
                    const picked = seats.map(select => select.value).filter(value => value !== '');
                    const duplicated = new Set(picked).size < picked.length;
                    tie.textContent = !tied ? '' : duplicated ? '同じ席が重なっています。' : '同点があります。4人の席を選んでください。';
                    seats[0].setCustomValidity(tied && duplicated ? '同じ席が重なっています。' : '');
                }
                seats.forEach(select => select.addEventListener('change', () => {
                    // 3人分選んだら残り1人を自動で入れる
                    const empty = seats.filter(s => s.value === '');
                    const rest = ['0', '1', '2', '3'].filter(value => !seats.some(s => s.value === value));
                    if (empty.length === 1 && rest.length === 1) empty[0].value = rest[0];
                    update();
                }));
                // 3人分入れたら残り1人を自動計算
                inputs.forEach(input => {
                    input.addEventListener('input', update);
                    input.addEventListener('change', () => {
                        const empty = inputs.filter(i => i.value === '');
                        if (empty.length === 1 && empty[0] !== input) empty[0].value = target - sum();
                        update();
                    });
                });
                update();
            })();
            </script>
<?php include 'includes/league_footer.php'; ?>
