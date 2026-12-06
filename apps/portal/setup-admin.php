<?php
declare(strict_types=1);
// Run interactively over SSH, outside the public directory.
if (PHP_SAPI !== 'cli' || !stream_isatty(STDIN)) { exit("Interactive terminal required.\n"); }
$target=(getenv('PORTAL_PRIVATE_DIR') ?: __DIR__).'/admin.php';
if (file_exists($target)) { exit("Admin already configured. No changes.\n"); }
function secret(string $prompt): string {
    fwrite(STDOUT,$prompt);
    system('stty -echo',$status);
    if ($status!==0) throw new RuntimeException('Cannot disable terminal echo');
    try { $line=fgets(STDIN); if ($line===false) throw new RuntimeException('Input ended'); return rtrim($line,"\r\n"); }
    finally { system('stty echo'); fwrite(STDOUT,PHP_EOL); }
}
try {
    $pass=secret('New admin password (at least 12 characters): ');
    if (strlen($pass)<12 || strlen($pass)>72 || str_contains($pass,"\0")) throw new RuntimeException('Use 12 to 72 bytes.');
    if ($pass!==secret('Repeat password: ')) throw new RuntimeException('Passwords do not match.');
    $hash=password_hash($pass,PASSWORD_DEFAULT); unset($pass);
    umask(0077);
    $f=fopen($target,'x');
    if (!$f) throw new RuntimeException('Config already exists or is inaccessible');
    $data="<?php\nreturn ".var_export(['hash'=>$hash],true).";\n";
    if (fwrite($f,$data)!==strlen($data)) { fclose($f); unlink($target); throw new RuntimeException('Write failed'); }
    fclose($f); chmod($target,0600);
    echo "Admin configured.\n";
} catch(Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL); exit(1); }
