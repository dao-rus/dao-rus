<?php
declare(strict_types=1);
http_response_code(404);
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
?><!doctype html>
<html lang="ru"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>404 — Страница не найдена | Русь</title>
<link rel="icon" type="image/svg+xml" href="/rus-favicon.svg?v=4">
<link rel="stylesheet" href="/style.css">
<style>
.error-main{min-height:70vh;display:grid;place-items:center;text-align:center;padding:48px 28px}
.error-panel{max-width:620px}
.error-number{font:clamp(5rem,16vw,10rem)/1 Georgia,serif;color:#a18450;margin:0}
.error-panel h1{font-size:clamp(1.8rem,5vw,2.8rem);margin:16px 0}
.error-panel p{margin:12px 0}
.error-panel .hero-link{margin-top:18px}
.error-nav{justify-content:center;margin-top:20px}
</style>
</head><body>
<header><div class="wrap head"><a class="brand" href="/"><img src="/rus-logo.svg?v=4" alt="Русь" width="172" height="52"></a><a class="core-link" href="/?page=join">Вступить в ДАО</a></div></header>
<main class="wrap error-main"><section class="error-panel" aria-labelledby="error-title">
<p class="error-number" aria-hidden="true">404</p>
<h1 id="error-title">Страница не найдена</h1>
<p>Возможно, адрес указан неверно, страница была перемещена или больше не существует.</p>
<a class="hero-link" href="/">Вернуться на главную</a>
<nav class="error-nav" aria-label="Другие разделы"><a href="/auth/code.php">Кодекс ДАО Русь</a><a href="/auth/profile.php">Ядро</a></nav>
</section></main>
<footer><div class="wrap footer-inner"><a href="/"><img src="/rus-logo.svg?v=4" alt="Русь"></a><span>Децентрализованная автономная организация Русь</span></div></footer>
</body></html>
