<?php

/**
 * Unit tests for ReportJsonCache: keeping json report renders per reader, template and period.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Reporting\ReportJsonCache;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The key separates readers, templates and periods; a missing or failing backend only costs a recount.
 */
#[CoversClass(ReportJsonCache::class)]
#[UsesClass(ReportPeriod::class)]
final class ReportJsonCacheTest extends TestCase {

	private function session(?string $reader): IUserSession {
		$session = $this->createMock(IUserSession::class);
		if ($reader === null) {
			$session->method('getUser')->willReturn(null);
			return $session;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($reader);
		$session->method('getUser')->willReturn($user);
		return $session;
	}

	private function cache(?ICache $backend, ?string $reader = 'alice', ?LoggerInterface $logger = null): ReportJsonCache {
		$factory = $this->createMock(ICacheFactory::class);
		if ($backend === null) {
			$factory->method('createDistributed')->willThrowException(new \RuntimeException('no cache'));
		} else {
			$factory->method('createDistributed')->willReturn($backend);
		}

		return new ReportJsonCache($factory, $this->session($reader), $logger ?? $this->createMock(LoggerInterface::class));
	}

	private function period(string $from = '2026-01-01', string $to = '2026-12-31'): ReportPeriod {
		return new ReportPeriod(from: $from, to: $to);
	}

	public function testTheKeyDiffersPerReaderTemplateAndPeriod(): void {
		$backend = $this->createMock(ICache::class);
		$template = ['id' => 't1', 'sections' => [['key' => 'cases']]];
		$alice = $this->cache($backend, 'alice')->key(template: $template, period: $this->period());

		$this->assertSame($alice, $this->cache($backend, 'alice')->key(template: $template, period: $this->period()));
		$this->assertNotSame($alice, $this->cache($backend, 'bob')->key(template: $template, period: $this->period()));
		$this->assertNotSame($alice, $this->cache($backend, null)->key(template: $template, period: $this->period()));
		$this->assertNotSame($alice, $this->cache($backend, 'alice')->key(template: ['id' => 't1', 'sections' => []], period: $this->period()));
		$this->assertNotSame($alice, $this->cache($backend, 'alice')->key(template: $template, period: $this->period(to: '2026-06-30')));

		$sevenAm = ReportPeriod::lastHours(end: new \DateTimeImmutable('2026-11-13T07:00:00Z'), hours: 24);
		$eightAm = ReportPeriod::lastHours(end: new \DateTimeImmutable('2026-11-13T08:00:00Z'), hours: 24);
		$this->assertNotSame(
			$this->cache($backend, 'alice')->key(template: $template, period: $sevenAm),
			$this->cache($backend, 'alice')->key(template: $template, period: $eightAm)
		);
	}

	public function testARenderIsKeptForTheCacheLifetimeAndReadBack(): void {
		$store = [];
		$backend = $this->createMock(ICache::class);
		$backend->expects($this->once())->method('set')->willReturnCallback(function (string $key, mixed $value, int $ttl) use (&$store): bool {
			$this->assertSame(ReportJsonCache::CACHE_TTL, $ttl);
			$store[$key] = $value;
			return true;
		});
		$backend->method('get')->willReturnCallback(function (string $key) use (&$store): mixed {
			return ($store[$key] ?? null);
		});
		$cache = $this->cache($backend);

		$cache->set(key: 'k', document: ['version' => 1, 'sections' => []]);

		$this->assertSame(['version' => 1, 'sections' => []], $cache->get(key: 'k'));
		$this->assertNull($cache->get(key: 'other'));
	}

	public function testAnEntryThatIsNotAJsonObjectIsAMiss(): void {
		$backend = $this->createMock(ICache::class);
		$backend->method('get')->willReturnMap([['number', 42], ['text', '"just text"'], ['broken', '{not json']]);
		$cache = $this->cache($backend);

		$this->assertNull($cache->get(key: 'number'));
		$this->assertNull($cache->get(key: 'text'));
		$this->assertNull($cache->get(key: 'broken'));
	}

	public function testAFailingBackendReadIsAMiss(): void {
		$backend = $this->createMock(ICache::class);
		$backend->method('get')->willThrowException(new \RuntimeException('down'));

		$this->assertNull($this->cache($backend)->get(key: 'k'));
	}

	public function testAFailingBackendWriteIsLoggedAndSwallowed(): void {
		$backend = $this->createMock(ICache::class);
		$backend->method('set')->willThrowException(new \RuntimeException('full'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('could not keep a render'));

		$this->cache($backend, 'alice', $logger)->set(key: 'k', document: ['version' => 1]);
	}

	public function testWithoutABackendNothingIsKeptAndTheFailureIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('cache backend unavailable'));
		$cache = $this->cache(null, 'alice', $logger);

		$cache->set(key: 'k', document: ['version' => 1]);

		$this->assertNull($cache->get(key: 'k'));
	}
}
