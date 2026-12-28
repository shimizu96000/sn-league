<?php
// SNリーグの成績入力で使う共通処理

/** 送信された4人分の成績を検証する。@return array|null 不正なら null */
function parse_score_input($input) {
    if (!is_array($input) || count($input) !== 4) return null;
    $players = [];
    foreach ($input as $p) {
        $name = is_array($p) && is_string($p['name'] ?? null) ? trim($p['name']) : '';
        $score = filter_var(is_array($p) ? ($p['score'] ?? null) : null, FILTER_VALIDATE_INT);
        if ($name === '' || $score === false) return null;
        $players[] = ['name' => $name, 'score' => $score];
    }
    // 4人とも別人で、合計が100,000点（入力値1000）であること
    if (count(array_unique(array_column($players, 'name'))) !== 4) return null;
    if (array_sum(array_column($players, 'score')) !== 1000) return null;
    return $players;
}

/** 同じ4人の公式戦がまだ無ければ公式戦（リーグルール1） */
function is_official_match(PDO $pdo, array $names) {
    $stmt = $pdo->prepare(
        "SELECT game_date FROM results
         WHERE game_type = 'official' AND player_name IN (?, ?, ?, ?)
         GROUP BY game_date
         HAVING COUNT(DISTINCT player_name) = 4
         LIMIT 1"
    );
    $stmt->execute(array_values($names));
    return $stmt->fetch() === false;
}
