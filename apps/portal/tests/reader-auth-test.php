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
echo "READER_AUTH_TEST_OK\n";
