# Symfony PHP Framework Skeleton Application

A minimal Symfony 8.2 skeleton application with custom PDO database abstraction and Twig templates.
Includes sane defaults for several config files, saving time on pitfalls with modern RHEL servers and confusing documentation.

## Installation

1. **Install dependencies:**
   ```bash
   composer install
   ```

2. **Configure environment:**
   In development, Composer copies `env-example` to `.env` if there is no `.env` yet. `.env*` files are
   not in git. Put this machine's values in `.env.local`:
   ```env
   APP_SECRET=output_of_openssl_rand_hex_32
   DATABASE_DRIVER=mysql
   DATABASE_HOST=localhost
   DATABASE_USER=your_user
   DATABASE_PASS=your_password
   DATABASE_DB=your_database
   DATABASE_SSL=false
   ```

   `DATABASE_SSL=on` requires an encrypted connection and fails if the server has no TLS. For MySQL, set
   `DATABASE_SSL_CA` to a CA file to check the server's certificate as well.

   If the app is behind a load balancer or proxy on another host, add its address to `TRUSTED_PROXIES`.

3. **Initialize database schema:**
   ```bash
   composer setup-db
   ```
   
   This creates the `sessions` table required for PdoSessionHandler. Skip it if you use file sessions.

### Production

Create the config before installing. Without `APP_ENV=prod` the app runs in dev mode, with the profiler open.

```bash
cp env-example .env
vi .env.local    # APP_ENV=prod, APP_SECRET and the database settings
composer install --no-dev -o
```

### Adding packages

Flex writes a package's new variables to `.env`, which isn't in git. Copy them to `env-example`, and check
what the recipe did to `phpunit.dist.xml`.

## Usage

### Development Server
```bash
symfony serve
# or
php -S localhost:8000 -t public/
```

### Clear Cache
```bash
composer cache-clear
```

## Environment Configuration

Sessions use PHP's own handler, normally files, in every environment. To store them in the database, run
`composer setup-db` and set the handler in `config/packages/framework.yaml`:

```yaml
when@prod:
    framework:
        session:
            handler_id: Symfony\Component\HttpFoundation\Session\Storage\Handler\PdoSessionHandler
```

Clear the cache afterward.

## Error Handling

`App\Controller\ErrorController` handles every uncaught exception. Set `app.error_format` in
`config/services.yaml` to match the app:

| Value | App type | Response |
|---|---|---|
| `auto` | Hybrid (default) | JSON for paths in `app.error_json_paths` and requests that ask for JSON, HTML for the rest |
| `json` | JSON API | Always JSON |
| `html` | Web app | Always HTML |

- **JSON:** `{"errors":true,"msg":"...","code":404}`. HTTP exceptions keep their status, system errors
  are 500, and other exceptions use their own code if it's a known HTTP error status, otherwise 400.
- **HTML:** Symfony's debug page when debug is on, otherwise `templates/error/exception.html.twig`. Anything
  that isn't an HTTP exception is a 500. Preview the page in dev at `/_error/404`.
- System errors are PDO, PHP, Twig and mailer errors, and any exception caused by one. Their messages are
  replaced with "Internal Server Error" outside dev, except in HTTP exceptions. Other exception messages reach JSON clients as written, so keep internal details out of them.

## Logging

Production logs go to the PHP error log as plain text with stack traces. They are written only when a request
logs a warning or worse, together with the messages leading up to it. 404 and 405 errors aren't logged. `staging` logs the same way.
For any other environment name, add a line to `config/packages/monolog.yaml`, or it logs nothing. Containers
can switch to stderr there too.

## Features

- Symfony 8.2 with PHP 8.4+
- Custom MyPDO database abstraction layer
- Twig templates
- JSON, HTML or hybrid error responses
- Database-backed session option
- Web Debug Toolbar & Symfony Profiler in development

## Tests

```bash
composer test
```

## Changes from 7.4

- **PHP templates are gone.** `symfony/templating` ended with Symfony 6 and doesn't install with 8.x, so
  `nyrodev/php-template-bundle`, `PhpEngineWebTemplate` and `DateFormatter` went with it. Use Twig, or stay on
  the `7.4` branch.
- The hello pages and routes are gone.
- PHP 8.4 is required, along with `ext-pdo` and `ext-pdo_mysql`.
- `ErrorController` now runs in dev too, and does JSON as well as HTML.
- `MyPDOStatement` lost its PHP 7 branch, and `fetchAll()` has PDO's own signature.
- `MyPDO` has `setField()`, `setFields()`, `placeholdersForSqlIn()` and `keysToPlaceholders()`. Connection
  failures have code 500, so JSON clients don't get a 400, and the log names the host.
- `DATABASE_SSL` now works. It had no effect on MySQL, and PostgreSQL always required TLS whatever it said.
- `TRUSTED_PROXIES` defaults to `127.0.0.1` only, session cookies are Secure on HTTPS, and `staging` logs like prod.
- Production logs go to the PHP error log instead of JSON on stderr, starting at warning.
- `composer.lock`, `symfony.lock` and `bin/console` are in git. `config/reference.php` is generated and no longer is.
