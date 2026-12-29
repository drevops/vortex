<?php

/**
 * @file
 * Router of PHP's built-in server that describes each request as JSON.
 */

declare(strict_types=1);

/**
 * The request.
 *
 * @var array<string, string> $server
 */
$server = $_SERVER;

if (str_starts_with($server['REQUEST_URI'], '/redirect')) {
  header('Location: /target', TRUE, 307);

  return;
}

if (str_starts_with($server['REQUEST_URI'], '/slow')) {
  sleep(2);
}

if (str_starts_with($server['REQUEST_URI'], '/dated')) {
  header('Last-Modified: Thu, 25 Dec 2025 02:00:00 GMT');
}

if (str_starts_with($server['REQUEST_URI'], '/etag')) {
  header('ETag: "abc"');
}

http_response_code($server['REQUEST_URI'] === '/missing' ? 404 : 200);
header('Content-Type: application/json');

print json_encode([
  'method' => $server['REQUEST_METHOD'],
  'uri' => $server['REQUEST_URI'],
  'type' => $server['CONTENT_TYPE'] ?? NULL,
  'key' => $server['HTTP_API_KEY'] ?? NULL,
  'agent' => $server['HTTP_USER_AGENT'] ?? NULL,
  'body' => file_get_contents('php://input'),
]);
