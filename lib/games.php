<?php
// Returns the trimmed username of the request, or null if it is not valid.
// Characters of 4 bytes (most emojis) are refused, because utf8 cannot store them.
function read_username(array $input): ?string {
    $username = is_string($input['username'] ?? null) ? trim($input['username']) : '';
    if (preg_match('/^[^\x{10000}-\x{10FFFF}]{1,20}$/uD', $username) !== 1) {
        return null;
    }
    return $username;
}

// Creates a game: the seat of the creator, the start board and five random cards.
function create_game(array $input): void {
    global $mysqli;

    $username = read_username($input);
    if ($username === null) {
        print_error(400, 'Enter a username of 1 to 20 characters. Most emojis are not supported.');
        return;
    }
    $color = $input['color'] ?? null;
    if ($color !== 'R' && $color !== 'B') {
        print_error(400, "Enter a color: 'R' or 'B'.");
        return;
    }
    $token = bin2hex(random_bytes(16));

    // Everything is saved together, or nothing if a query fails.
    try {
        $result = $mysqli->query('SELECT card_name FROM card ORDER BY RAND() LIMIT 5');
        $cards = $result->fetch_all(MYSQLI_ASSOC);
        if (count($cards) !== 5) {
            print_error(500, 'The cards are missing from the database. Import sql/onitama.sql.');
            return;
        }

        $mysqli->begin_transaction();
        $mysqli->query('INSERT INTO game () VALUES ()');
        $game_id = $mysqli->insert_id;
        add_seats($game_id, $color, $username, $token);
        add_board($game_id);
        deal_cards($game_id, $cards);
        $mysqli->commit();
    } catch (mysqli_sql_exception $error) {
        $mysqli->rollback();
        error_log('Creating a game failed: ' . $error->getMessage());
        print_error(500, 'The game could not be created.');
        return;
    }

    header('Location: ' . $_SERVER['SCRIPT_NAME'] . '/v1/games/' . $game_id);
    print_json(201, ['game_id' => $game_id, 'color' => $color, 'token' => $token]);
}

// Adds the two seats of a new game: the creator's and a free one.
function add_seats(int $game_id, string $color, string $username, string $token): void {
    global $mysqli;

    $free_color = $color === 'R' ? 'B' : 'R';
    $statement = $mysqli->prepare(
        'INSERT INTO player (game_id, color, username, token, last_action)
         VALUES (?, ?, ?, ?, NOW()), (?, ?, NULL, NULL, NULL)'
    );
    $statement->bind_param('isssis', $game_id, $color, $username, $token, $game_id, $free_color);
    $statement->execute();
}

// Copies the start layout into the board of a new game.
function add_board(int $game_id): void {
    global $mysqli;

    $statement = $mysqli->prepare(
        'INSERT INTO board (game_id, x, y, piece_color, piece)
         SELECT ?, x, y, piece_color, piece FROM board_empty'
    );
    $statement->bind_param('i', $game_id);
    $statement->execute();
}

// Deals the five cards: two to Red, two to Blue and one at the side.
function deal_cards(int $game_id, array $cards): void {
    global $mysqli;

    $holders = ['R', 'R', 'B', 'B', 'side'];
    $statement = $mysqli->prepare('INSERT INTO game_card (game_id, card_name, holder) VALUES (?, ?, ?)');
    for ($i = 0; $i < 5; $i++) {
        $statement->bind_param('iss', $game_id, $cards[$i]['card_name'], $holders[$i]);
        $statement->execute();
    }
}

// Sends all the games with their status and players, newest first.
function list_games(): void {
    global $mysqli;

    try {
        $statement = $mysqli->prepare("SELECT game.game_id, status, red.username AS red_username, blue.username AS blue_username
            FROM game
            JOIN player AS blue ON blue.game_id = game.game_id AND blue.color = 'B'
            JOIN player AS red ON red.game_id = game.game_id AND red.color = 'R'
            ORDER BY game.game_id DESC");
        $statement->execute();
        $games = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (mysqli_sql_exception $error) {
        error_log('Reading the games failed: ' . $error->getMessage());
        print_error(500, 'The games could not be read.');
        return;
    }
    print_json(200, $games);
}

// Sends the full state of a game.
function show_game(int $game_id): void {
    global $mysqli;

    // In one transaction, so a move made at the same moment is seen whole or not at all.
    try {
        $mysqli->begin_transaction();
        $state = read_game_state($game_id);
        $mysqli->commit();
    } catch (mysqli_sql_exception $error) {
        $mysqli->rollback();
        error_log('Reading a game failed: ' . $error->getMessage());
        print_error(500, 'The game could not be read.');
        return;
    }

    if ($state === null) {
        print_error(404, 'Game ' . $game_id . ' does not exist.');
        return;
    }
    print_json(200, $state);
}

// Returns the state of a game (status, players, cards, board), or null if it does not exist.
// The tokens are secret, so they are not included.
function read_game_state(int $game_id): ?array {
    $games = read_rows('SELECT game_id, status, p_turn, result, win_reason FROM game WHERE game_id = ?', $game_id);
    if (count($games) === 0) {
        return null;
    }
    $state = $games[0];
    $state['players'] = read_rows('SELECT color, username FROM player WHERE game_id = ? ORDER BY color', $game_id);
    $state['cards'] = read_cards($game_id);
    $state['board'] = read_rows('SELECT x, y, piece_color, piece FROM board WHERE game_id = ? ORDER BY y, x', $game_id);
    return $state;
}

// Returns the five cards of a game, each with its holder, stamp and moves.
function read_cards(int $game_id): array {
    $cards = read_rows(
        'SELECT card_name, holder, stamp FROM game_card JOIN card USING (card_name)
         WHERE game_id = ? ORDER BY holder, card_name',
        $game_id
    );
    $moves = read_rows(
        'SELECT card_name, dx, dy FROM game_card JOIN card_move USING (card_name)
         WHERE game_id = ? ORDER BY dy DESC, dx',
        $game_id
    );
    for ($i = 0; $i < count($cards); $i++) {
        $cards[$i]['moves'] = [];
        foreach ($moves as $move) {
            if ($move['card_name'] === $cards[$i]['card_name']) {
                $cards[$i]['moves'][] = ['dx' => $move['dx'], 'dy' => $move['dy']];
            }
        }
    }
    return $cards;
}

// Runs a SELECT whose only parameter is the game id and returns all its rows.
function read_rows(string $sql, int $game_id): array {
    global $mysqli;

    $statement = $mysqli->prepare($sql);
    $statement->bind_param('i', $game_id);
    $statement->execute();
    return $statement->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Takes the free seat of a game and starts the game.
function join_game(int $game_id, string $color, array $input): void {
    global $mysqli;

    $username = read_username($input);
    if ($username === null) {
        print_error(400, 'Enter a username of 1 to 20 characters. Most emojis are not supported.');
        return;
    }
    $token = bin2hex(random_bytes(16));

    // The seat is taken and the game starts together, or nothing changes.
    try {
        if (count(read_rows('SELECT game_id FROM game WHERE game_id = ?', $game_id)) === 0) {
            print_error(404, 'Game ' . $game_id . ' does not exist.');
            return;
        }

        $mysqli->begin_transaction();
        if (!take_seat($game_id, $color, $username, $token)) {
            $mysqli->rollback();
            print_error(409, 'Seat ' . $color . ' of game ' . $game_id . ' is already taken.');
            return;
        }
        start_game($game_id);
        $mysqli->commit();
    } catch (mysqli_sql_exception $error) {
        $mysqli->rollback();
        error_log('Joining a game failed: ' . $error->getMessage());
        print_error(500, 'The game could not be joined.');
        return;
    }

    print_json(200, ['game_id' => $game_id, 'color' => $color, 'token' => $token]);
}

// Puts a player in a seat. Returns false if the seat is not free.
// The check is inside the UPDATE, so two players can never get the same seat.
function take_seat(int $game_id, string $color, string $username, string $token): bool {
    global $mysqli;

    $statement = $mysqli->prepare(
        'UPDATE player SET username = ?, token = ?
         WHERE game_id = ? AND color = ? AND username IS NULL'
    );
    $statement->bind_param('ssis', $username, $token, $game_id, $color);
    $statement->execute();
    return $statement->affected_rows === 1;
}

// Starts a game. The stamp of the side card is the color that plays first.
function start_game(int $game_id): void {
    global $mysqli;

    $statement = $mysqli->prepare(
        "UPDATE game SET status = 'started', p_turn = (
             SELECT stamp FROM game_card JOIN card USING (card_name)
             WHERE game_card.game_id = ? AND holder = 'side'
         )
         WHERE game_id = ?"
    );
    $statement->bind_param('ii', $game_id, $game_id);
    $statement->execute();
}
