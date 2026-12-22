<?php
declare(strict_types=1);
namespace GeoCaptcha;

use PDO;

final class ChallengeService
{
    public function __construct(
        private readonly PDO $db,
        private readonly string $secret,
        private readonly int $challengeTtl,
        private readonly int $clearanceTtl,
        private readonly int $difficulty
    ) {
        if (strlen($secret) < 32) throw new \InvalidArgumentException('APP_SECRET must contain at least 32 bytes');
    }

    public function issue(string $host): array
    {
        $host = $this->normaliseHost($host);
        $id = bin2hex(random_bytes(16));
        $nonce = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $expires = time() + $this->challengeTtl;
        $payload = $this->b64(json_encode(['id'=>$id,'host'=>$host,'nonce'=>$nonce,'exp'=>$expires], JSON_THROW_ON_ERROR));
        $ticket = $payload . '.' . $this->b64(hash_hmac('sha256', $payload, $this->secret, true));
        $q = $this->db->prepare('INSERT INTO challenges(id,host,expires_at) VALUES(?,?,?)');
        $q->execute([$id, $host, $expires]);
        return ['ticket'=>$ticket, 'nonce'=>$nonce, 'difficulty'=>$this->difficulty, 'expires'=>$expires];
    }

    public function verify(string $ticket, string $solution, string $host): ?string
    {
        $host = $this->normaliseHost($host);
        $parts = explode('.', $ticket);
        if (count($parts) !== 2) return null;
        [$payload, $sig] = $parts;
        $expected = $this->b64(hash_hmac('sha256', $payload, $this->secret, true));
        if (!hash_equals($expected, $sig)) return null;
        $decoded = $this->unb64($payload);
        if ($decoded === false) return null;
        $data = json_decode($decoded, true);
        if (!is_array($data) || ($data['host'] ?? '') !== $host || (int)($data['exp'] ?? 0) < time()) return null;
        $id = (string)($data['id'] ?? '');
        $nonce = (string)($data['nonce'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/', $id) || !preg_match('/^[A-Za-z0-9_-]{20,80}$/', $nonce)) return null;
        if (!preg_match('/^[0-9]{1,12}$/', $solution)) return null;
        $digest = hash('sha256', $nonce . ':' . $solution, true);
        if (!$this->hasLeadingZeroBits($digest, $this->difficulty)) return null;

        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare('UPDATE challenges SET used_at=? WHERE id=? AND host=? AND expires_at>=? AND used_at IS NULL');
            $q->execute([time(), $id, $host, time()]);
            if ($q->rowCount() !== 1) { $this->db->rollBack(); return null; }
            $raw = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $ins = $this->db->prepare('INSERT INTO clearances(token_hash,host,expires_at,created_at) VALUES(?,?,?,?)');
            $ins->execute([hash('sha256', $raw), $host, time()+$this->clearanceTtl, time()]);
            $this->db->commit();
            return $raw;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function hasClearance(?string $token, string $host): bool
    {
        if (!$token || strlen($token) > 128) return false;
        $q = $this->db->prepare('SELECT 1 FROM clearances WHERE token_hash=? AND host=? AND expires_at>? LIMIT 1');
        $q->execute([hash('sha256', $token), $this->normaliseHost($host), time()]);
        return (bool)$q->fetchColumn();
    }

    private function normaliseHost(string $host): string
    {
        $host = strtolower(trim($host));
        if (!preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/', $host) || str_contains($host, '..')) {
            throw new \InvalidArgumentException('Invalid host');
        }
        return $host;
    }
    private function b64(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
    private function unb64(string $s): string|false { return base64_decode(strtr($s, '-_', '+/'), true); }
    private function hasLeadingZeroBits(string $bytes, int $bits): bool
    {
        $full = intdiv($bits, 8); $rem = $bits % 8;
        for ($i=0; $i<$full; $i++) if (ord($bytes[$i]) !== 0) return false;
        return $rem === 0 || (ord($bytes[$full]) >> (8-$rem)) === 0;
    }
}
