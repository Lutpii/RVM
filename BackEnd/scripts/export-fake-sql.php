<?php

// Private runtime for export-fake-sql.ps1. No shell SQL, credentials in arguments, or .env loading.
use Illuminate\Database\ConfigurationUrlParser;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require dirname(__DIR__) . '/vendor/autoload.php';

final class FakeSqlExport
{
    private const SOURCE = 'rvm_db_test_fake_export';
    private const TARGET = 'rvm_db_test_fake_import';
    private const OWNER = '_fake_sql_owner';
    private array $owned = [];
    private array $connections = [];
    private ?PDO $server = null;
    private array $locks = [];
    private string $nonce;
    private array $configuration;

    public function run(array $arguments): void
    {
        [$host, $source, $target, $output] = $arguments;
        if ($host !== '127.0.0.1' || $source !== self::SOURCE || $target !== self::TARGET || $source === $target) {
            throw new RuntimeException('Unsafe host/database arguments.');
        }
        if (getenv('DATABASE_URL') || getenv('DB_URL')) {
            throw new RuntimeException('Unsafe runtime configuration: unset database URL overrides.');
        }
        $this->nonce = bin2hex(random_bytes(24));
        foreach (['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $host,
            'DB_DATABASE' => $source, 'CACHE_DRIVER' => 'array', 'SESSION_DRIVER' => 'array',
            'MAIL_MAILER' => 'array', 'OTP_ENABLED' => 'false'] as $key => $value) {
            $this->environment($key, $value);
        }
        if (getenv('DB_USERNAME') === false) {
            $this->environment('DB_USERNAME', 'root');
        }
        if (!getenv('APP_KEY')) {
            $this->environment('APP_KEY', 'base64:' . base64_encode(random_bytes(32)));
        }

        $app = require dirname(__DIR__) . '/bootstrap/app.php';
        // An intentionally nonexistent path prevents loading local or testing .env files.
        $app->useEnvironmentPath(__DIR__ . '/no-environment-' . $this->nonce);
        $app->beforeBootstrapping(Illuminate\Foundation\Bootstrap\RegisterProviders::class,
            fn () => $this->assertConfiguration($source));
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $this->configuration = config('database.connections.mysql');
        $this->assertConfiguration($source);
        $resolved = (new ConfigurationUrlParser)->parseConfiguration($this->configuration);
        $this->server = $this->connect($resolved, null);

        $result = null;
        try {
            // Hold advisory locks until cleanup; never adopt a pre-existing scratch database.
            foreach ([$source, $target] as $name) {
                $lock = 'rvm-fake-sql:' . $name;
                $query = $this->server->prepare('SELECT GET_LOCK(?, 0)');
                $query->execute([$lock]);
                if ((int) $query->fetchColumn() !== 1) {
                    throw new RuntimeException('Another export owns the scratch lock.');
                }
                $this->locks[] = $lock;
                if ($this->exists($name)) {
                    throw new RuntimeException('Refusing pre-existing scratch database: ' . $name);
                }
            }
            foreach ([$source, $target] as $name) {
                $this->create($name, $resolved);
            }

            $this->select($source);
            $this->assertOwned($source, true);
            // migrate (not migrate:fresh) keeps the ownership marker intact, even on a failed migration.
            if (Artisan::call('migrate', ['--force' => true]) !== 0) {
                throw new RuntimeException('Fixture migrations failed.');
            }
            $this->assertOwned($source);
            if (Artisan::call('db:seed', ['--class' => Database\Seeders\LocalFixtureSeeder::class, '--force' => true]) !== 0) {
                throw new RuntimeException('Fixture seeding failed.');
            }
            $before = $this->snapshot($source);
            $inspection = $this->inspect($before);
            $sql = $this->dump($before);

            $this->select($target);
            $this->assertOwned($target, true);
            // Only import bytes generated above, never an arbitrary input file or production dump.
            $this->connections[$target]->exec($sql);
            $after = $this->snapshot($target);
            if ($before !== $after) {
                $differences = [];
                foreach ($before as $table => $data) {
                    foreach (['schema', 'rows'] as $part) {
                        if ($data[$part] !== ($after[$table][$part] ?? null)) {
                            $differences[] = $table . '.' . $part;
                        }
                    }
                }
                throw new RuntimeException('Imported schema/rows differ from source: ' . implode(', ', $differences));
            }
            $this->inspect($after);
            $logins = $this->verifyLogin();
            $result = [
                'schema_matches' => true, 'rows_match' => true, 'login_verified' => $logins,
                'counts' => array_map(fn ($table) => count($table['rows']), $before),
                'inspection' => $inspection,
            ];
        } finally {
            // No name-only DROP: validate the live runtime, DB identity and nonce before each drop.
            try {
                foreach (array_reverse(array_keys($this->owned)) as $name) {
                    $this->select($name);
                    $this->assertOwned($name);
                    $this->server->exec('DROP DATABASE ' . $this->identifier($name));
                    unset($this->owned[$name]);
                }
            } finally {
                foreach ($this->locks as $lock) {
                    $query = $this->server->prepare('SELECT RELEASE_LOCK(?)');
                    $query->execute([$lock]);
                }
            }
        }
        // Publish only after import, privacy/login checks and owned-database cleanup all succeeded.
        $pending = $output . '.pending-' . $this->nonce;
        try {
            if (file_put_contents($pending, $sql) !== strlen($sql) || !rename($pending, $output)) {
                throw new RuntimeException('Cannot publish generated SQL.');
            }
        } finally {
            if (is_file($pending)) {
                unlink($pending);
            }
        }
        $result['scratch_databases_dropped'] = true;
        echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    }

    private function environment(string $key, string $value): void
    {
        putenv("$key=$value");
        $_ENV[$key] = $_SERVER[$key] = $value;
    }

    private function assertConfiguration(string $name): void
    {
        $configuration = (new ConfigurationUrlParser)->parseConfiguration(config('database.connections.mysql'));
        if (!in_array($name, [self::SOURCE, self::TARGET], true)
            || config('database.default') !== 'mysql' || $configuration['driver'] !== 'mysql'
            || $configuration['host'] !== '127.0.0.1' || $configuration['database'] !== $name
            || !empty($configuration['unix_socket']) || !empty($configuration['read']) || !empty($configuration['write'])
            || !empty($configuration['prefix']) || !app()->environment('testing')) {
            throw new RuntimeException('Unsafe resolved child runtime configuration.');
        }
    }

    private function connect(array $configuration, ?string $name): PDO
    {
        $port = (string) ($configuration['port'] ?? '3306');
        if (!ctype_digit($port)) {
            throw new RuntimeException('Unsafe runtime configuration port.');
        }
        return new PDO('mysql:host=127.0.0.1;port=' . $port . ';charset=utf8mb4'
            . ($name === null ? '' : ';dbname=' . $name),
            $configuration['username'], $configuration['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true,
            ]);
    }

    private function exists(string $name): bool
    {
        $query = $this->server->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
        $query->execute([$name]);
        return (int) $query->fetchColumn() !== 0;
    }

    private function create(string $name, array $configuration): void
    {
        $this->selectConfiguration($name);
        $this->assertConfiguration($name);
        if ($this->exists($name)) {
            throw new RuntimeException('Refusing pre-existing scratch database: ' . $name);
        }
        $this->server->exec('CREATE DATABASE ' . $this->identifier($name) . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->connections[$name] = $this->connect($configuration, $name);
        $this->connections[$name]->exec('CREATE TABLE `_fake_sql_owner` (`nonce` varchar(48) NOT NULL)');
        $query = $this->connections[$name]->prepare('INSERT INTO `_fake_sql_owner` VALUES (?)');
        $query->execute([$this->nonce]);
        $this->owned[$name] = true;
    }

    private function selectConfiguration(string $name): void
    {
        config(['database.default' => 'mysql', 'database.connections.mysql' => array_replace(
            $this->configuration, ['database' => $name, 'url' => null]
        )]);
    }

    private function select(string $name): void
    {
        $this->selectConfiguration($name);
        $this->assertConfiguration($name);
        DB::purge('mysql');
        DB::connection('mysql')->setPdo($this->connections[$name]);
        DB::connection('mysql')->setReadPdo($this->connections[$name]);
    }

    private function assertOwned(string $name, bool $empty = false): void
    {
        $this->assertConfiguration($name);
        if (!isset($this->owned[$name]) || !isset($this->connections[$name])) {
            throw new RuntimeException('Scratch database is not owned by this invocation.');
        }
        $pdo = $this->connections[$name];
        if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $name
            || $pdo->query('SELECT nonce FROM `_fake_sql_owner`')->fetchAll(PDO::FETCH_COLUMN) !== [$this->nonce]) {
            throw new RuntimeException('Scratch database ownership changed; refusing destructive work.');
        }
        if ($empty && count($pdo->query('SHOW TABLES')->fetchAll()) !== 1) {
            throw new RuntimeException('Scratch database is not empty.');
        }
    }

    private function identifier(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    private function snapshot(string $name): array
    {
        $this->assertOwned($name);
        $pdo = $this->connections[$name];
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        sort($tables);
        $snapshot = [];
        foreach ($tables as $table) {
            if ($table === self::OWNER) {
                continue;
            }
            $identifier = $this->identifier($table);
            $rows = $pdo->query('SELECT * FROM ' . $identifier)->fetchAll(PDO::FETCH_ASSOC);
            usort($rows, fn ($left, $right) => strcmp(json_encode($left), json_encode($right)));
            $schema = $pdo->query('SHOW CREATE TABLE ' . $identifier)->fetch(PDO::FETCH_NUM)[1];
            // MySQL adds redundant CHARACTER SET clauses on re-import. COLLATE already fixes
            // that same character set; normalize only this equivalent spelling, not constraints.
            $schema = preg_replace('/ CHARACTER SET (\w+) (?=COLLATE \1_)/', ' ', $schema);
            $snapshot[$table] = [
                'schema' => $schema,
                'rows' => $rows,
            ];
        }
        return $snapshot;
    }

    private function inspect(array $snapshot): array
    {
        $populated = ['migrations', 'users', 'locations', 'rvm_machines', 'reward_items',
            'recycling_sessions', 'transactions', 'points_history', 'demo_points_history'];
        $fields = 0;
        $jsonFields = 0;
        foreach ($snapshot as $table => $data) {
            if ($data['rows'] && !in_array($table, $populated, true)) {
                throw new RuntimeException('Unexpected populated table: ' . $table);
            }
            foreach ($data['rows'] as $row) {
                foreach ($row as $column => $value) {
                    $fields++;
                    if ($value === null) {
                        continue;
                    }
                    if (preg_match('/@gmail|@rvm\.com|onrender|tidbcloud|https?:\/\/|@(?!example\.test\b)/i', $value)) {
                        throw new RuntimeException('Non-fixture contact/endpoint in ' . $table . '.' . $column);
                    }
                    if (in_array($column, ['phone', 'google_id', 'avatar_url', 'otp_code', 'otp_expires_at',
                        'remember_token', 'api_key_hash', 'kiosk_token', 'qr_token'], true)) {
                        throw new RuntimeException('Unexpected sensitive fixture field: ' . $table . '.' . $column);
                    }
                    if (str_starts_with($value, '{') || str_starts_with($value, '[')) {
                        json_decode($value, true, 512, JSON_THROW_ON_ERROR);
                        $jsonFields++;
                    }
                }
            }
        }
        $emails = array_column($snapshot['users']['rows'], 'email');
        sort($emails);
        if ($emails !== ['admin@example.test', 'demo@example.test', 'user1@example.test', 'user2@example.test']) {
            throw new RuntimeException('Unexpected fixture identities.');
        }
        foreach ($snapshot['users']['rows'] as $user) {
            if (!Hash::check('password', $user['password_hash'])) {
                throw new RuntimeException('Fixture password hash is not freshly generated for the local password.');
            }
        }
        return ['fields_checked' => $fields, 'json_values_checked' => $jsonFields,
            'fixture_password_hashes_checked' => 4, 'payouts_and_tokens' => 'empty'];
    }

    private function dump(array $snapshot): string
    {
        $sql = "-- Generated from current migrations and LocalFixtureSeeder; synthetic local data only.\n"
            . "-- Local passwords: password. No production records, tokens or payout accounts.\n"
            . "SET NAMES utf8mb4;\nSET @OLD_SQL_MODE=@@SQL_MODE;\n"
            . "SET SQL_MODE='NO_BACKSLASH_ESCAPES,NO_AUTO_VALUE_ON_ZERO';\n"
            . "SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS;\nSET FOREIGN_KEY_CHECKS=0;\n";
        foreach ($snapshot as $table => $data) {
            $sql .= "\n" . $data['schema'] . ";\n";
            foreach ($data['rows'] as $row) {
                $columns = implode(', ', array_map(fn ($column) => $this->identifier($column), array_keys($row)));
                // Readable fixture values; double apostrophes under the explicit SQL mode.
                // Nonempty binary/image tables are refused by inspect() before this point.
                $values = implode(', ', array_map(fn ($value) => $value === null ? 'NULL'
                    : "'" . str_replace("'", "''", $value) . "'", $row));
                $sql .= 'INSERT INTO ' . $this->identifier($table) . " ($columns) VALUES ($values);\n";
            }
        }
        return $sql . "\nSET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;\nSET SQL_MODE=@OLD_SQL_MODE;\n";
    }

    private function verifyLogin(): int
    {
        $count = 0;
        foreach (['admin', 'user1', 'user2', 'demo'] as $name) {
            $request = Illuminate\Http\Request::create('/api/auth/login', 'POST', [
                'email' => "$name@example.test", 'password' => 'password',
            ], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
            $response = app(App\Http\Controllers\AuthController::class)->login($request);
            if ($response->getStatusCode() !== 200 || !$response->getData(true)['success']) {
                throw new RuntimeException('Imported fixture login failed.');
            }
            $count++;
        }
        return $count;
    }
}

try {
    if ($argc !== 5) {
        throw new RuntimeException('Use export-fake-sql.ps1 with the exact scratch database pair.');
    }
    (new FakeSqlExport)->run(array_slice($argv, 1));
} catch (Throwable $error) {
    // Do not print connection strings, passwords, SQL payloads or login tokens on errors.
    fwrite(STDERR, 'Fake SQL export failed: ' . ($error instanceof PDOException
        ? 'Local database operation failed (SQLSTATE ' . $error->getCode() . ').' : $error->getMessage()) . PHP_EOL);
    exit(1);
}
