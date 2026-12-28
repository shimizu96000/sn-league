<?php
// 個別リーグの累計成績と対戦履歴
require_once 'includes/init.php';
check_permission('view_scores');
require_once 'db_connect.php';
require_once 'includes/private_league.php';
pl_ensure_tables($pdo);

$league = pl_require_league($pdo, $_GET['id'] ?? 0);
$can_edit = check_permission('submit_scores', false);
$games = pl_fetch_games($pdo, $league);
$standings = pl_standings($games);

$page_title = $league['name'];
include 'includes/league_header.php';
?>
            <p class="pl-center pl-note"><?php echo h(pl_rule_summary($league)); ?></p>
            <?php if ($can_edit): ?>
                <p class="pl-center"><a href="league_game.php?league=<?php echo $league['id']; ?>" class="btn">成績を入力する</a></p>
            <?php endif; ?>

            <h2>累計成績</h2>
            <?php if (!$standings): ?>
                <p class="pl-center">まだ試合が記録されていません。</p>
            <?php else: ?>
                <div class="table-container"><table>
                    <thead><tr><th>順位</th><th>名前</th><th>合計</th><th>試合数</th><th>平均順位</th><th>1位-2位-3位-4位</th><th>最高点</th></tr></thead>
                    <tbody>
                        <?php foreach ($standings as $row): ?>
                            <tr>
                                <td><?php echo $row['place']; ?>位</td>
                                <td class="pl-name"><?php echo h($row['name']); ?></td>
                                <td class="<?php echo pl_point_class($row['points']); ?>"><?php echo pl_format_point($row['points']); ?></td>
                                <td><?php echo $row['games']; ?></td>
                                <td><?php echo number_format($row['rank_sum'] / $row['games'], 2); ?></td>
                                <td><?php echo implode('-', $row['ranks']); ?></td>
                                <td><?php echo number_format($row['best']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>

                <h2>対戦履歴（<?php echo count($games); ?>試合）</h2>
                <div class="table-container"><table>
                    <thead><tr><th>日付</th><th>1位</th><th>2位</th><th>3位</th><th>4位</th><?php if ($can_edit): ?><th>修正</th><?php endif; ?></tr></thead>
                    <tbody>
                        <?php foreach (array_reverse($games) as $game): ?>
                            <?php usort($game['players'], fn($a, $b) => ($a['rank'] <=> $b['rank'])); ?>
                            <tr>
                                <td><?php echo h($game['played_on']); ?></td>
                                <?php foreach ($game['players'] as $i => $p): ?>
                                    <td class="pl-name"><?php echo h($p['name']); ?><?php if ($p['rank'] !== $i + 1) echo '（同' . $p['rank'] . '位）'; ?><br>
                                        <small><?php echo number_format($p['score']); ?>（<?php echo pl_format_point($p['point']); ?>）</small></td>
                                <?php endforeach; ?>
                                <?php if ($can_edit): ?><td><a href="league_game.php?game=<?php echo $game['id']; ?>">修正</a></td><?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
<?php include 'includes/league_footer.php'; ?>
