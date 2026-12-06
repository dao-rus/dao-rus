<?php
declare(strict_types=1);
// Editorial settings are not secrets, but only authenticated admin can write them.
function site_settings_path(): string { return PRIVATE_DIR.'/site-settings.json'; }

function site_settings(?string $path=null): array {
    $path ??= site_settings_path();
    $defaults=['slogan'=>'','subtitle'=>''];
    if (!is_file($path)) return $defaults;
    $raw=file_get_contents($path);
    if ($raw===false) throw new RuntimeException('Cannot read site settings');
    $data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('Invalid site settings');
    foreach ($defaults as $key=>$value) {
        if (isset($data[$key]) && is_string($data[$key])) $defaults[$key]=$data[$key];
    }
    return $defaults;
}

function save_site_settings(array $input, ?string $path=null): void {
    $path ??= site_settings_path();
    $data=[];
    foreach (['slogan'=>200,'subtitle'=>600] as $key=>$limit) {
        $value=$input[$key]??'';
        if (!is_string($value)||!mb_check_encoding($value,'UTF-8')) throw new InvalidArgumentException('Некорректный текст.');
        $value=trim(str_replace(["\r\n","\r"],"\n",$value));
        if (mb_strlen($value,'UTF-8')>$limit) throw new InvalidArgumentException('Превышена допустимая длина текста.');
        $data[$key]=$value;
    }
    $json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
    $tmp=tempnam(dirname($path),'.settings-');
    if ($tmp===false) throw new RuntimeException('Cannot create settings file');
    try {
        if (!chmod($tmp,0600)||file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$path))
            throw new RuntimeException('Cannot save site settings');
    } finally { if (is_file($tmp)) unlink($tmp); }
}
