<?php
// サイトの入口: SNリーグと個別リーグの選択画面
require_once 'includes/init.php';
$page_title = 'リーグ選択';
include 'includes/league_header.php';
?>
            <div class="pl-choices">
                <a href="home.php" class="pl-choice pl-sn">
                    <img src="assets/img/snl_logo.png" alt="" height="60">
                    <strong>SNリーグ</strong>
                    <span>公式リーグの成績・選手・ルール</span>
                </a>
                <a href="leagues.php" class="pl-choice">
                    <strong>個別リーグ</strong>
                    <span>小さな集まりごとの累計成績</span>
                </a>
            </div>
<?php include 'includes/league_footer.php'; ?>
