<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
require PRIVATE_DIR.'/reader-auth-deps/vendor/autoload.php';
function check_reader(bool $ok):void {if(!$ok)throw new RuntimeException('Reader test failed');}
function rejects(callable $f):void {try{$f();}catch(Throwable){return;}throw new RuntimeException('Expected rejection');}
check_reader(reader_return('/?article=test-news&utm_source=x')==='/?article=test-news');
check_reader(reader_return('//evil.test/')==='/');
check_reader(reader_return('/?page=admin')==='/');
check_reader(reader_return('/?article[]=x')==='/');
check_reader(reader_return('/?feed=news')==='/?feed=news');
check_reader(reader_return('/auth/profile.php')==='/auth/profile.php');
check_reader(reader_return('/auth/exchange.php')==='/auth/exchange.php');
check_reader(reader_return('/auth/tokens.php')==='/auth/tokens.php');
check_reader(reader_return('/auth/code.php')==='/auth/code.php');
check_reader(reader_return('/auth/profile.php?x=y')==='/');
$key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
openssl_pkey_export($key,$private);$details=openssl_pkey_get_details($key);
$j=['keys'=>[['kty'=>'RSA','alg'=>'RS256','kid'=>'test','n'=>reader_b64($details['rsa']['n']),'e'=>reader_b64($details['rsa']['e'])]]];
$claims=['iss'=>READER_ISSUER,'aud'=>READER_CLIENT_ID,'sub'=>'OIDC-test-sub','id'=>123456789,'name'=>'Reader <test>','preferred_username'=>'test_user','picture'=>'https://cdn4.telesco.pe/file/test.jpg','iat'=>time(),'exp'=>time()+600];
$sign=fn($p)=>\Firebase\JWT\JWT::encode($p,$private,'RS256','test');
$p=reader_claims($sign($claims),$j);
check_reader($p['id']==='123456789'&&$p['subject']==='OIDC-test-sub'&&$p['username']==='test_user'&&$p['picture']==='https://cdn4.telesco.pe/file/test.jpg');
foreach([['aud'=>'another'],['iss'=>'https://evil.test'],['exp'=>time()-100],['iat'=>time()-1000],['id'=>null],['sub'=>null],['id'=>'invalid'],['id'=>4503599627370496]] as $bad)rejects(fn()=>reader_claims($sign(array_replace($claims,$bad)),$j));
rejects(fn()=>reader_claims(\Firebase\JWT\JWT::encode($claims,str_repeat('x',32),'HS256','test'),$j));
$parts=explode('.',$sign($claims));$parts[1]=reader_b64(json_encode(array_replace($claims,['id'=>42])));rejects(fn()=>reader_claims(implode('.',$parts),$j));
if(in_array('--db-temp',$argv??[],true)){
    $db=db();
    $db->exec('CREATE TEMPORARY TABLE portal_readers (telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,oidc_subject VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin UNIQUE,display_name VARCHAR(255),username VARCHAR(64),created_at DATETIME,last_login_at DATETIME,bot_contact_at DATETIME NULL) ENGINE=InnoDB');
    $schema=file_get_contents(__DIR__.'/../reader-network-schema.sql');
    $schema=str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$schema);
    $schema=preg_replace('/,\\s*FOREIGN KEY \\(telegram_user_id\\) REFERENCES portal_readers\\(telegram_user_id\\) ON DELETE CASCADE/','',$schema);
    $db->exec($schema);
    reader_register($db,$p);
    $id=$db->query('SELECT public_id FROM portal_reader_network')->fetchColumn();
    check_reader(is_string($id)&&preg_match('/^[a-f0-9]{32}$/D',$id)===1);
    $db->exec('UPDATE portal_reader_network SET show_contact=1');
    reader_register($db,$p);
    $row=$db->query('SELECT public_id,show_contact FROM portal_reader_network')->fetch();
    check_reader($row['public_id']===$id&&(int)$row['show_contact']===1);
    check_reader((int)$db->query('SELECT COUNT(*) FROM portal_reader_network')->fetchColumn()===1);
    echo "READER_AUTH_DB_TEST_OK\n";
}
echo "READER_AUTH_TEST_OK\n";
