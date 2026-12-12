<?php
declare(strict_types=1);

final class Store
{
    private PDO $db;

    public function __construct()
    {
        $this->db = connectDatabase();
        register_shutdown_function($this->purgeExpired(...));
    }

    private function purgeExpired(): void
    {
        if (http_response_code() >= 400) {
            return;
        }
        // Group expirations by hour. The indexed check avoids taking write
        // locks when there is nothing to do. Large backlogs drain over several requests.
        $expired = "expires_at <= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d %H:00:00')";
        try {
            if ($this->db->query("SELECT 1 FROM events WHERE $expired LIMIT 1")->fetchColumn()) {
                $this->db->exec("DELETE FROM events WHERE $expired ORDER BY expires_at LIMIT 500");
            }
        } catch (PDOException $error) {
            error_log('Event Hub cleanup failed: ' . $error->getCode());
        }
    }

    private function query(string $sql, array $params): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    private function one(string $sql, array $params): array
    {
        return $this->query($sql, $params)->fetch() ?: throw new HttpError(404, t('Not found.'));
    }

    private function transaction(callable $work): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $work();
            $this->db->commit();
            return $result;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function owner(string $hash): int
    {
        return $this->one('SELECT id FROM users WHERE guid_hash = ?', [$hash])['id'];
    }

    public function create(string $hash, array $data): array
    {
        $icon = iconPng($data['emoji'], $data['background_color']);
        return $this->transaction(function () use ($hash, $data, $icon) {
            $this->query('INSERT INTO users (guid_hash) VALUES (?) ON DUPLICATE KEY UPDATE id = id', [$hash]);
            $endpoint = ['id' => uuid(), 'hook_guid' => uuid()] + $data;
            $this->query(
                'INSERT INTO endpoints (user_id, id, hook_guid, name, emoji, background_color, icon)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$this->owner($hash), $endpoint['id'], $endpoint['hook_guid'], $data['name'],
                 $data['emoji'], $data['background_color'], $icon]
            );
            return $endpoint;
        });
    }

    public function endpoints(int $owner): array
    {
        return $this->query(
            'SELECT id, hook_guid, name, emoji, background_color FROM endpoints
             WHERE user_id = ? ORDER BY created_at, id',
            [$owner]
        )->fetchAll();
    }

    public function update(int $owner, string $id, array $changes): array
    {
        return $this->transaction(function () use ($owner, $id, $changes) {
            $endpoint = $this->one(
                'SELECT id, hook_guid, name, emoji, background_color FROM endpoints
                 WHERE user_id = ? AND id = ? FOR UPDATE',
                [$owner, $id]
            );
            $data = $changes + $endpoint;
            $icon = null;
            if ($data['emoji'] !== $endpoint['emoji'] || $data['background_color'] !== $endpoint['background_color']) {
                $icon = iconPng($data['emoji'], $data['background_color']);
            }
            $this->query(
                'UPDATE endpoints SET name = ?, emoji = ?, background_color = ?, icon = COALESCE(?, icon)
                 WHERE user_id = ? AND id = ?',
                [$data['name'], $data['emoji'], $data['background_color'], $icon, $owner, $id]
            );
            return $data;
        });
    }

    public function delete(int $owner, string $id): void
    {
        if (!$this->query('DELETE FROM endpoints WHERE user_id = ? AND id = ?', [$owner, $id])->rowCount()) {
            throw new HttpError(404, t('Not found.'));
        }
    }

    public function appearance(string $hook): array
    {
        return $this->one('SELECT name, emoji, background_color FROM endpoints WHERE hook_guid = ?', [$hook]);
    }

    public function icon(string $hook): string
    {
        return $this->one('SELECT icon FROM endpoints WHERE hook_guid = ?', [$hook])['icon'];
    }

    public function record(string $hook): string
    {
        return $this->transaction(function () use ($hook) {
            // Hold the owner's row until commit, so a later ID can never become
            // visible to a polling client while an earlier one is still pending.
            $row = $this->one(
                'SELECT e.user_id, e.id, u.last_event_id FROM endpoints e JOIN users u ON u.id = e.user_id
                 WHERE e.hook_guid = ? FOR UPDATE',
                [$hook]
            );
            $next = $row['last_event_id'] + 1;
            $this->query('UPDATE users SET last_event_id = ? WHERE id = ?', [$next, $row['user_id']]);
            $event = $this->one(
                'INSERT INTO events (user_id, id, endpoint_id) VALUES (?, ?, ?) RETURNING recorded_at',
                [$row['user_id'], $next, $row['id']]
            );
            return isoTime($event['recorded_at']);
        });
    }

    public function events(int $owner, array $filters): array
    {
        $sql = 'SELECT id, endpoint_id, recorded_at FROM events
                WHERE user_id = ? AND id > ? AND expires_at > UTC_TIMESTAMP(3)';
        $params = [$owner, $filters['after_id']];
        foreach (['endpoint_id' => 'endpoint_id =', 'from' => 'recorded_at >=', 'to' => 'recorded_at <'] as $key => $clause) {
            if (isset($filters[$key])) {
                $sql .= " AND $clause ?";
                $params[] = $filters[$key];
            }
        }

        $limit = $filters['limit'];
        $rows = $this->query($sql . ' ORDER BY id LIMIT ' . ($limit + 1), $params)->fetchAll();
        $more = count($rows) > $limit;
        if ($more) {
            array_pop($rows);
        }
        $events = [];
        $cursor = $filters['after_id'];
        foreach ($rows as $row) {
            $cursor = $row['id'];
            $events[] = ['id' => $cursor, 'endpoint_id' => $row['endpoint_id'], 'timestamp' => isoTime($row['recorded_at'])];
        }
        return [
            'server_time' => isoTime($this->db->query('SELECT UTC_TIMESTAMP(3)')->fetchColumn()),
            'events' => $events,
            'next_after_id' => $cursor,
            'has_more' => $more,
        ];
    }
}

function isoTime(string $timestamp): string
{
    return str_replace(' ', 'T', $timestamp) . 'Z';
}
