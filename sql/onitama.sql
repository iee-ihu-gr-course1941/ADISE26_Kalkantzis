-- Tables of the Onitama API. Importing this file deletes any existing games.

DROP TABLE IF EXISTS game_card;
DROP TABLE IF EXISTS card_move;
DROP TABLE IF EXISTS card;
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

-- The 16 cards. If the stamp of the side card is R, Red plays first, otherwise Blue.
CREATE TABLE card (
    card_name varchar(10) NOT NULL,
    stamp enum('R','B') NOT NULL,
    PRIMARY KEY (card_name)
);

-- The moves of each card, as seen by the player who holds it:
-- dx > 0 is to the right, dy > 0 is forward. For Blue both signs change.
CREATE TABLE card_move (
    card_name varchar(10) NOT NULL,
    dx tinyint NOT NULL,
    dy tinyint NOT NULL,
    PRIMARY KEY (card_name, dx, dy),
    FOREIGN KEY (card_name) REFERENCES card (card_name)
);

-- Five rows per game: two cards for each player and one at the side.
CREATE TABLE game_card (
    game_id int NOT NULL,
    card_name varchar(10) NOT NULL,
    holder enum('R','B','side') NOT NULL,
    PRIMARY KEY (game_id, card_name),
    FOREIGN KEY (game_id) REFERENCES game (game_id),
    FOREIGN KEY (card_name) REFERENCES card (card_name)
);

INSERT INTO card (card_name, stamp) VALUES
('Tiger', 'B'), ('Dragon', 'R'), ('Frog', 'R'), ('Rabbit', 'B'),
('Crab', 'B'), ('Elephant', 'R'), ('Goose', 'B'), ('Rooster', 'R'),
('Monkey', 'B'), ('Mantis', 'R'), ('Horse', 'R'), ('Ox', 'B'),
('Crane', 'B'), ('Boar', 'R'), ('Eel', 'B'), ('Cobra', 'R');

INSERT INTO card_move (card_name, dx, dy) VALUES
('Tiger', 0, 2), ('Tiger', 0, -1),
('Dragon', -2, 1), ('Dragon', 2, 1), ('Dragon', -1, -1), ('Dragon', 1, -1),
('Frog', -2, 0), ('Frog', -1, 1), ('Frog', 1, -1),
('Rabbit', 2, 0), ('Rabbit', 1, 1), ('Rabbit', -1, -1),
('Crab', 0, 1), ('Crab', -2, 0), ('Crab', 2, 0),
('Elephant', -1, 1), ('Elephant', 1, 1), ('Elephant', -1, 0), ('Elephant', 1, 0),
('Goose', -1, 1), ('Goose', -1, 0), ('Goose', 1, 0), ('Goose', 1, -1),
('Rooster', 1, 1), ('Rooster', -1, 0), ('Rooster', 1, 0), ('Rooster', -1, -1),
('Monkey', -1, 1), ('Monkey', 1, 1), ('Monkey', -1, -1), ('Monkey', 1, -1),
('Mantis', -1, 1), ('Mantis', 1, 1), ('Mantis', 0, -1),
('Horse', 0, 1), ('Horse', -1, 0), ('Horse', 0, -1),
('Ox', 0, 1), ('Ox', 1, 0), ('Ox', 0, -1),
('Crane', 0, 1), ('Crane', -1, -1), ('Crane', 1, -1),
('Boar', 0, 1), ('Boar', -1, 0), ('Boar', 1, 0),
('Eel', -1, 1), ('Eel', -1, -1), ('Eel', 1, 0),
('Cobra', 1, 1), ('Cobra', 1, -1), ('Cobra', -1, 0);
