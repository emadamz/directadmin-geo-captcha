<?php
declare(strict_types=1);
namespace GeoCaptcha;

use PDO;

final class Database
{
    public readonly PDO $pdo;

    public function __construct(string $path)
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create database directory');
        }
        $this->pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA journal_mode=WAL');
        $this->pdo->exec('PRAGMA busy_timeout=5000');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS challenges (id TEXT PRIMARY KEY, host TEXT NOT NULL, expires_at INTEGER NOT NULL, used_at INTEGER NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS clearances (token_hash TEXT PRIMARY KEY, host TEXT NOT NULL, expires_at INTEGER NOT NULL, created_at INTEGER NOT NULL)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_clearances_expiry ON clearances(expires_at)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS rate_limits (bucket TEXT PRIMARY KEY, window_start INTEGER NOT NULL, hits INTEGER NOT NULL)');
    }
}
