<?php
declare(strict_types=1);

/**
 * Tiny per-IP rate limiter for the login forms and the contact relay.
 *
 * Hits are stored as timestamps in a small JSON file under the system temp directory (there is no
 * database on this hosting) and pruned to the window on every read, so nothing piles up. The limit is
 * keyed on the visitor's IP, not on the session, so throwing away the session cookie does not reset it.
 */

function rl_client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

function rl_file(string $bucket): string
{
    return rtrim(sys_get_temp_dir(), '/' . chr(92)) . '/nufa-rl-' . hash('sha256', $bucket . '|' . rl_client_ip()) . '.json';
}

/** @return int[] timestamps still inside the window */
function rl_prune($hits, int $window): array
{
    if (!is_array($hits)) {
        return [];
    }
    $cutoff = time() - $window;
    return array_values(array_filter($hits, static function ($t) use ($cutoff) {
        return is_int($t) && $t > $cutoff;
    }));
}

function rl_blocked(string $bucket, int $max, int $window): bool
{
    $file = rl_file($bucket);
    if (!is_file($file)) {
        return false;
    }
    $raw = @file_get_contents($file);
    $hits = rl_prune(is_string($raw) ? json_decode($raw, true) : null, $window);
    return count($hits) >= $max;
}

function rl_hit(string $bucket, int $window): void
{
    $fh = @fopen(rl_file($bucket), 'c+');
    if (!$fh) {
        return; // cannot write: fail open rather than lock everyone out
    }
    flock($fh, LOCK_EX);
    $raw = stream_get_contents($fh);
    $hits = rl_prune(is_string($raw) ? json_decode($raw, true) : null, $window);
    $hits[] = time();
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, (string) json_encode($hits));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
}

function rl_reset(string $bucket): void
{
    $file = rl_file($bucket);
    if (is_file($file)) {
        @unlink($file);
    }
}
