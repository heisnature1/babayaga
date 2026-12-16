<?php
/** PostgreSQL-backed PHP sessions for stateless/serverless deployments. */
final class PostgresSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }

    public function read(string $id): string|false
    {
        $encoded = val('SELECT session_data FROM app_sessions WHERE session_id = ?', [$id]);
        if ($encoded === null) return '';
        $data = base64_decode((string)$encoded, true);
        return $data === false ? '' : $data;
    }

    public function validateId(string $id): bool
    {
        return val('SELECT 1 FROM app_sessions WHERE session_id = ?', [$id]) !== null;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        q('UPDATE app_sessions SET last_activity = ? WHERE session_id = ?', [time(), $id]);
        return true;
    }

    public function write(string $id, string $data): bool
    {
        q('INSERT INTO app_sessions (session_id, session_data, last_activity) VALUES (?,?,?)
           ON CONFLICT (session_id) DO UPDATE SET session_data = EXCLUDED.session_data, last_activity = EXCLUDED.last_activity',
           [$id, base64_encode($data), time()]);
        return true;
    }

    public function destroy(string $id): bool
    {
        q('DELETE FROM app_sessions WHERE session_id = ?', [$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return q('DELETE FROM app_sessions WHERE last_activity < ?', [time() - $max_lifetime])->rowCount();
    }
}
