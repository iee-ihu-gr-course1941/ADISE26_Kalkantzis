<?php
// Moves a piece from (x, y) to (x2, y2).
function play_move(int $game_id, string $token, array $input): void {
    global $mysqli;

    foreach (['x', 'y', 'x2', 'y2'] as $name) {
        if (!is_coordinate($input[$name] ?? null)) {
            print_error(400, 'Coordinate ' . $name . ' is not valid. Enter a whole number from 1 to 5.');
            return;
        }
    }

    if (!is_string($input['card'] ?? null)) {
        print_error(400, 'Enter a card.');
        return;
    }

    // The game is locked until the end, so only one move is played at a time.
    try {
        $mysqli->begin_transaction();

        // Read the status and the turn. FOR UPDATE locks the game until commit or rollback.
        $games = read_rows('SELECT status, p_turn FROM game WHERE game_id = ? FOR UPDATE', $game_id);
        if (count($games) === 0) {
            move_error(404, 'Game ' . $game_id . ' does not exist.');
            return;
        }
        $color = find_color($game_id, $token);
        if ($color === null) {
            move_error(401, 'You are not a player of this game.');
            return;
        }
        if ($games[0]['status'] !== 'started') {
            move_error(409, 'The game is not in progress.');
            return;
        }
        if ($games[0]['p_turn'] !== $color) {
            move_error(409, 'It is not your turn.');
            return;
        }

        $card_name = find_card($game_id, $color, $input['card']);
        if ($card_name === null) {
            move_error(400, 'Card ' . $input['card'] . ' is not in your hand.');
            return;
        }

        $from = read_square($game_id, $input['x'], $input['y']);
        if ($from['piece_color'] !== $color) {
            move_error(400, 'No piece of yours at (' . $input['x'] . ',' . $input['y'] . ').');
            return;
        }
        $to = read_square($game_id, $input['x2'], $input['y2']);
        if ($to['piece_color'] === $color) {
            move_error(400, 'Your own piece is at (' . $input['x2'] . ',' . $input['y2'] . ').');
            return;
        }
        if (!card_allows_move($card_name, $color, $input['x2'] - $input['x'], $input['y2'] - $input['y'])) {
            move_error(400, $card_name . ' cannot move from (' . $input['x'] . ',' . $input['y'] . ') to (' . $input['x2'] . ',' . $input['y2'] . ').');
            return;
        }

        // The piece goes to the new square and the old one becomes empty.
        write_square($game_id, $input['x2'], $input['y2'], $from['piece_color'], $from['piece']);
        write_square($game_id, $input['x'], $input['y'], null, null);
        exchange_cards($game_id, $color, $card_name);
        end_turn($game_id, $color);
        $win_reason = find_win_reason($color, $from['piece'], $to['piece'], $input['x2'], $input['y2']);
        if ($win_reason !== null) {
            end_game($game_id, $color, $win_reason);
        }

        $state = read_game_state($game_id);
        $state['captured'] = $to['piece'];
        $mysqli->commit();
    } catch (mysqli_sql_exception $error) {
        error_log('Playing a move failed: ' . $error->getMessage());
        move_error(500, 'The move could not be played.');
        return;
    }

    print_json(200, $state);
}

// Cancels the transaction and sends an error.
function move_error(int $status, string $message): void {
    global $mysqli;
    $mysqli->rollback();
    print_error($status, $message);
}

// Returns the color of the player with this token in the game, or null if there is none.
function find_color(int $game_id, string $token): ?string {
    global $mysqli;

    $statement = $mysqli->prepare('SELECT color FROM player WHERE game_id = ? AND token = ?');
    $statement->bind_param('is', $game_id, $token);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    return $row['color'] ?? null;
}

// Returns the piece_color and piece of one square. Both are null if it is empty.
function read_square(int $game_id, int $x, int $y): array {
    global $mysqli;

    $statement = $mysqli->prepare('SELECT piece_color, piece FROM board WHERE game_id = ? AND x = ? AND y = ?');
    $statement->bind_param('iii', $game_id, $x, $y);
    $statement->execute();
    return $statement->get_result()->fetch_assoc();
}

// Puts a piece on a square, or empties the square with null, null.
function write_square(int $game_id, int $x, int $y, ?string $piece_color, ?string $piece): void {
    global $mysqli;

    $statement = $mysqli->prepare('UPDATE board SET piece_color = ?, piece = ? WHERE game_id = ? AND x = ? AND y = ?');
    $statement->bind_param('ssiii', $piece_color, $piece, $game_id, $x, $y);
    $statement->execute();
}

// Gives the turn to the other color and saves when this player last played.
function end_turn(int $game_id, string $color): void {
    global $mysqli;

    $next_color = $color === 'R' ? 'B' : 'R';
    $statement = $mysqli->prepare('UPDATE game SET p_turn = ? WHERE game_id = ?');
    $statement->bind_param('si', $next_color, $game_id);
    $statement->execute();

    $statement = $mysqli->prepare('UPDATE player SET last_action = NOW() WHERE game_id = ? AND color = ?');
    $statement->bind_param('is', $game_id, $color);
    $statement->execute();
}

// Returns how this move wins the game ('stone' or 'stream'), or null if it does not.
function find_win_reason(string $color, string $piece, ?string $captured, int $x, int $y): ?string {
    if ($captured === 'M') {
        return 'stone';
    }
    // The temple of the opponent is in the middle of their first row.
    $temple_y = $color === 'R' ? 5 : 1;
    if ($piece === 'M' && $x === 3 && $y === $temple_y) {
        return 'stream';
    }
    return null;
}

// Ends the game. This color is the winner and nobody plays next.
function end_game(int $game_id, string $color, string $win_reason): void {
    global $mysqli;

    $statement = $mysqli->prepare(
        "UPDATE game SET status = 'ended', p_turn = NULL, result = ?, win_reason = ? WHERE game_id = ?"
    );
    $statement->bind_param('ssi', $color, $win_reason, $game_id);
    $statement->execute();
}

// Checks that a value is a whole number from 1 to 5.
function is_coordinate($value): bool {
    return is_int($value) && $value >= 1 && $value <= 5;
}

// Returns the name of the card if this player holds it, or null if not.
function find_card(int $game_id, string $color, string $card): ?string {
    global $mysqli;

    $statement = $mysqli->prepare('SELECT card_name FROM game_card WHERE game_id = ? AND holder = ? AND card_name = ?');
    $statement->bind_param('iss', $game_id, $color, $card);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    return $row['card_name'] ?? null;
}

// Checks that the card has this move. For Blue the move is turned around.
function card_allows_move(string $card_name, string $color, int $dx, int $dy): bool {
    global $mysqli;

    if ($color === 'B') {
        $dx = -$dx;
        $dy = -$dy;
    }

    $statement = $mysqli->prepare('SELECT card_name FROM card_move WHERE card_name = ? AND dx = ? AND dy = ?');
    $statement->bind_param('sii', $card_name, $dx, $dy);
    $statement->execute();
    return $statement->get_result()->fetch_assoc() !== null;
}

// Gives the side card to the player and puts the used card at the side.
function exchange_cards(int $game_id, string $color, string $card_name): void {
    global $mysqli;

    $statement = $mysqli->prepare("UPDATE game_card SET holder = ? WHERE holder = 'side' AND game_id = ?");
    $statement->bind_param('si', $color, $game_id);
    $statement->execute();

    $statement = $mysqli->prepare("UPDATE game_card SET holder = 'side' WHERE card_name = ? AND game_id = ?");
    $statement->bind_param('si', $card_name, $game_id);
    $statement->execute();
}
