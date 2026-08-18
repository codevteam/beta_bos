<?php

declare(strict_types=1);

if (isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'OPTIONS') {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, GET, HEAD, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: X-Beta-Bos-Tenant, X-Beta-Bos-Object, X-Beta-Bos-Timestamp, X-Beta-Bos-Signature, Content-Type');
    header('Access-Control-Max-Age: 86400');
    http_response_code(204);
    exit;
}

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, HEAD, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: X-Beta-Bos-Tenant, X-Beta-Bos-Object, X-Beta-Bos-Timestamp, X-Beta-Bos-Signature, Content-Type');

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$prefix = '/media/';

if (! str_starts_with($path, $prefix)) {
    respond(404, ['code' => 'media.not_found']);
}

$objectId = substr($path, strlen($prefix));

if (! preg_match('/^[A-Za-z0-9_-]{16,80}$/', $objectId)) {
    respond(404, ['code' => 'media.not_found']);
}

$secret = getenv('MEDIA_BRIDGE_SECRET') ?: '';
$root = getenv('MEDIA_ROOT') ?: '';
$maxBytes = max(1, (int) (getenv('MEDIA_MAX_BYTES') ?: 5242880));
$tolerance = max(1, (int) (getenv('MEDIA_TIMESTAMP_TOLERANCE') ?: 300));

if ($secret === '' || $root === '') {
    respond(500, ['code' => 'media.bridge_not_configured']);
}

if (! is_dir($root) && ! mkdir($root, 0700, true) && ! is_dir($root)) {
    respond(500, ['code' => 'media.storage_unavailable']);
}

$root = realpath($root);

if ($root === false) {
    respond(500, ['code' => 'media.storage_unavailable']);
}

$timestamp = requestHeader('X-Beta-Bos-Timestamp');
$headerObject = requestHeader('X-Beta-Bos-Object');
$signature = requestHeader('X-Beta-Bos-Signature');
$tenant = requestHeader('X-Beta-Bos-Tenant');

if ($timestamp === '' || $headerObject !== $objectId || $signature === '' || $tenant === '') {
    respond(401, ['code' => 'media.unauthorized']);
}

if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > $tolerance) {
    respond(401, ['code' => 'media.request_expired']);
}

$objectPath = objectPath($root, $objectId);
$metaPath = $objectPath.'.json';

if ($method === 'POST') {
    if (! isset($_FILES['file']) || ! is_array($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        respond(422, ['code' => 'media.file_required']);
    }

    $tmpPath = $_FILES['file']['tmp_name'];
    $size = (int) ($_FILES['file']['size'] ?? 0);

    if ($size < 1 || $size > $maxBytes || ! is_uploaded_file($tmpPath)) {
        respond(422, ['code' => 'media.file_invalid']);
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmpPath) ?: '';
    if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        respond(422, ['code' => 'media.mime_not_allowed']);
    }

    $sha256 = hash_file('sha256', $tmpPath);
    verifySignature($secret, $method, $path, $timestamp, $objectId, $sha256, $size, $signature);

    $directory = dirname($objectPath);
    if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
        respond(500, ['code' => 'media.storage_unavailable']);
    }

    $temporary = $objectPath.'.'.bin2hex(random_bytes(8)).'.tmp';
    if (! move_uploaded_file($tmpPath, $temporary) || ! rename($temporary, $objectPath)) {
        @unlink($temporary);
        respond(500, ['code' => 'media.write_failed']);
    }

    $existingMetadata = is_file($metaPath)
        ? json_decode((string) file_get_contents($metaPath), true)
        : null;
    $version = is_array($existingMetadata) ? ((int) ($existingMetadata['version'] ?? 0) + 1) : 1;
    $bridgeSignature = hash_hmac('sha256', implode("\n", [$tenant, $objectId, $sha256, (string) $size, $mime, (string) $version]), $secret);
    $metadata = [
        'object_id' => $objectId,
        'sha256' => $sha256,
        'size' => $size,
        'mime_type' => $mime,
        'version' => $version,
        'signature' => $bridgeSignature,
    ];

    if (file_put_contents($metaPath, json_encode($metadata, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
        @unlink($objectPath);
        respond(500, ['code' => 'media.metadata_write_failed']);
    }
    respond(201, $metadata);
}

if ($method === 'DELETE') {
    verifySignature($secret, $method, $path, $timestamp, $objectId, '', 0, $signature);
    @unlink($objectPath);
    @unlink($metaPath);
    respond(200, ['status' => 'deleted']);
}

if (($method === 'GET' || $method === 'HEAD') && is_file($objectPath) && is_file($metaPath)) {
    $metadata = json_decode((string) file_get_contents($metaPath), true);
    if (! is_array($metadata)) {
        respond(500, ['code' => 'media.metadata_invalid']);
    }

    verifySignature($secret, $method, $path, $timestamp, $objectId, (string) ($metadata['sha256'] ?? ''), (int) ($metadata['size'] ?? 0), $signature);

    header('Content-Type: '.($metadata['mime_type'] ?? 'application/octet-stream'));
    header('Content-Length: '.(string) filesize($objectPath));
    header('X-Beta-Bos-Sha256: '.($metadata['sha256'] ?? ''));
    header('X-Beta-Bos-Version: '.($metadata['version'] ?? 1));

    if ($method === 'HEAD') {
        exit;
    }

    readfile($objectPath);
    exit;
}

respond(404, ['code' => 'media.not_found']);

function objectPath(string $root, string $objectId): string
{
    $bucket = substr(hash('sha256', $objectId), 0, 2);

    return $root.DIRECTORY_SEPARATOR.'objects'.DIRECTORY_SEPARATOR.$bucket.DIRECTORY_SEPARATOR.$objectId;
}

function requestHeader(string $name): string
{
    $key = 'HTTP_'.strtoupper(str_replace('-', '_', $name));

    return trim((string) ($_SERVER[$key] ?? ''));
}

function verifySignature(string $secret, string $method, string $path, string $timestamp, string $objectId, string $sha256, int $size, string $provided): void
{
    $expected = hash_hmac('sha256', implode("\n", [$method, $path, $timestamp, $objectId, $sha256, (string) $size]), $secret);

    if (! hash_equals($expected, $provided)) {
        respond(401, ['code' => 'media.signature_invalid']);
    }
}

function respond(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}
