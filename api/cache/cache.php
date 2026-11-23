<?php
// File-based cache helper. Zero dependencies — works on plain XAMPP.
// Stores JSON with expiry timestamp in api/cache/.
// Usage:
//   $data = cache_get($key);          // returns cached data or null
//   cache_set($key, $data, $ttlSec);  // stores data with ttl seconds
//   cache_delete($key);               // removes a cached entry

function cache_dir(): string {
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    return $dir;
}

function cache_file(string $key): string {
    return cache_dir() . '/' . md5($key) . '.cache';
}

function cache_get(string $key) {
    $file = cache_file($key);
    if (!is_file($file)) {
        return null;
    }
    $content = (string)@file_get_contents($file);
    if ($content === '') {
        return null;
    }
    $decoded = json_decode($content, true);
    if (!is_array($decoded) || !isset($decoded['expiry'], $decoded['data'])) {
        @unlink($file);
        return null;
    }
    if (time() > (int)$decoded['expiry']) {
        @unlink($file);
        return null;
    }
    return $decoded['data'];
}

function cache_set(string $key, $data, int $ttlSeconds): void {
    $payload = [
        'expiry' => time() + $ttlSeconds,
        'data' => $data,
    ];
    @file_put_contents(cache_file($key), json_encode($payload));
}

function cache_delete(string $key): void {
    @unlink(cache_file($key));
}
