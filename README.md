# smilecore/framework

Inti SmileCore: kernel aplikasi, container PSR-11, config, environment, HTTP (PSR-7/PSR-15),
routing, database/ORM, keamanan, session, cache, queue, notifikasi, audit, storage, view,
dan diagnostik. Package ini tidak memuat UI dan tidak bergantung pada `smilecore/cli`;
CLI, Bake, Auth, Aurora, dan generator adalah package terpisah di atasnya.

## Instalasi

```bash
composer require smilecore/framework
```

Kebutuhan: PHP ≥ 8.4.1 dengan ekstensi `pdo`, `pdo_mysql`, `mbstring`, `json`, `openssl`,
`fileinfo`, `session`, `hash`, `filter`, `ctype`, dan `tokenizer`. `doctor` memeriksa
daftar lengkapnya.

## Menjalankan aplikasi

`bootstrap/app.php` membuat `Application` dan mendaftarkan provider:

```php
<?php

use SmileCore\Foundation\Application;
use SmileCore\Http\HttpServiceProvider;

$app = new Application(dirname(__DIR__));
$app->register(new HttpServiceProvider($app));

return $app;
```

`public/index.php` mem-boot aplikasi lalu menyerahkan request ke `Kernel`:

```php
<?php

require __DIR__ . '/../vendor/autoload.php';

use GuzzleHttp\Psr7\ServerRequest;
use SmileCore\Http\Kernel;
use SmileCore\Http\ResponseEmitter;

$app = require __DIR__ . '/../bootstrap/app.php';
$app->boot();

$kernel = $app->container()->get(Kernel::class);
$response = $kernel->handle(ServerRequest::fromGlobals());

(new ResponseEmitter())->emit($response);
```

`boot()` bersifat idempotent dan gagal tertutup: config yang tidak valid melempar
`SmileCore\Exception\ConfigurationException`, bukan diam-diam memakai default.
Provider harus didaftarkan sebelum `boot()`; setelah boot daftar provider dibekukan.

## Isi package

| Namespace | Peran |
|---|---|
| `SmileCore\Foundation` | `Application`, `Paths`, `ServiceProvider`, `Version` |
| `SmileCore\Container` | Container PSR-11 dengan autowiring dan binding |
| `SmileCore\Config` | `Config` (dot-key, cast) dan `Loader` (`config/*.php`) |
| `SmileCore\Env` | Pembacaan `.env` dan environment aplikasi |
| `SmileCore\Http` | `Kernel`, `Pipeline`, `Response`, `Cookie`, `ResponseEmitter`, middleware |
| `SmileCore\Routing` | `Router`, `Route`, `RouteMatch`, `UrlGenerator` di atas FastRoute |
| `SmileCore\Database` | PDO, `QueryBuilder`, ORM (`Model`, `Builder`, `Collection`, `Relation`), schema, migration, seeder, factory, paginator |
| `SmileCore\Api` | Envelope JSON, `ApiRequest`, `ListQuery`, versi API, generator OpenAPI |
| `SmileCore\Security` | `Csrf`, `RateLimiter`, header keamanan, batas ukuran request |
| `SmileCore\Session` | `Session`, `SessionManager`, penyimpanan file/array |
| `SmileCore\Cache` | `Cache`, `CacheManager`, store array/file/database/redis |
| `SmileCore\Queue` | Driver sync/array/database, `Job`, `Worker` |
| `SmileCore\Notification` | Channel database/mail/webhook/FCM/WhatsApp, `Notifier`, `Notification` |
| `SmileCore\Audit` | `AuditLogger` dengan store file/database |
| `SmileCore\Storage` | `StorageManager`, disk lokal dan S3, upload tervalidasi |
| `SmileCore\View` | Engine template PHP native dan helper aman |
| `SmileCore\Validation` | `Validator`, `FormRequest`, `ValidationException` |
| `SmileCore\Event` | `EventDispatcher` PSR-14-style dengan listener/subscriber |
| `SmileCore\Diagnostics` | `Doctor`, `Check`, `Report` untuk `php smile doctor` |
| `SmileCore\Exception` | Hierarki exception dan `Handler` laporan produksi |

## Titik ekstensi

- **ServiceProvider** — `register()` hanya mengikat ke container; `boot()` boleh
  me-resolve service. Urutan: semua `register()` dulu, lalu semua `boot()`.
- **Middleware** — PSR-15 global (urutan di `config/http.php`) dan per-route
  (`->middleware(...)`). Middleware berargumen memakai `MiddlewareWithArgument`.
- **Event** — daftarkan listener/subscriber lewat `EventServiceProvider`; dispatcher
  meneruskan event ke listener tanpa menghentikan request.
- **Driver** — cache, queue, mail, notifikasi, dan storage dipilih lewat config;
  implementasi baru cukup memenuhi interface package (`Store`, `QueueDriver`, `Mailer`,
  `NotificationChannel`, `WebhookSender`).

## Test

```bash
SMILE_TEST_DB_PASSWORD=root vendor/bin/phpunit
vendor/bin/phpstan analyse --no-progress --memory-limit=512M
vendor/bin/php-cs-fixer fix --dry-run --diff
```

## Dokumentasi

- API PHP publik dan kebijakan BC: [`docs/api-php.md`](../../docs/api-php.md).
- Arsitektur dan aturan pengembangan: [`docs/architecture/blueprint.md`](../../docs/architecture/blueprint.md).
- REST API dan OpenAPI: [`docs/api.md`](../../docs/api.md).
