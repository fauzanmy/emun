<?php

declare(strict_types=1);

namespace Tests\Unit\Filters;

use App\Filters\RegistrationFilter;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Filters;

/**
 * @internal
 */
final class RegistrationFilterTest extends CIUnitTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		helper('url');

		// redirect()->route('login') needs the Shield routes.
		service('routes')->loadRoutes();
	}

	protected function tearDown(): void
	{
		setting()->flush();

		parent::tearDown();
	}

	public function testRegistrationIsOpenByDefault(): void
	{
		$this->assertNull((new RegistrationFilter())->before(service('request')));
	}

	public function testRequestsPassWhenRegistrationIsEnabled(): void
	{
		setting()->set('Site.enableRegistration', true);

		$this->assertNull((new RegistrationFilter())->before(service('request')));
	}

	public function testRequestsAreRedirectedToLoginWhenRegistrationIsClosed(): void
	{
		setting()->set('Site.enableRegistration', false);

		$response = (new RegistrationFilter())->before(service('request'));

		$this->assertInstanceOf(RedirectResponse::class, $response);
		$this->assertStringEndsWith('/login', $response->getHeaderLine('Location'));
		$this->assertSame('Registration is currently closed.', session('error'));
	}

	public function testFilterIsRegisteredForTheRegisterUri(): void
	{
		$config = new Filters();

		$this->assertSame(RegistrationFilter::class, $config->aliases['registration']);
		$this->assertContains('register', $config->filters['registration']['before']);
	}
}