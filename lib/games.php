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
