<?php
// Sends $data as a JSON response with the given HTTP status code.
function print_json(int $status, array $data): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    print json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}

// Sends an error response: the status code and {"errormesg": "..."}.
function print_error(int $status, string $message): void {
    print_json($status, ['errormesg' => $message]);
}

// Reads the request body as JSON. Returns [] for an empty body,
// the decoded array for valid JSON, or null if the body is not valid JSON.
function read_json_body(): ?array {
    $body = file_get_contents('php://input');
    if (trim($body) === '') {
        return [];
    }
    $input = json_decode($body, true);
    if (!is_array($input)) {
        return null;
    }
    return $input;
}
