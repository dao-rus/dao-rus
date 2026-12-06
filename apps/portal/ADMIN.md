# Админка — первый MVP

- Код: admin/index.php, lib.php, style.css, editor.js.
- Сервер: PHP 8.2, PDO MySQL, DOM, mbstring, GD с WebP.
- Конфигурация подключения уже вне webroot: private/rus-portal/config.php.
- Учётная запись редактора: один пароль, хранится только хеш в private/rus-portal/admin.php.
- Для создания пароля после копирования setup-admin.php в private/rus-portal выполнить из PowerShell:
  ssh -t <portal-ssh> 'php /var/www/<account>/data/private/rus-portal/setup-admin.php'
  Пароль вводится в терминале без отображения. Не передавать его через чат.
- Первые тесты: php tests/admin-test.php; php -l для каждого PHP-файла; node --check admin/editor.js.
- Перед выпуском: проверить фактический HTTPS PHP-окружения, вход/выход, CSRF, загрузку WebP, CRUD и циклы рубрик в браузере; настроить запрет исполнения скриптов в uploads на сервере. Не выкладывать конфигурацию, установщик и тесты в webroot.
- Публичные шаблоны, полноценный предпросмотр статьи и редиректы 301 — последующие задачи. ЧПУ существующих публичных страниц пока заблокированы от изменения.
- Папка staging находится вне webroot. Не публиковать без согласования.
