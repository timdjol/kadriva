<?php

namespace App\Database;

use Illuminate\Database\Connectors\SQLiteConnector;

/**
 * SQLite's LIKE ignores case for ASCII only; match MySQL so Cyrillic search behaves the same.
 */
class UnicodeSQLiteConnector extends SQLiteConnector
{
    public function connect(array $config)
    {
        $pdo = parent::connect($config);
        $pdo->sqliteCreateFunction('like', self::unicodeLike(...), 2);

        return $pdo;
    }

    private static function unicodeLike(?string $pattern, ?string $value): ?int
    {
        if ($pattern === null || $value === null) {
            return null;
        }

        $regex = preg_replace_callback('/\\\\(.)|(.)/us', fn (array $match) => match (true) {
            $match[1] !== '' => preg_quote($match[1], '/'),
            $match[2] === '%' => '.*',
            $match[2] === '_' => '.',
            default => preg_quote($match[2], '/'),
        }, $pattern);

        return preg_match('/\A'.$regex.'\z/isu', $value) === 1 ? 1 : 0;
    }
}
