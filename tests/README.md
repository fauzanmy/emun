# Emun automated tests

Emun uses PHPUnit 10.5 with the CodeIgniter 4 testing bootstrap.

Install development dependencies:

```bash
composer install
```

## Test layers

- **Unit** (`tests/unit`): test a class or small unit in isolation. Keep tests fast and independent from a real database, network, or external service.
- **Integration** (`tests/integration`): verify collaboration between application components, database models/migrations, and filesystem adapters.
- **Feature** (`tests/feature`): exercise application behavior through HTTP requests, including status codes, redirects, response content, and authorization.

Shared test helpers, factories, fixtures, and traits belong in `tests/_support`, not in a test suite.

## Run tests

```bash
# All configured suites
vendor/bin/phpunit

# By layer
vendor/bin/phpunit --testsuite Unit
vendor/bin/phpunit --testsuite Integration
vendor/bin/phpunit --testsuite Feature

# By directory or file
vendor/bin/phpunit tests/unit/Libraries/Storage
vendor/bin/phpunit tests/integration/ItemFiles/ItemFileUploaderAttachmentTest.php

# By class or method name
vendor/bin/phpunit --filter ItemFileUploader
```

Feature is an intentionally empty suite until HTTP regression tests are added.

## Database-backed integration tests

The database configuration switches its default group to `tests` when PHPUnit runs in the `testing` environment. The `tests` group defaults to in-memory SQLite. Configure it in `app/Config/Database.php` or through environment overrides such as `database.tests.hostname`, `database.tests.database`, `database.tests.username`, `database.tests.password`, `database.tests.DBDriver`, and `database.tests.port`.

Use a dedicated disposable database only. Some tests truncate tables, run migrations, and create or drop tables. Never point the test group at production or a database containing data that must be preserved.

MySQL/MariaDB example:

```ini
database.tests.hostname = localhost
database.tests.database = emun_test
database.tests.username = emun_test
database.tests.password =
database.tests.DBDriver = MySQLi
database.tests.port = 3306
database.tests.DBPrefix = tests_
```

PostgreSQL example:

```ini
database.tests.hostname = localhost
database.tests.database = emun_test
database.tests.username = emun_test
database.tests.password =
database.tests.DBDriver = Postgre
database.tests.port = 5432
database.tests.DBPrefix = tests_
```

## Coverage

Code coverage requires a coverage driver such as Xdebug or PCOV.

With Xdebug:

```bash
XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-text
```

Without a coverage driver, PHPUnit can still execute the tests, but it reports that no code coverage driver is available. This repository configures `failOnWarning="true"` in `phpunit.xml.dist`, so that runner warning makes the PHPUnit process return a non-zero exit code even when all test cases pass. Install/configure a coverage driver when you need a clean test command and coverage reports.

JUnit, TestDox, coverage reports, and PHPUnit cache are written under `build/`.

## Current boundaries

S3 unit tests use test doubles or mocked SDK behavior; they do not prove that credentials, bucket policies, or a live S3-compatible endpoint work. HTTP feature coverage for dashboard upload/download, authentication, per-file access control, and installer flows should be added as these contracts stabilize.
