<?php

/**
 * Tests for OasIssueLog: a set of validation issues is logged issue by issue
 * the first time, and not again while the cache remembers that set.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/oas-validation/spec.md#requirement-validation-error-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Service\Oas\OasIssueLog;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Oas\OasIssueLog::class)]
class OasIssueLogTest extends TestCase {

	/** @var array<string, mixed> What the cache holds. */
	private array $stored = [];

	/** @var array<int, array{0: string, 1: int}> set() calls: key, ttl. */
	private array $sets = [];

	private bool $cacheFails = false;

	/**
	 * A logger that keeps what it was given.
	 *
	 * @return AbstractLogger&object{lines: array<int, array{0: string, 1: string, 2: array<string, mixed>}>}
	 */
	private function logger(): AbstractLogger {
		return new class extends AbstractLogger {
			/** @var array<int, array{0: string, 1: string, 2: array<string, mixed>}> */
			public array $lines = [];

			public function log($level, \Stringable|string $message, array $context = []): void {
				$this->lines[] = [(string)$level, (string)$message, $context];
			}
		};
	}

	private function issueLog(bool $withCache = true): OasIssueLog {
		if ($withCache === false) {
			return new OasIssueLog();
		}

		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(
			function (string $key): mixed {
				if ($this->cacheFails === true) {
					throw new RuntimeException('cache down');
				}

				return ($this->stored[$key] ?? null);
			}
		);
		$cache->method('set')->willReturnCallback(
			function (string $key, mixed $value, int $ttl = 0): bool {
				if ($this->cacheFails === true) {
					throw new RuntimeException('cache down');
				}

				$this->stored[$key] = $value;
				$this->sets[] = [$key, $ttl];
				return true;
			}
		);

		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->with('openregister_oas_issues_logged')->willReturn($cache);

		return new OasIssueLog(cacheFactory: $factory);
	}

	/**
	 * @return array<int, array{path: string, message: string, code: string, severity: string}>
	 */
	private static function issues(string $suffix = ''): array {
		return [
			['path' => 'paths./a', 'message' => 'Violates NLGov /core/path-segments-kebab-case'.$suffix, 'code' => 'nlgov', 'severity' => OasValidationReport::SEVERITY_WARNING],
			['path' => 'components.schemas.X', 'message' => 'dangling $ref', 'code' => 'ref', 'severity' => OasValidationReport::SEVERITY_ERROR],
			['path' => 'paths./b', 'message' => 'stripped empty allOf', 'code' => 'allof', 'severity' => OasValidationReport::SEVERITY_AUTO_CORRECTED],
		];
	}

	public function testTheFirstTimeEveryIssueIsLoggedWithItsPathAndCode(): void {
		$logger = $this->logger();

		$this->issueLog()->log(logger: $logger, issues: self::issues());

		$this->assertSame(
			[
				['warning', 'OAS validation: Violates NLGov /core/path-segments-kebab-case', ['path' => 'paths./a', 'code' => 'nlgov']],
				['error', 'OAS validation: dangling $ref', ['path' => 'components.schemas.X', 'code' => 'ref']],
				['warning', 'OAS validation: stripped empty allOf', ['path' => 'paths./b', 'code' => 'allof']],
			],
			$logger->lines
		);
		$this->assertCount(1, $this->sets);
		$this->assertSame(3600, $this->sets[0][1]);
	}

	public function testTheSameSetAgainIsNotLoggedAgain(): void {
		$first = $this->logger();
		$again = $this->logger();

		$this->issueLog()->log(logger: $first, issues: self::issues());
		$this->issueLog()->log(logger: $again, issues: self::issues());

		$this->assertCount(3, $first->lines);
		$this->assertSame([], $again->lines);
	}

	public function testAChangedSetIsLogged(): void {
		$first = $this->logger();
		$changed = $this->logger();

		$this->issueLog()->log(logger: $first, issues: self::issues());
		$this->issueLog()->log(logger: $changed, issues: self::issues(suffix: ' (new path)'));

		$this->assertCount(3, $changed->lines);
	}

	public function testWithoutACacheEverySetIsLoggedEveryTime(): void {
		$first = $this->logger();
		$again = $this->logger();

		$this->issueLog(withCache: false)->log(logger: $first, issues: self::issues());
		$this->issueLog(withCache: false)->log(logger: $again, issues: self::issues());

		$this->assertCount(3, $first->lines);
		$this->assertCount(3, $again->lines);
	}

	public function testAFailingCacheLogsTheSetAnyway(): void {
		$this->cacheFails = true;
		$logger = $this->logger();

		$this->issueLog()->log(logger: $logger, issues: self::issues());

		$this->assertCount(3, $logger->lines);
	}

	public function testNoIssuesLogNothingAndRememberNothing(): void {
		$logger = $this->logger();

		$this->issueLog()->log(logger: $logger, issues: []);

		$this->assertSame([], $logger->lines);
		$this->assertSame([], $this->sets);
	}

	public function testAnUnavailableCacheIsNeverCreatedAndEverySetIsLogged(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(false);
		$factory->expects($this->never())->method('createDistributed');
		$issueLog = new OasIssueLog(cacheFactory: $factory);
		$first = $this->logger();
		$again = $this->logger();

		$issueLog->log(logger: $first, issues: self::issues());
		$issueLog->log(logger: $again, issues: self::issues());

		$this->assertCount(3, $first->lines);
		$this->assertCount(3, $again->lines);
	}

	public function testTheCacheIsLookedUpOncePerInstance(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->expects($this->once())->method('isAvailable')->willReturn(true);
		$factory->expects($this->once())->method('createDistributed')->willReturn($this->createMock(ICache::class));
		$issueLog = new OasIssueLog(cacheFactory: $factory);

		$issueLog->log(logger: $this->logger(), issues: self::issues());
		$issueLog->log(logger: $this->logger(), issues: self::issues(suffix: ' again'));
	}
}
