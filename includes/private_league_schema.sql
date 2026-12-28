-- 個別リーグ用テーブル（SNリーグの results テーブルとは独立）
-- 初回アクセス時に自動作成されます。DBユーザーに CREATE 権限が無い場合は手動で実行してください。
CREATE TABLE IF NOT EXISTS pl_leagues (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL,
  member_count TINYINT NOT NULL DEFAULT 4 COMMENT '参加人数',
  start_points INT NOT NULL DEFAULT 25000 COMMENT '持ち点',
  return_points INT NOT NULL DEFAULT 25000 COMMENT '返し点',
  uma1 DECIMAL(5,1) NOT NULL DEFAULT 20.0,
  uma2 DECIMAL(5,1) NOT NULL DEFAULT 10.0,
  uma3 DECIMAL(5,1) NOT NULL DEFAULT -10.0,
  uma4 DECIMAL(5,1) NOT NULL DEFAULT -20.0,
  oka TINYINT NOT NULL DEFAULT 0 COMMENT '1=(返し点-持ち点)x4 を1位に加算',
  tie_rule VARCHAR(10) NOT NULL DEFAULT 'seat' COMMENT 'seat=起家に近い方が上位 / split=順位点を分ける',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pl_players (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  league_id INT NOT NULL,
  name VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  UNIQUE KEY uq_pl_players (league_id, name),
  FOREIGN KEY (league_id) REFERENCES pl_leagues (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pl_games (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  league_id INT NOT NULL,
  played_on DATE NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pl_games (league_id, played_on),
  FOREIGN KEY (league_id) REFERENCES pl_leagues (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pl_game_scores (
  game_id INT NOT NULL,
  seat TINYINT NOT NULL COMMENT '同点がある試合は席 (0=起家)、それ以外は入力順',
  player_id INT NOT NULL,
  score INT NOT NULL COMMENT '素点',
  PRIMARY KEY (game_id, seat),
  UNIQUE KEY uq_pl_game_scores (game_id, player_id),
  FOREIGN KEY (game_id) REFERENCES pl_games (id) ON DELETE CASCADE,
  FOREIGN KEY (player_id) REFERENCES pl_players (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
