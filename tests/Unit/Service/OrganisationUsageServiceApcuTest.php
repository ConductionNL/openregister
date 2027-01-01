<?php

/**
 * OrganisationUsageService's real APCu reads: availability and integer counters.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileSizeTotalsInterface;
use OCA\OpenRegister\Service\OrganisationUsageService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\OrganisationUsageService::class)]
class OrganisationUsageServiceApcuTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var OrganisationUsageService
	 */
	private OrganisationUsageService $service;

	/**
	 * Skip without a usable APCu; build the service otherwise.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		if (function_exists('apcu_enabled') === false || apcu_enabled() === false) {
			$this->markTestSkipped('APCu is not enabled for the CLI.');
		}

		$this->service = new OrganisationUsageService(
			catalog: $this->createMock(SchemaCatalogInterface::class),
			fileMapper: $this->createMock(FileSizeTotalsInterface::class),
			logger: new NullLogger()
		);
	}//end setUp()

	/**
	 * Invoke a protected method.
	 *
	 * @param string $method The method
	 * @param array  $args   The arguments
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args=[]): mixed {
		return (new \ReflectionMethod(OrganisationUsageService::class, $method))->invokeArgs($this->service, $args);
	}//end call()

	/**
	 * With APCu enabled the service says so.
	 *
	 * @return void
	 */
	public function testApcuIsReportedAvailable(): void {
		$this->assertTrue($this->call('apcuAvailable'));
	}//end testApcuIsReportedAvailable()

	/**
	 * A stored counter reads back as an integer; an unset key reads as null.
	 *
	 * @return void
	 */
	public function testCountersReadBackAsIntegersAndMissingKeysAsNull(): void {
		$key = 'or_test_usage_' . bin2hex(random_bytes(6));
		apcu_store($key, '17');
		try {
			$this->assertSame(17, $this->call('apcuFetchInt', [$key]));
		} finally {
			apcu_delete($key);
		}

		$this->assertNull($this->call('apcuFetchInt', [$key]));
	}//end testCountersReadBackAsIntegersAndMissingKeysAsNull()
}//end class
