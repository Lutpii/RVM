<?php

// Pester utility: it can create/probe/drop only its own sentinel database in the exact pair.
[$script, $action, $name, $nonce] = $argv;
if (!in_array($name, ['rvm_db_test_fake_export', 'rvm_db_test_fake_import'], true)
    || !in_array($action, ['create', 'probe', 'drop', 'absent'], true) || !preg_match('/^[a-z0-9-]+$/', $nonce)) {
    throw new RuntimeException('Unsafe scratch test arguments.');
}
$port = getenv('DB_PORT') ?: '3306';
if (!ctype_digit($port)) {
    throw new RuntimeException('Unsafe test port.');
}
$pdo = new PDO('mysql:host=127.0.0.1;port=' . $port . ';charset=utf8mb4',
    getenv('DB_USERNAME') === false ? 'root' : getenv('DB_USERNAME'), getenv('DB_PASSWORD') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($action === 'absent') {
    $query = $pdo->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
    $query->execute([$name]);
    if ((int) $query->fetchColumn() !== 0) {
        throw new RuntimeException('Scratch database still exists.');
    }
} elseif ($action === 'create') {
    // No IF NOT EXISTS: a database not created by this test must remain untouched.
    $pdo->exec("CREATE DATABASE `$name`");
    $pdo->exec("CREATE TABLE `$name`.`pester_sentinel` (nonce varchar(100) NOT NULL)");
    $pdo->prepare("INSERT INTO `$name`.`pester_sentinel` VALUES (?)")->execute([$nonce]);
} else {
    $owned = $pdo->query("SELECT nonce FROM `$name`.`pester_sentinel`")->fetchAll(PDO::FETCH_COLUMN);
    if ($owned !== [$nonce]) {
        throw new RuntimeException('Test does not own the scratch database.');
    }
    if ($action === 'drop') {
        $pdo->exec("DROP DATABASE `$name`");
    }
}
echo "ok\n";
