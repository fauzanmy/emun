# Running Application Tests

Emun uses PHPUnit 10 for its automated test suite. Install the project dependencies, including development dependencies, before running tests:

```bash
composer install
```

The PHPUnit version is constrained in `composer.json` (`phpunit/phpunit: ^10.5.16`).

## Run the test suite

From the repository root:

```bash
vendor/bin/phpunit
```

To run a specific test file or directory:

```bash
vendor/bin/phpunit tests/unit/Libraries/Storage/LocalStorageTest.php
vendor/bin/phpunit tests/unit/Libraries/Storage
```

The root `phpunit.xml.dist` file configures the test bootstrap, test suite, and output locations. PHPUnit writes its cache and reports beneath `build/`.

## Current automated test coverage

The current automated tests include:

- `tests/unit/HealthTest.php`: basic application health/configuration checks.
- `tests/unit/Libraries/Storage/LocalStorageTest.php`: local filesystem storage behavior.
- `tests/unit/Libraries/Storage/S3StorageTest.php`: S3 storage validation and behavior.
- `tests/unit/Libraries/Storage/S3StorageMetadataTest.php`: S3 object metadata operations.
- `tests/unit/Libraries/Storage/S3StorageOperationsTest.php`: S3 object operations using the AWS SDK test facilities.
- `tests/unit/Libraries/Storage/StorageManagerTest.php`: storage disk resolution and manager behavior.
- `tests/unit/Libraries/Storage/StorageServiceTest.php`: CodeIgniter storage service integration.
- `tests/database/ExampleDatabaseTest.php`: the CodeIgniter database test example.

The S3 unit tests use test/mocked SDK behavior; they do not replace an integration test against a real S3-compatible service.

The current suite does not provide complete automated regression coverage for dashboard upload/edit/delete flows, thumbnail visibility synchronization, the installation wizard, or full application runtime behavior on both MySQL/MariaDB and PostgreSQL. Run the manual regression checks for those areas before release or merge.

## Database tests

The database test group is separate from the application's default database connection. Configure the `tests` group in `app/Config/Database.php` or provide the corresponding `database.tests.*` environment values.

Use a dedicated disposable test database. Database tests may create, modify, or remove tables and records. Never point the test group at a production database or a database containing data that must be preserved.

The project supports MySQL/MariaDB through the `MySQLi` driver and PostgreSQL through the `Postgre` driver. Set `database.tests.DBDriver` to the driver being tested and configure the matching host, database, username, password, and port. For example:

MySQL/MariaDB:

```ini
database.tests.hostname = localhost
database.tests.database = emun_test
database.tests.username = emun_test
database.tests.password =
database.tests.DBDriver = MySQLi
database.tests.port = 3306
database.tests.DBPrefix = tests_
```

PostgreSQL:

```ini
database.tests.hostname = localhost
database.tests.database = emun_test
database.tests.username = emun_test
database.tests.password =
database.tests.DBDriver = Postgre
database.tests.port = 5432
database.tests.DBPrefix = tests_
```

Run the database test separately when validating a particular database driver:

```bash
vendor/bin/phpunit tests/database
```

## Code coverage

Code coverage requires Xdebug with coverage mode enabled. For example:

```bash
XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-text
```

Consult the [PHPUnit documentation](https://docs.phpunit.de/) and the [CodeIgniter 4 testing guide](https://codeigniter.com/user_guide/testing/index.html) for additional PHPUnit and framework testing features.
