# AGENTS.md

A Symfony application. `composer.json` gives the PHP and Symfony versions, and `symfony.lock` lists
the Flex recipes that ran.

## Configuration

- `config/reference.php` describes every option of the installed bundles. It's generated when the
  container is rebuilt in debug mode, and not in git. Read it instead of guessing an option.
- `.env*` files are not in git. `env-example` is the committed template, and a dev `composer install`
  copies it to `.env` when there is none. Machine-specific values and secrets go in `.env.local`.
- After `composer require`, copy any new `.env` block to `env-example`, and check what the Flex recipe
  did to `phpunit.dist.xml`.
- Prefer attributes to YAML: `#[Route]`, `#[AsCommand]`, `#[AsEventListener]`, `#[Autowire]`.
- Database access goes through `weatherUSA\PHPUtil\MyPDO`, which is autowired. There is no Doctrine.

## Errors

- Throw; don't build error responses in controllers. `App\Controller\ErrorController` turns
  exceptions into JSON or HTML, set by `app.error_format` in `config/services.yaml`.
- Use HTTP exceptions such as `NotFoundHttpException` to set the status code. In JSON, any other
  exception is a 400 unless its code is a known HTTP error status. PDO, PHP, Twig and mailer errors,
  and exceptions caused by them, are always 500.

## Working on it

- In dev, read `var/log/dev.log` and `/_profiler` before changing code.
- Run the tests with `composer test`. Extend `KernelTestCase` to test services.
- Code style: PSR-12 with Allman braces and tabs in PHP, `snake_case` local variables.
