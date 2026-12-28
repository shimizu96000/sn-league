<?php
// 個別リーグの共通処理。
// 素点だけを保存し、ポイントは表示のたびにリーグの現在のルールから計算する。

const PL_DEFAULT_RULES = [
    'member_count' => 4,
    'start_points' => 25000,
    'return_points' => 25000,
    'uma1' => 20.0,
    'uma2' => 10.0,
    'uma3' => -10.0,
    'uma4' => -20.0,
    'oka' => 0,
    'tie_rule' => 'seat',
];

const PL_NAME_MAX = 50;
const PL_MEMBERS_MAX = 20;
const PL_SEATS = ['起家', '南家', '西家', '北家'];

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// ---------- 計算 ----------

/** 1位に加算されるオカ（ポイント） */
function pl_oka_points(array $league) {
    return $league['oka'] ? ($league['return_points'] - $league['start_points']) * 4 / 1000 : 0.0;
}

/**
 * 1試合分の順位とポイントを計算する。
 * @param array $scores 素点 4人分。同点がある試合では席順（起家から）に並んでいること
 * @return array 入力順の [['rank' => int, 'point' => float], ...]
 */
function pl_calculate(array $scores, array $league) {
    $scores = array_values($scores);
    $order = array_keys($scores);
    // 同点は起家に近い順
    usort($order, fn($a, $b) => ($scores[$b] <=> $scores[$a]) ?: ($a <=> $b));

    $bonus = [(float)$league['uma1'], (float)$league['uma2'], (float)$league['uma3'], (float)$league['uma4']];
    $bonus[0] += pl_oka_points($league);

    $results = [];
    for ($pos = 0; $pos < 4; $pos = $end) {
        $end = $pos + 1;
        if ($league['tie_rule'] === 'split') {
            while ($end < 4 && $scores[$order[$end]] === $scores[$order[$pos]]) $end++;
        }
        $share = array_sum(array_slice($bonus, $pos, $end - $pos)) / ($end - $pos);
        for ($i = $pos; $i < $end; $i++) {
            $seat = $order[$i];
            $results[$seat] = [
                'rank' => $pos + 1,
                'point' => ($scores[$seat] - $league['return_points']) / 1000 + $share,
            ];
        }
    }
    ksort($results);
    return $results;
}

/** 累計成績。合計ポイントの高い順 */
function pl_standings(array $games) {
    $table = [];
    foreach ($games as $game) {
        foreach ($game['players'] as $p) {
            $row = $table[$p['player_id']] ?? [
                'name' => $p['name'], 'games' => 0, 'points' => 0.0, 'rank_sum' => 0,
                'ranks' => [1 => 0, 2 => 0, 3 => 0, 4 => 0], 'best' => PHP_INT_MIN,
            ];
            $row['games']++;
            $row['points'] += $p['point'];
            $row['rank_sum'] += $p['rank'];
            $row['ranks'][$p['rank']]++;
            $row['best'] = max($row['best'], $p['score']);
            $table[$p['player_id']] = $row;
        }
    }
    $table = array_values($table);
    usort($table, fn($a, $b) => round($b['points'], 1) <=> round($a['points'], 1));
    // 合計が同じなら同順位
    foreach ($table as $i => &$row) {
        $tied = $i > 0 && round($table[$i - 1]['points'], 1) === round($row['points'], 1);
        $row['place'] = $tied ? $table[$i - 1]['place'] : $i + 1;
    }
    unset($row);
    return $table;
}

// ---------- 表示 ----------

function pl_format_point($point) {
    $rounded = round($point, 1);
    return $rounded == 0 ? '0.0' : sprintf('%+.1f', $rounded);
}

function pl_point_class($point) {
    return round($point, 1) < 0 ? 'negative' : 'positive';
}

function pl_rule_summary(array $league) {
    $uma = array_map(fn($k) => sprintf('%+g', $league[$k]), ['uma1', 'uma2', 'uma3', 'uma4']);
    $oka = pl_oka_points($league);
    return sprintf(
        '参加%d人／%s点持ち %s点返し／ウマ %s／オカ%s／同点は%s',
        $league['member_count'],
        number_format($league['start_points']),
        number_format($league['return_points']),
        implode('・', $uma),
        $oka ? sprintf(' %+g', $oka) : 'なし',
        $league['tie_rule'] === 'split' ? '順位点を分ける' : '起家に近い方が上位'
    );
}

// ---------- 入力チェック ----------

/** 前後の空白（全角含む）を除いた名前。不正なら null */
function pl_clean_name($value) {
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) return null;
    $name = preg_replace('/^[\s\x{3000}]+|[\s\x{3000}]+$/u', '', $value);
    return ($name === '' || mb_strlen($name) > PL_NAME_MAX) ? null : $name;
}

/** ルール入力を検証する。@return array [ルール, エラーメッセージの配列] */
function pl_validate_rules(array $input) {
    $errors = [];
    $rules = [];
    $members = filter_var($input['member_count'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 4, 'max_range' => PL_MEMBERS_MAX]]);
    if ($members === false) {
        $errors[] = '参加人数は4〜' . PL_MEMBERS_MAX . '人から選んでください。';
        $members = PL_DEFAULT_RULES['member_count'];
    }
    $rules['member_count'] = $members;
    foreach (['start_points' => '持ち点', 'return_points' => '返し点'] as $key => $label) {
        $value = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 100, 'max_range' => 200000]]);
        if ($value === false || $value % 100 !== 0) {
            $errors[] = "{$label}は100点単位（100〜200,000）で入力してください。";
            $value = PL_DEFAULT_RULES[$key];
        }
        $rules[$key] = $value;
    }
    foreach ([1, 2, 3, 4] as $rank) {
        $value = filter_var($input["uma$rank"] ?? null, FILTER_VALIDATE_FLOAT);
        if ($value === false || abs($value) > 999) {
            $errors[] = "{$rank}位のウマは-999〜999の数値で入力してください。";
            $value = PL_DEFAULT_RULES["uma$rank"];
        }
        $rules["uma$rank"] = round($value, 1);
    }
    $rules['oka'] = empty($input['oka']) ? 0 : 1;
    $rules['tie_rule'] = ($input['tie_rule'] ?? '') === 'split' ? 'split' : 'seat';
    return [$rules, $errors];
}

/** 4人の素点に同点があるか */
function pl_has_tie(array $scores) {
    return count(array_unique($scores)) < count($scores);
}

/**
 * 試合入力を検証する。同点がある場合だけ席の選択を必須とし、名前と素点を席順に並べ替えて返す。
 * @param array $registered 登録済みの選手名
 * @return array [日付, 名前4件, 素点4件, エラーメッセージの配列]
 */
function pl_validate_game(array $input, array $league, array $registered) {
    $errors = [];
    $date = is_string($input['played_on'] ?? null) ? $input['played_on'] : '';
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$parsed || $parsed->format('Y-m-d') !== $date) $errors[] = '日付を正しく入力してください。';

    $names = $scores = [];
    for ($i = 0; $i < 4; $i++) {
        $names[$i] = pl_clean_name($input['name'][$i] ?? null);
        $score = filter_var($input['score'][$i] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => -9999, 'max_range' => 9999]]);
        $scores[$i] = $score === false ? null : $score * 100;
    }
    if (in_array(null, $names, true)) {
        $errors[] = '4人全員の名前を' . PL_NAME_MAX . '文字以内で入力してください。';
    } elseif (count(array_unique($names)) < 4) {
        $errors[] = '同じ名前が重複しています。';
    } else {
        $new = array_diff($names, $registered);
        if ($new && count($registered) + count($new) > $league['member_count']) {
            $errors[] = sprintf(
                'このリーグの参加人数は%d人です。登録されていない名前: %s。登録済みの名前を入力するか、設定で参加人数を増やしてください。',
                $league['member_count'], implode('、', $new)
            );
        }
    }
    $expected = $league['start_points'] * 4;
    if (in_array(null, $scores, true)) {
        $errors[] = '4人全員の点数を整数で入力してください。';
    } elseif (array_sum($scores) !== $expected) {
        $errors[] = sprintf('点数の合計が%s点になっていません（現在 %s点）。', number_format($expected), number_format(array_sum($scores)));
    } elseif (pl_has_tie($scores)) {
        $seats = [];
        for ($i = 0; $i < 4; $i++) {
            $seats[$i] = filter_var($input['seat'][$i] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 3]]);
        }
        if (in_array(false, $seats, true) || count(array_unique($seats)) < 4) {
            $errors[] = '同点があります。4人の席（起家・南家・西家・北家）を重ならないように選んでください。';
        } else {
            array_multisort($seats, $names, $scores);
        }
    }
    return [$date, $names, $scores, $errors];
}

// ---------- データベース ----------

/** テーブルが無ければ作成し、参加人数の列が無い古いテーブルには列を足す */
function pl_ensure_tables(PDO $pdo) {
    try {
        // 最初と最後に作るテーブルと、後から足した列があれば準備済み
        $pdo->query('SELECT l.member_count, s.seat FROM pl_leagues l, pl_game_scores s LIMIT 1')->fetchAll();
        return;
    } catch (PDOException $e) {
        $missing = $e->getCode();
        if ($missing !== '42S02' && $missing !== '42S22') throw $e;
    }
    try {
        if ($missing === '42S22') {
            $pdo->exec("ALTER TABLE pl_leagues ADD COLUMN member_count TINYINT NOT NULL DEFAULT 4 COMMENT '参加人数' AFTER name");
            return;
        }
        $sql = preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/private_league_schema.sql'));
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            $pdo->exec($statement);
        }
    } catch (PDOException $e) {
        error_log('[private_league] table creation failed: ' . $e->getMessage());
        http_response_code(500);
        exit('個別リーグ用のテーブルを作成できませんでした。管理者は includes/private_league_schema.sql をデータベースで実行してください。');
    }
}

function pl_cast_league(array $row) {
    foreach (['id', 'member_count', 'start_points', 'return_points', 'oka'] as $key) $row[$key] = (int)$row[$key];
    foreach (['uma1', 'uma2', 'uma3', 'uma4'] as $key) $row[$key] = (float)$row[$key];
    return $row;
}

/** リーグを取得する。無ければ 404 で終了 */
function pl_require_league(PDO $pdo, $id) {
    $stmt = $pdo->prepare('SELECT * FROM pl_leagues WHERE id = ?');
    $stmt->execute([(int)$id]);
    $row = $stmt->fetch();
    if (!$row) pl_not_found('リーグが見つかりません。');
    return pl_cast_league($row);
}

function pl_not_found($message) {
    http_response_code(404);
    $page_title = 'エラー';
    include __DIR__ . '/league_header.php';
    echo '<p class="status-message error">' . h($message) . '</p>';
    echo '<p class="pl-center"><a href="leagues.php">個別リーグ一覧へ</a></p>';
    include __DIR__ . '/league_footer.php';
    exit();
}

function pl_save_league(PDO $pdo, $name, array $rules, $id = null) {
    $columns = ['name' => $name] + $rules;
    if ($id === null) {
        $sql = 'INSERT INTO pl_leagues (' . implode(', ', array_keys($columns)) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $pdo->prepare($sql)->execute(array_values($columns));
        return (int)$pdo->lastInsertId();
    }
    $sql = 'UPDATE pl_leagues SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($columns))) . ' WHERE id = ?';
    $pdo->prepare($sql)->execute([...array_values($columns), $id]);
    return $id;
}

/** 全試合を古い順で返す。各試合の players は入力順で、順位・ポイント計算済み */
function pl_fetch_games(PDO $pdo, array $league) {
    $stmt = $pdo->prepare(
        'SELECT g.id, g.played_on, s.player_id, p.name, s.score
         FROM pl_games g
         JOIN pl_game_scores s ON s.game_id = g.id
         JOIN pl_players p ON p.id = s.player_id
         WHERE g.league_id = ?
         ORDER BY g.played_on, g.id, s.seat'
    );
    $stmt->execute([$league['id']]);
    $games = [];
    foreach ($stmt as $row) {
        $games[$row['id']] ??= ['id' => (int)$row['id'], 'played_on' => $row['played_on'], 'players' => []];
        $games[$row['id']]['players'][] = [
            'player_id' => (int)$row['player_id'], 'name' => $row['name'], 'score' => (int)$row['score'],
        ];
    }
    foreach ($games as &$game) {
        $results = pl_calculate(array_column($game['players'], 'score'), $league);
        foreach ($game['players'] as $seat => &$player) $player += $results[$seat];
        unset($player);
    }
    unset($game);
    return array_values($games);
}

function pl_fetch_players(PDO $pdo, $league_id) {
    $stmt = $pdo->prepare(
        'SELECT p.id, p.name, COUNT(s.game_id) AS games
         FROM pl_players p LEFT JOIN pl_game_scores s ON s.player_id = p.id
         WHERE p.league_id = ? GROUP BY p.id, p.name ORDER BY p.name'
    );
    $stmt->execute([$league_id]);
    return $stmt->fetchAll();
}

/** 試合を保存する。リーグに居ない名前は選手として自動登録する */
function pl_save_game(PDO $pdo, $league_id, $date, array $names, array $scores, $game_id = null) {
    $pdo->beginTransaction();
    try {
        if ($game_id === null) {
            $pdo->prepare('INSERT INTO pl_games (league_id, played_on) VALUES (?, ?)')->execute([$league_id, $date]);
            $game_id = (int)$pdo->lastInsertId();
        } else {
            $pdo->prepare('UPDATE pl_games SET played_on = ? WHERE id = ?')->execute([$date, $game_id]);
            $pdo->prepare('DELETE FROM pl_game_scores WHERE game_id = ?')->execute([$game_id]);
        }
        // 登録済みなら既存の id を lastInsertId で受け取る
        $add_player = $pdo->prepare('INSERT INTO pl_players (league_id, name) VALUES (?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
        $add_score = $pdo->prepare('INSERT INTO pl_game_scores (game_id, seat, player_id, score) VALUES (?, ?, ?, ?)');
        foreach ($names as $seat => $name) {
            $add_player->execute([$league_id, $name]);
            $add_score->execute([$game_id, $seat, (int)$pdo->lastInsertId(), $scores[$seat]]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $game_id;
}

function pl_delete_league(PDO $pdo, $league_id) {
    $pdo->beginTransaction();
    try {
        // 選手は対局記録から参照されているので、試合を先に消す
        $pdo->prepare('DELETE FROM pl_games WHERE league_id = ?')->execute([$league_id]);
        $pdo->prepare('DELETE FROM pl_leagues WHERE id = ?')->execute([$league_id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// ---------- 画面共通 ----------

function pl_csrf_field() {
    $_SESSION['pl_csrf'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="' . h($_SESSION['pl_csrf']) . '">';
}

function pl_check_csrf() {
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['pl_csrf'] ?? '', $token) || $token === '') {
        http_response_code(400);
        exit('画面の有効期限が切れました。前の画面に戻り、再読み込みしてからやり直してください。');
    }
}

function pl_redirect($url, $message = null) {
    if ($message !== null) $_SESSION['pl_flash'] = $message;
    header('Location: ' . $url);
    exit();
}

function pl_render_errors(array $errors) {
    foreach ($errors as $error) echo '<p class="status-message error">' . h($error) . '</p>';
}

/** ルール入力欄（リーグ作成・設定で共用） */
function pl_render_rule_fields(array $r) { ?>
    <div class="form-group"><label for="member_count">参加人数</label>
        <select id="member_count" name="member_count">
            <?php for ($n = 4; $n <= PL_MEMBERS_MAX; $n++): ?>
            <option value="<?php echo $n; ?>" <?php if ((int)$r['member_count'] === $n) echo 'selected'; ?>><?php echo $n; ?>人<?php if ($n === 4) echo '（2試合目から名前の入力を省略）'; ?></option>
            <?php endfor; ?>
        </select></div>
    <div class="pl-fields">
        <div class="form-group"><label for="start_points">持ち点</label>
            <input type="number" id="start_points" name="start_points" step="100" min="100" max="200000" value="<?php echo h($r['start_points']); ?>" required></div>
        <div class="form-group"><label for="return_points">返し点</label>
            <input type="number" id="return_points" name="return_points" step="100" min="100" max="200000" value="<?php echo h($r['return_points']); ?>" required></div>
    </div>
    <div class="pl-fields">
        <?php foreach ([1, 2, 3, 4] as $rank): ?>
        <div class="form-group"><label for="uma<?php echo $rank; ?>"><?php echo $rank; ?>位のウマ</label>
            <input type="number" id="uma<?php echo $rank; ?>" name="uma<?php echo $rank; ?>" class="pl-uma" step="0.1" min="-999" max="999" value="<?php echo h($r["uma$rank"]); ?>" required></div>
        <?php endforeach; ?>
    </div>
    <div class="pl-fields">
        <div class="form-group"><label for="oka">オカ</label>
            <select id="oka" name="oka">
                <option value="0" <?php if (!$r['oka']) echo 'selected'; ?>>なし</option>
                <option value="1" <?php if ($r['oka']) echo 'selected'; ?>>あり（返し点と持ち点の差4人分を1位に加算）</option>
            </select></div>
        <div class="form-group"><label for="tie_rule">同点のとき</label>
            <select id="tie_rule" name="tie_rule">
                <option value="seat" <?php if ($r['tie_rule'] === 'seat') echo 'selected'; ?>>起家に近い方を上位にする</option>
                <option value="split" <?php if ($r['tie_rule'] === 'split') echo 'selected'; ?>>同順位にして順位点を分ける</option>
            </select></div>
    </div>
    <p id="pl-rule-note" class="pl-note" aria-live="polite"></p>
    <script>
    (function () {
        const el = id => document.getElementById(id);
        const num = id => parseFloat(el(id).value) || 0;
        function update() {
            const diff = (num('return_points') - num('start_points')) * 4 / 1000;
            const oka = el('oka').value === '1' ? diff : 0;
            const uma = [1, 2, 3, 4].reduce((sum, rank) => sum + num('uma' + rank), 0);
            const total = Math.round((uma + oka - diff) * 10) / 10;
            el('pl-rule-note').textContent = total === 0
                ? '1試合の4人の合計は0ポイントです。'
                : '注意: 1試合の4人の合計が ' + (total > 0 ? '+' : '') + total + ' ポイントになります。ウマとオカの設定を確認してください。';
            el('pl-rule-note').classList.toggle('pl-warn', total !== 0);
        }
        ['start_points', 'return_points', 'uma1', 'uma2', 'uma3', 'uma4', 'oka'].forEach(id => el(id).addEventListener('input', update));
        update();
    })();
    </script>
<?php }
