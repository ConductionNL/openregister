<?php

/**
 * A BRP lookup never writes the BSN or the request or response body to the log.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-person-lookup/spec.md#scenario-brp-lookup-never-logs-the-bsn
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers take positional args by convention.

use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCA\OpenRegister\Service\Integration\Providers\BrpPersonProvider;
use OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting;
use OCP\App\IAppManager;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Every log line a BSN lookup writes, on success and when degraded, is free of the BSN and the bodies.
 */
class BrpPersonProviderLogTest extends TestCase {

	/**
	 * A test BSN (the 9999 range is reserved for testing).
	 */
	private const BSN = '999993653';

	/**
	 * A fragment of a message body, as an upstream error could echo it.
	 */
	private const BODY = '{"type":"RaadpleegMetBurgerservicenummer","geslachtsnaam":"Tester"}';

	/**
	 * The router the provider calls.
	 *
	 * @var ExternalIntegrationRouter&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $router;

	/**
	 * Every line logged, at any level, with its context.
	 *
	 * @var list<string>
	 */
	private array $logged = [];

	/**
	 * The provider under test.
	 *
	 * @var BrpPersonProvider
	 */
	private BrpPersonProvider $provider;

	/**
	 * Build the provider over a router mock and a logger that records every line.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->router = $this->createMock(ExternalIntegrationRouter::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string|\Stringable $message, array $context = []): void {
					$this->logged[] = (string)$message.json_encode($context);
				}
			);
		}

		$logger->method('log')->willReturnCallback(
			function ($level, string|\Stringable $message, array $context = []): void {
				$this->logged[] = (string)$message.json_encode($context);
			}
		);

		$this->provider = new BrpPersonProvider(
			routing: new ConnectorRouting(router: $this->router, appManager: $this->createMock(IAppManager::class), l10n: $l10n),
			logger: $logger,
		);
	}//end setUp()

	/**
	 * A transport failure is logged once, naming neither the BSN nor the body the error carried.
	 *
	 * @return void
	 */
	public function testAFailedLookupIsLoggedWithoutTheBsnOrTheBody(): void {
		$this->router->method('callWithMeta')->willThrowException(
			new RuntimeException('POST personen failed for '.self::BSN.' with body '.self::BODY)
		);

		$answer = $this->provider->lookupByBsn(self::BSN);

		$this->assertSame(true, $answer['unavailable'] ?? null);
		$this->assertCount(1, $this->logged, 'the failure is logged');
		$lines = implode("\n", $this->logged);
		$this->assertStringNotContainsString(self::BSN, $lines);
		$this->assertStringNotContainsString('RaadpleegMetBurgerservicenummer', $lines);
		$this->assertStringNotContainsString('Tester', $lines);
	}//end testAFailedLookupIsLoggedWithoutTheBsnOrTheBody()

	/**
	 * A lookup the source answers writes no log line at all.
	 *
	 * @return void
	 */
	public function testASuccessfulLookupLogsNothing(): void {
		$this->router->method('callWithMeta')->willReturn(
			[
				'body' => ['personen' => [['burgerservicenummer' => self::BSN, 'naam' => ['geslachtsnaam' => 'Tester']]]],
				'meta' => ['correlationId' => 'c-1', 'durationMs' => 12, 'status' => 200],
			]
		);

		$answer = $this->provider->lookupByBsn(self::BSN);

		$this->assertSame(1, $answer['total']);
		$this->assertSame([], $this->logged);
	}//end testASuccessfulLookupLogsNothing()
}//end class
