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

# Run unit and integration suites in sequence
composer test:unit && composer test:integration

# By directory or file
vendor/bin/phpunit tests/unit/Libraries/Storage
vendor/bin/phpunit tests/integration/ItemFiles/ItemFileUploaderAttachmentTest.php

# By class or method name
vendor/bin/phpunit --filter ItemFileUploader
```

Feature tests exercise HTTP behavior, including dashboard workflows and authorization.

## Database-backed integration tests

When PHPUnit runs in the `testing` environment, the database configuration switches its default group to `tests`. The repository configuration currently defaults this group to in-memory SQLite. Override it in the local `.env` when running integration tests against another database. Supported environment overrides include `database.tests.hostname`, `database.tests.database`, `database.tests.username`, `database.tests.password`, `database.tests.DBDriver`, `database.tests.DBPrefix`, and `database.tests.port`.

Use a dedicated disposable database only. Integration tests run migrations and may create, truncate, or drop tables. Never point the test group at production, the demo database, or a database containing data that must be preserved.

The dashboard user-creation feature test exercises account activation, which uses row-level locking (`SELECT ... FOR UPDATE`). Run the Feature suite with a dedicated MySQL/MariaDB test database; SQLite is not supported for this test.

### MySQL / MariaDB

For a local MySQL or MariaDB test database, create a dedicated database (for example, `emun_test`) and configure the `tests` connection in `.env`:

```ini
database.tests.hostname = localhost
database.tests.database = emun_test
database.tests.username = emun_test
database.tests.password = your-test-password
database.tests.DBDriver = MySQLi
database.tests.DBPrefix =
database.tests.port = 3306
```

Keep `database.tests.DBPrefix` empty. Current application migrations contain raw SQL statements that refer to table names without a prefix, so a non-empty prefix is not supported by this migration set. Do not use the demo database (for example, `emun_demo`) for automated tests.

The `tests` group in `app/Config/Database.php` remains the repository default; local `.env` overrides let each developer use a disposable MariaDB/MySQL database without committing credentials or changing the shared default configuration.

### PostgreSQL

A PostgreSQL test connection can be configured through `.env` as follows:

```ini
database.tests.hostname = localhost
database.tests.database = emun_test
database.tests.username = emun_test
database.tests.password = your-test-password
database.tests.DBDriver = Postgre
database.tests.DBPrefix =
database.tests.port = 5432
```

The current migration set has not been validated against PostgreSQL by the test run documented here. Keep the prefix empty because raw SQL migration statements use unprefixed table names.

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
