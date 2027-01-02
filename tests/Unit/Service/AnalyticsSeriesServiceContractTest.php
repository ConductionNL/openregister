<?php

/**
 * The analytics series service is a contract the Integrations area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Integrations\AnalyticsSeriesServiceInterface;
use OCA\OpenRegister\Service\AnalyticsSeriesService;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class AnalyticsSeriesServiceContractTest extends TestCase {

	/**
	 * The service implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\AnalyticsSeriesServiceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(AnalyticsSeriesService::class, AnalyticsSeriesServiceInterface::class));
		$this->assertTrue(is_subclass_of(AnalyticsSeriesService::class, $former));
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The contract lives in the Integrations contracts, is bound to the service and keeps its three methods.
	 *
	 * @return void
	 */
	public function testTheContractIsAnIntegrationsContractBoundToTheService(): void {
		$contract = new ReflectionClass(AnalyticsSeriesServiceInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Integrations', $contract->getNamespaceName());
		$this->assertSame(['ensureCanRegister', 'ensureReadableOrNull', 'registerSeries'], $methods);
		$this->assertSame(AnalyticsSeriesService::class, IntegrationWiring::bindings()[AnalyticsSeriesServiceInterface::class] ?? null);
	}//end testTheContractIsAnIntegrationsContractBoundToTheService()
}//end class
