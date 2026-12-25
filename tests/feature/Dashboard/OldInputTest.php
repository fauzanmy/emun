<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ItemFeatureFixtures;

/**
 * Forms shown again after a failed validation keep the submitted values:
 * escaped exactly once, and with nothing lost.
 *
 * @internal
 */
final class OldInputTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use FeatureTestTrait;
	use AuthenticationTesting;
	use ItemFeatureFixtures;

	private const POST = [
		'title'           => 'R&D "notes"',
		'slug'            => 'r&d',
		'tags'            => 'R&D, Q&A',
		'name'            => 'R&D',
		'username'        => 'a&b',
		'email'           => 'a&b@example.test',
		'metadata_schema' => 'thesis',
		'metadata'        => [
			'faculty'  => 'Arts & Letters',
			'copies'   => '3',
			'creators' => [['name' => 'Smith & Co']],
		],
	];

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private User $admin;

	protected function setUp(): void
	{
		parent::setUp();
		$this->setUpItemFixtures();
		$this->admin = $this->createUser('superadmin');
	}

	protected function tearDown(): void
	{
		$this->tearDownItemFixtures();
		parent::tearDown();
	}

	public function testItemCreateKeepsSchemaMetadataAndTags(): void
	{
		$this->assertItemForm($this->page('dash/items/create'));
	}

	public function testItemEditKeepsSchemaMetadataAndTags(): void
	{
		$id = $this->createItem((int) $this->admin->id);

		$this->assertItemForm($this->page("dash/items/{$id}/edit"));
	}

	public function testTagAndUserFormsEscapeOnce(): void
	{
		$tagId = $this->createTag('Physics');

		foreach (['dash/tags/create', "dash/tags/{$tagId}/edit"] as $uri) {
			$this->assertStringContainsString('value="R&amp;D"', $this->page($uri), $uri);
		}

		$body = $this->page('dash/users/create');
		$this->assertStringContainsString('value="a&amp;b"', $body);
		$this->assertStringContainsString('value="a&amp;b@example.test"', $body);
	}

	public function testStoredValuesAreEscapedOnEditPages(): void
	{
		$payload = '"><script>alert(1)</script>';
		$itemId  = $this->createItem((int) $this->admin->id, ['title' => $payload, 'description' => '</textarea>' . $payload]);
		$tagId   = $this->createTag('Physics');
		$this->db->table('tags')->where('id', $tagId)->update(['name' => $payload]);

		foreach (["dash/items/{$itemId}/edit", "dash/tags/{$tagId}/edit"] as $uri) {
			$body = $this->page($uri, []);
			$this->assertStringNotContainsString('<script>alert(1)', $body, $uri);
			$this->assertStringContainsString('&lt;script&gt;alert(1)', $body, $uri);
		}
	}

	private function assertItemForm(string $body): void
	{
		$this->assertStringContainsString('value="R&amp;D &quot;notes&quot;"', $body);
		$this->assertStringContainsString('value="r&amp;d"', $body);
		$this->assertStringContainsString('value="R&amp;D, Q&amp;A"', $body);
		$this->assertStringContainsString('value="Arts &amp; Letters"', $body);
		$this->assertStringContainsString('value="Smith &amp; Co"', $body);
		$this->assertMatchesRegularExpression('/name="metadata\[copies\]"[^>]*value="3"/', $body);
		$this->assertMatchesRegularExpression('/value="thesis"\s+selected/', $body);
		$this->assertStringNotContainsString('&amp;amp;', $body);
	}

	/**
	 * @param array<string, mixed> $post Previous submission, as withInput() flashes it
	 */
	private function page(string $uri, array $post = self::POST): string
	{
		Services::resetSingle('renderer');

		if (auth()->loggedIn()) {
			auth()->logout();
		}

		$session = $post === [] ? [] : ['_ci_old_input' => ['get' => [], 'post' => $post]];
		$result  = $this->actingAs($this->admin)->withSession(array_merge($_SESSION ?? [], $session))->get($uri);

		$this->assertSame(200, $result->response()->getStatusCode(), $uri);

		return (string) $result->response()->getBody();
	}
}
