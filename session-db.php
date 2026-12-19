<?php

final class DatabaseSessionHandler implements
    SessionHandlerInterface,
    SessionUpdateTimestampHandlerInterface
{
    private ?string $lockName = null;

    public function __construct(private PDO $db)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        if ($this->lockName !== null) {
            $query = $this->db->prepare('SELECT RELEASE_LOCK(?)');
            $query->execute([$this->lockName]);
            $query->closeCursor();
            $this->lockName = null;
        }

        return true;
    }

    private function lock(string $id): bool
    {
        $name = hash('sha256', 'tech-sreda-session:' . $id);

        if ($this->lockName === $name) {
            return true;
        }

        $this->close();

        // Два запроса из разных вкладок не перезапишут одну сессию одновременно.
        $query = $this->db->prepare('SELECT GET_LOCK(?, 5)');
        $query->execute([$name]);

        if ((int) $query->fetchColumn() !== 1) {
            return false;
        }

        $this->lockName = $name;
        return true;
    }

    public function validateId(string $id): bool
    {
        $query = $this->db->prepare(
            'SELECT 1 FROM user_sessions
             WHERE id = ? AND expires_at > CURRENT_TIMESTAMP'
        );
        $query->execute([$id]);

        return $query->fetchColumn() !== false;
    }

    public function read(string $id): string|false
    {
        if (!$this->lock($id)) {
            return false;
        }

        $query = $this->db->prepare(
            'SELECT session_data FROM user_sessions
             WHERE id = ? AND expires_at > CURRENT_TIMESTAMP'
        );
        $query->execute([$id]);
        $data = $query->fetchColumn();

        return $data === false ? '' : $data;
    }

    public function write(string $id, string $data): bool
    {
        if (!$this->lock($id)) {
            return false;
        }

        $query = $this->db->prepare(
            'INSERT INTO user_sessions (id, user_id, session_data, expires_at)
             VALUES (?, ?, ?, DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 30 MINUTE))
             ON DUPLICATE KEY UPDATE
                 user_id = VALUES(user_id),
                 session_data = VALUES(session_data),
                 expires_at = VALUES(expires_at)'
        );

        return $query->execute([$id, $_SESSION['user']['id'] ?? null, $data]);
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }

    public function destroy(string $id): bool
    {
        if (!$this->lock($id)) {
            return false;
        }

        $query = $this->db->prepare('DELETE FROM user_sessions WHERE id = ?');
        return $query->execute([$id]);
    }

    public function gc(int $maxLifetime): int|false
    {
        return $this->db->exec(
            'DELETE FROM user_sessions WHERE expires_at <= CURRENT_TIMESTAMP'
        );
    }
}

try {
    $sessionDb = require __DIR__ . '/db.php';
    session_set_save_handler(new DatabaseSessionHandler($sessionDb), true);

    if (!session_start([
        'use_strict_mode' => true,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
    ])) {
        throw new RuntimeException('Не удалось запустить PHP-сессию.');
    }
} catch (PDOException | RuntimeException $exception) {
    error_log($exception->getMessage());
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Не удалось открыть сессию. Проверь запуск MySQL в XAMPP.');
}