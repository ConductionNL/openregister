<?php

/**
 * Unit tests for the remembered OpenAPI 3.1 meta-schema verdict.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/oas-validation/spec.md#requirement-performance-impact-of-validation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Service\Oas\OasMetaSchemaCheck;
use OCA\OpenRegister\Service\Oas\OasRequestValidator;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A document is judged once; the same document, meta-schema and app version
 * reuse the verdict, anything else is judged again.
 */
#[CoversClass(\OCA\OpenRegister\Service\Oas\OasMetaSchemaCheck::class)]
class OasMetaSchemaCheckTest extends TestCase {

	/**
	 * The validator, mocked.
	 *
	 * @var OasRequestValidator&MockObject
	 */
	private OasRequestValidator&MockObject $validator;

	/**
	 * What the in-memory cache holds.
	 *
	 * @var array<string, mixed>
	 */
	private array $stored = [];

	/**
	 * The app version the app manager reports.
	 *
	 * @var string
	 */
	private string $version = '2.2.0';

	/**
	 * Build the validator mock and reset the cache.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->validator = $this->createMock(OasRequestValidator::class);
		$this->stored    = [];
		$this->version   = '2.2.0';

	}//end setUp()

	/**
	 * A check over an in-memory distributed cache.
	 *
	 * @param bool $available Whether the cache factory has a cache.
	 *
	 * @return OasMetaSchemaCheck
	 */
	private function check(bool $available = true): OasMetaSchemaCheck {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => $this->stored[$key] ?? null);
		$cache->method('set')->willReturnCallback(
			function (string $key, mixed $value, int $ttl): bool {
				$this->assertSame(86400, $ttl);
				$this->stored[$key] = $value;
				return true;
			}
		);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn($available);
		$factory->method('createDistributed')->with('openregister_oas_meta_verdict')->willReturn($cache);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppVersion')->with('openregister')->willReturnCallback(fn (): string => $this->version);

		return new OasMetaSchemaCheck($factory, $apps);

	}//end check()

	/**
	 * The same document is judged once; the second ask returns the same findings.
	 *
	 * @return void
	 */
	public function testTheSameDocumentIsJudgedOnce(): void {
		$errors = [['path' => '/paths', 'message' => 'must be object']];
		$this->validator->expects($this->once())->method('validate')->willReturn($errors);

		$check = $this->check();
		$this->assertSame($errors, $check->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta']));
		$this->assertSame($errors, $check->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta']));
		// Another request (a new instance) reads the same verdict.
		$this->assertSame($errors, $this->check()->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta']));

	}//end testTheSameDocumentIsJudgedOnce()

	/**
	 * A valid document's empty verdict is remembered too.
	 *
	 * @return void
	 */
	public function testAnEmptyVerdictIsRemembered(): void {
		$this->validator->expects($this->once())->method('validate')->willReturn([]);

		$check = $this->check();
		$this->assertSame([], $check->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta']));
		$this->assertSame([], $check->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta']));

	}//end testAnEmptyVerdictIsRemembered()

	/**
	 * A changed document, a changed meta-schema or another app version is judged again.
	 *
	 * @return void
	 */
	public function testAnythingElseIsJudgedAgain(): void {
		$this->validator->expects($this->exactly(4))->method('validate')->willReturn([]);

		$check = $this->check();
		$check->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta']);
		$check->errors($this->validator, ['openapi' => '3.1.0', 'paths' => []], ['$id' => 'meta']);
		$check->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta-2']);
		$this->version = '2.3.0';
		$check->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta']);

	}//end testAnythingElseIsJudgedAgain()

	/**
	 * Without a cache every ask is judged.
	 *
	 * @return void
	 */
	public function testWithoutACacheEveryAskIsJudged(): void {
		$this->validator->expects($this->exactly(3))->method('validate')->willReturn([]);

		$check = $this->check(false);
		$check->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta']);
		$check->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta']);

		$bare = new OasMetaSchemaCheck();
		$this->assertSame([], $bare->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta']));

	}//end testWithoutACacheEveryAskIsJudged()

	/**
	 * An unreadable remembered value is judged again and overwritten.
	 *
	 * @return void
	 */
	public function testAnUnreadableEntryIsJudgedAgain(): void {
		$errors = [['path' => '/info', 'message' => 'required']];
		$this->validator->expects($this->exactly(3))->method('validate')->willReturn($errors);

		$check = $this->check();
		$check->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta']);
		$key = array_key_first($this->stored);

		$this->stored[$key] = '{"not":"a list"}';
		$this->assertSame($errors, $check->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta']));
		$this->stored[$key] = '[{"path":1}]';
		$this->assertSame($errors, $check->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta']));
		$this->assertSame($errors, json_decode((string)$this->stored[$key], true));

	}//end testAnUnreadableEntryIsJudgedAgain()

	/**
	 * A cache that throws is ignored: the document is judged.
	 *
	 * @return void
	 */
	public function testAFailingCacheIsIgnored(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willThrowException(new RuntimeException('redis gone'));
		$cache->method('set')->willThrowException(new RuntimeException('redis gone'));
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($cache);
		$this->validator->expects($this->once())->method('validate')->willReturn([]);

		$this->assertSame([], (new OasMetaSchemaCheck($factory, null))->errors($this->validator, ['openapi' => '3.1.0'], ['$id' => 'meta']));

	}//end testAFailingCacheIsIgnored()
}//end class
