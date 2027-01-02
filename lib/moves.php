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

    // The game is locked until the end, so only one move is played at a time.
    try {
        $mysqli->begin_transaction();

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

        // The piece goes to the new square and the old one becomes empty.
        write_square($game_id, $input['x2'], $input['y2'], $from['piece_color'], $from['piece']);
        write_square($game_id, $input['x'], $input['y'], null, null);
        end_turn($game_id, $color);

        $state = read_game_state($game_id);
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

// Checks that a value is a whole number from 1 to 5.
function is_coordinate($value): bool {
    return is_int($value) && $value >= 1 && $value <= 5;
}
