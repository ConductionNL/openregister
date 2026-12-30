<?php

/**
 * The fresh attribution and aggregation helpers the audit-trail mapper builds.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\AuditAggregationService;
use OCA\OpenRegister\Service\Audit\AuditTrailAttributionFactories;
use OCA\OpenRegister\Service\Audit\OrganisationContextAttribution;
use OCA\OpenRegister\Service\Audit\PurposeAttribution;
use OCA\OpenRegister\Service\Audit\TokenAttribution;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Audit\AuditTrailAttributionFactories::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditAggregationService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\OrganisationContextAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TokenAttribution::class)]
final class AuditTrailAttributionFactoriesTest extends TestCase {

	/**
	 * Each factory builds the concrete helper, and a fresh one on every call.
	 *
	 * @return void
	 */
	public function testEachFactoryBuildsItsHelperFreshOnEveryCall(): void {
		$factories = new AuditTrailAttributionFactories();
		$container = $this->createMock(ContainerInterface::class);
		$config    = $this->createMock(IAppConfig::class);

		$this->assertInstanceOf(PurposeAttribution::class, $factories->purposeAttribution(container: $container));
		$this->assertInstanceOf(TokenAttribution::class, $factories->tokenAttribution(container: $container));
		$this->assertInstanceOf(OrganisationContextAttribution::class, $factories->organisationContextAttribution());
		$this->assertInstanceOf(AuditAggregationService::class, $factories->aggregation(appConfig: $config));
		$this->assertNotSame($factories->tokenAttribution(container: $container), $factories->tokenAttribution(container: $container));
		$this->assertNotSame($factories->aggregation(appConfig: $config), $factories->aggregation(appConfig: $config));
	}//end testEachFactoryBuildsItsHelperFreshOnEveryCall()
}//end class
