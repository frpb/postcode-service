<?php

namespace App\Postcode;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class PostcodeDatabase
{
    /** A new file with fewer entries than this share of the current ones is probably truncated. */
    private const MIN_SHARE = 0.8;

    private ?\PDO $connection = null;

    public function __construct(
        #[Autowire('%app.database_path%')]
        private readonly string $path,
    ) {
    }

    /**
     * Replaces all entries in one transaction: on any error the previous data stays active.
     *
     * @param iterable<array{postcode: string, city: string, state: ?string, delivery: bool}> $rows
     *
     * @return array{before: int, after: int}
     */
    public function replaceAll(iterable $rows, bool $allowShrinking = false): array
    {
        if (!is_dir($directory = \dirname($this->path))) {
            mkdir($directory, 0o775, true);
        }

        $db = $this->connect();
        // Lets the API keep reading the old data while the import is running
        $db->exec('PRAGMA journal_mode = WAL');
        $db->exec('BEGIN IMMEDIATE');

        try {
            $db->exec('CREATE TABLE IF NOT EXISTS postcode (
                postcode TEXT NOT NULL,
                city TEXT NOT NULL,
                city_search TEXT NOT NULL,
                state TEXT,
                delivery INTEGER NOT NULL,
                PRIMARY KEY (postcode, city)
            ) WITHOUT ROWID');
            $db->exec('CREATE INDEX IF NOT EXISTS postcode_city_search ON postcode (city_search, postcode)');

            $before = $this->count($db);
            $db->exec('DELETE FROM postcode');

            // The file has one line per district, so the same postcode and city occur repeatedly
            $insert = $db->prepare('INSERT OR IGNORE INTO postcode VALUES (?, ?, ?, ?, ?)');
            foreach ($rows as $row) {
                $insert->execute([$row['postcode'], $row['city'], SearchText::normalize($row['city']), $row['state'], (int) $row['delivery']]);
            }

            $after = $this->count($db);
            if (0 === $after) {
                throw new ImportException('Die Datei enthält keine Daten.');
            }
            if (!$allowShrinking && $after < $before * self::MIN_SHARE) {
                throw new ImportException(\sprintf('Die Datei enthält nur %d Einträge, bisher sind es %d. Falls sie trotzdem vollständig ist, den Import erzwingen.', $after, $before));
            }

            $db->exec('COMMIT');
        } catch (\Throwable $e) {
            $db->exec('ROLLBACK');

            throw $e;
        }

        return ['before' => $before, 'after' => $after];
    }

    /**
     * Matches the start of the postcode, the start of the city, or both ("01067 Dres").
     *
     * @return list<array{postcode: string, city: string, state: ?string}>
     */
    public function search(string $query, int $limit, bool $deliveryOnly = true): array
    {
        if (!is_file($this->path)) {
            throw new DatabaseNotReadyException('Es wurden noch keine Postleitzahlen importiert.');
        }

        if (!preg_match('/^(\d{0,5})(?!\d)(.*)$/s', SearchText::normalize($query), $match)) {
            return [];
        }
        [, $postcode, $city] = $match;
        $city = trim($city);

        // Ranges instead of LIKE, so that SQLite uses the indexes. ":" follows "9", "{" follows "z".
        $where = $parameters = [];
        if ('' !== $postcode) {
            $where[] = 'postcode >= ? AND postcode < ?';
            array_push($parameters, $postcode, $postcode.':');
        }
        if ('' !== $city) {
            $where[] = 'city_search >= ? AND city_search < ?';
            array_push($parameters, $city, $city.'{');
        }
        if (!$where) {
            return [];
        }
        if ($deliveryOnly) {
            $where[] = 'delivery = 1';
        }

        $order = '' !== $postcode ? 'postcode, city_search' : 'city_search, postcode';
        $statement = $this->connect()->prepare(\sprintf(
            'SELECT postcode, city, state FROM postcode WHERE %s ORDER BY %s LIMIT %d',
            implode(' AND ', $where),
            $order,
            $limit,
        ));
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function countEntries(): int
    {
        return is_file($this->path) ? $this->count($this->connect()) : 0;
    }

    private function connect(): \PDO
    {
        return $this->connection ??= new \PDO('sqlite:'.$this->path, options: [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_TIMEOUT => 5,
        ]);
    }

    private function count(\PDO $db): int
    {
        return (int) $db->query('SELECT COUNT(*) FROM postcode')->fetchColumn();
    }
}
