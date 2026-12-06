<?php
// CLI only. Initial installation; permits resuming a partial empty schema.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors', '0');
ini_set('log_errors', '0');
try {
    $config = require (getenv('PORTAL_PRIVATE_DIR') ?: __DIR__).'/config.php';
    $db = new PDO('mysql:host='.$config['host'].';dbname='.$config['database'].';charset=utf8mb4',
        $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec("SET time_zone = '+00:00'");
    $expected = [
        'rubrics' => ['id','title','parent_id','sort_order','slug','description'],
        'authors' => ['id','name','slug','bio','avatar'],
        'articles' => ['id','title','lead','rub_id','author_id','content','date','updated_at','slug','cover','status'],
    ];
    $verify = function ($table) use ($db, $expected) {
        if (!isset($expected[$table])) { throw new RuntimeException('Unexpected table'); }
        $columns = $db->query('SHOW COLUMNS FROM '.$table)->fetchAll(PDO::FETCH_COLUMN);
        if ($columns !== $expected[$table]) { throw new RuntimeException('Unexpected columns'); }
        if ((int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn() !== 0) {
            throw new RuntimeException('Nonempty table');
        }
    };
    foreach ($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $verify($table);
        echo 'Existing empty table: '.$table.PHP_EOL;
    }
    $sql = file_get_contents(__DIR__.'/schema.sql');
    if ($sql === false) { throw new RuntimeException('Schema unavailable'); }
    foreach (explode(';', $sql) as $statement) {
        if (trim($statement) !== '') { $db->exec($statement); }
    }
    $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    sort($tables);
    if ($tables !== ['articles','authors','rubrics']) { throw new RuntimeException('Unexpected tables'); }
    foreach ($tables as $table) {
        $verify($table);
        echo $table.': 0 rows; columns verified'.PHP_EOL;
    }
    echo "SCHEMA_OK\n";
} catch (Throwable $e) {
    $code = $e instanceof PDOException ? ($e->errorInfo[1] ?? 0) : 0;
    fwrite(STDERR, "SCHEMA_FAILED: ".$code."\n");
    exit(1);
}
