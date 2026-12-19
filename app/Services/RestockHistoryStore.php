<?php

namespace App\Services;

use Illuminate\Support\Facades\Session;

class RestockHistoryStore
{
    public const LIMIT = 25;
    private const SESSION_KEY = 'operator.restock_history';

    public function all(): array
    {
        $entries = Session::get(self::SESSION_KEY, []);

        return is_array($entries)
            ? $this->limitedEntries($entries)
            : [];
    }

    public function add(array $entry): array
    {
        $entries = $this->all();
        $entries[] = $entry;
        $entries = $this->limitedEntries($entries);
        Session::put(self::SESSION_KEY, $entries);

        return $entries;
    }

    public function filterByDate(array $entries, string $date): array
    {
        if ($date === '') {
            return $entries;
        }

        return array_values(array_filter($entries, function (array $entry) use ($date): bool {
            $occurredAt = (string) ($entry['occurred_at'] ?? '');

            return $occurredAt !== '' && substr($occurredAt, 0, 10) === $date;
        }));
    }

    private function limitedEntries(array $entries): array
    {
        return array_slice(array_values($entries), -self::LIMIT);
    }
}
