-- Tables of the Onitama API. Importing this file deletes any existing games.

DROP TABLE IF EXISTS board;
DROP TABLE IF EXISTS player;
DROP TABLE IF EXISTS game;
DROP TABLE IF EXISTS board_empty;

-- One row per game. p_turn is the color that plays next, result is the winner.
CREATE TABLE game (
    game_id int NOT NULL AUTO_INCREMENT,
    status enum('initialized','started','ended') NOT NULL DEFAULT 'initialized',
    p_turn enum('R','B') NULL,
    result enum('R','B') NULL,
    win_reason enum('stone','stream') NULL,
    created timestamp NOT NULL DEFAULT current_timestamp(),
    last_change timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    PRIMARY KEY (game_id)
);

-- Two rows per game, one for each color. A free seat has no username.
CREATE TABLE player (
    game_id int NOT NULL,
    color enum('R','B') NOT NULL,
    username varchar(20) NULL,
    token char(32) NULL,
    last_action timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    PRIMARY KEY (game_id, color),
    UNIQUE KEY (token),
    FOREIGN KEY (game_id) REFERENCES game (game_id)
);

-- 25 rows per game, one for each square. An empty square has no piece.
CREATE TABLE board (
    game_id int NOT NULL,
    x tinyint NOT NULL,
    y tinyint NOT NULL,
    piece_color enum('R','B') NULL,
    piece enum('M','S') NULL,
    PRIMARY KEY (game_id, x, y),
    FOREIGN KEY (game_id) REFERENCES game (game_id)
);

-- The start layout, copied into board for every new game.
CREATE TABLE board_empty (
    x tinyint NOT NULL,
    y tinyint NOT NULL,
    piece_color enum('R','B') NULL,
    piece enum('M','S') NULL,
    PRIMARY KEY (x, y)
);

-- Red starts on y = 1 and Blue on y = 5, with the masters (M) in the middle.
INSERT INTO board_empty (x, y, piece_color, piece) VALUES
(1, 1, 'R', 'S'), (2, 1, 'R', 'S'), (3, 1, 'R', 'M'), (4, 1, 'R', 'S'), (5, 1, 'R', 'S'),
(1, 2, NULL, NULL), (2, 2, NULL, NULL), (3, 2, NULL, NULL), (4, 2, NULL, NULL), (5, 2, NULL, NULL),
(1, 3, NULL, NULL), (2, 3, NULL, NULL), (3, 3, NULL, NULL), (4, 3, NULL, NULL), (5, 3, NULL, NULL),
(1, 4, NULL, NULL), (2, 4, NULL, NULL), (3, 4, NULL, NULL), (4, 4, NULL, NULL), (5, 4, NULL, NULL),
(1, 5, 'B', 'S'), (2, 5, 'B', 'S'), (3, 5, 'B', 'M'), (4, 5, 'B', 'S'), (5, 5, 'B', 'S');
