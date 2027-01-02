<?php
require_once __DIR__ . '/../lib/common.php';
require_once __DIR__ . '/../lib/dbconnect.php';
require_once __DIR__ . '/../lib/games.php';
require_once __DIR__ . '/../lib/moves.php';

$method = $_SERVER['REQUEST_METHOD'];
$token = $_SERVER['HTTP_APP_TOKEN'] ?? '';
$path = rtrim($_SERVER['PATH_INFO'] ?? '', '/');

$input = read_json_body();
if ($input === null) {
    print_error(400, 'Request body must be valid JSON.');
    exit;
}

if (preg_match('#^/v1/games$#D', $path)) {
    handle_games($method, $input);
} elseif (preg_match('#^/v1/games/([0-9]+)$#D', $path, $matches)) {
    handle_game($method, (int) $matches[1]);
} elseif (preg_match('#^/v1/games/([0-9]+)/players/([RB])$#D', $path, $matches)) {
    handle_player($method, (int) $matches[1], $matches[2], $input);
} elseif (preg_match('#^/v1/games/([0-9]+)/moves$#D', $path, $matches)) {
    handle_moves($method, (int) $matches[1], $token, $input);
} else {
    print_error(404, "Unknown path '" . $path . "'.");
}

// /v1/games: GET lists the games, POST creates a game.
function handle_games(string $method, array $input): void {
    if ($method === 'GET') {
        list_games();
    } elseif ($method === 'POST') {
        create_game($input);
    } else {
        header('Allow: GET, POST');
        print_error(405, 'Method ' . $method . ' is not allowed here. Use GET or POST.');
    }
}

// /v1/games/{id}: GET shows one game.
function handle_game(string $method, int $game_id): void {
    if ($method === 'GET') {
        show_game($game_id);
    } else {
        header('Allow: GET');
        print_error(405, 'Method ' . $method . ' is not allowed here. Use GET.');
    }
}

// /v1/games/{id}/players/{R|B}: PUT takes that seat.
function handle_player(string $method, int $game_id, string $color, array $input): void {
    if ($method === 'PUT') {
        join_game($game_id, $color, $input);
    } else {
        header('Allow: PUT');
        print_error(405, 'Method ' . $method . ' is not allowed here. Use PUT.');
    }
}

// /v1/games/{id}/moves: POST plays a move or a pass.
function handle_moves(string $method, int $game_id, string $token, array $input): void {
    if ($method === 'POST') {
        play_move($game_id, $token, $input);
    } else {
        header('Allow: POST');
        print_error(405, 'Method ' . $method . ' is not allowed here. Use POST.');
    }
}
