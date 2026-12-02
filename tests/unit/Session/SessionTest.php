<?php

declare(strict_types=1);

namespace Tests\Unit\Session;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class SessionTest extends CIUnitTestCase
{
    public function testSessionStoresAndRetrievesValues(): void
    {
        $session = service('session');

        $session->set('logged_in', 123);

        $this->assertSame(123, $session->get('logged_in'));
    }
}
