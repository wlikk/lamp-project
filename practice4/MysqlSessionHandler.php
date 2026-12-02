<?php

declare(strict_types=1);

final class MysqlSessionHandler implements SessionHandlerInterface, SessionIdInterface, SessionUpdateTimestampHandlerInterface
{
    private ?string $lockKey = null;

    public function __construct(private mysqli $db, private int $ttl)
    {
    }

    public static function storageKey(string $id): string
    {
        return hash('sha256', 'lamp-web-session:' . $id);
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        if ($this->lockKey !== null) {
            $this->db->execute_query('SELECT RELEASE_LOCK(?)', [$this->lockKey]);
            $this->lockKey = null;
        }
        return true;
    }

    public function create_sid(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function validateId(string $id): bool
    {
        $key = $this->lock($id);
        $result = $this->db->execute_query(
            'SELECT 1 FROM web_sessions WHERE session_key = ? AND expires_at > UTC_TIMESTAMP()',
            [$key]
        );
        if ($result->num_rows > 0) {
            return true;
        }
        $this->close();
        return false;
    }

    public function read(string $id): string
    {
        $key = $this->lock($id);
        $result = $this->db->execute_query(
            'SELECT payload FROM web_sessions WHERE session_key = ? AND expires_at > UTC_TIMESTAMP()',
            [$key]
        );
        return $result->fetch_column() ?: '';
    }

    public function write(string $id, string $data): bool
    {
        $key = $this->lock($id);
        return $this->db->execute_query(
            'INSERT INTO web_sessions (session_key, payload, expires_at)
             VALUES (?, ?, TIMESTAMPADD(SECOND, ?, UTC_TIMESTAMP())) AS incoming
             ON DUPLICATE KEY UPDATE payload = incoming.payload, expires_at = incoming.expires_at',
            [$key, $data, $this->ttl]
        );
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        $key = $this->lock($id);
        return $this->db->execute_query(
            'UPDATE web_sessions SET expires_at = TIMESTAMPADD(SECOND, ?, UTC_TIMESTAMP()) WHERE session_key = ?',
            [$this->ttl, $key]
        );
    }

    public function destroy(string $id): bool
    {
        return $this->db->execute_query('DELETE FROM web_sessions WHERE session_key = ?', [$this->lock($id)]);
    }

    public function gc(int $max_lifetime): int
    {
        $this->db->query('DELETE FROM web_sessions WHERE expires_at <= UTC_TIMESTAMP()');
        return $this->db->affected_rows;
    }

    private function lock(string $id): string
    {
        $key = self::storageKey($id);
        if ($key !== $this->lockKey) {
            $this->close();
            $result = $this->db->execute_query('SELECT GET_LOCK(?, 5)', [$key]);
            if ((int) $result->fetch_column() !== 1) {
                throw new RuntimeException('Could not lock the session.');
            }
            $this->lockKey = $key;
        }
        return $key;
    }
}
