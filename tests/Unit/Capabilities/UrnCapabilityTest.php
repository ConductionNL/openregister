<?php

/**
 * Tests for UrnCapability: the exact capabilities block, with the instance slug read from the URN service.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Capabilities
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Capabilities;

use OCA\OpenRegister\Capabilities\UrnCapability;
use OCA\OpenRegister\Kernel\Contracts\Core\UrnInstanceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\UrnServiceInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\UrnService;
use PHPUnit\Framework\TestCase;

/**
 * UrnCapability over a mocked URN service.
 */
class UrnCapabilityTest extends TestCase {

	public function testTheCapabilityBlockCarriesTheConfiguredInstanceSlug(): void {
		$urn = $this->createMock(UrnInstanceInterface::class);
		$urn->expects($this->once())->method('getInstanceSlug')->willReturn('gemeente-x');

		$this->assertSame(
			[
				'openregister' => [
					'urn' => [
						'enabled'   => true,
						'version'   => '1',
						'nid'       => 'nl-or',
						'instance'  => 'gemeente-x',
						'endpoints' => [
							'resolve' => '/apps/openregister/api/urn/resolve',
							'lookup'  => '/apps/openregister/api/urn/lookup',
							'bulk'    => '/apps/openregister/api/urn/bulk',
						],
						'features'  => [
							'bulkResolve'   => true,
							'reverseLookup' => true,
							'crossInstance' => false,
							'aliases'       => false,
							'versioning'    => false,
						],
					],
				],
			],
			(new UrnCapability($urn))->getCapabilities()
		);
	}

	/**
	 * The capability asks the narrow Core port, and the URN service is what answers it.
	 *
	 * @return void
	 */
	public function testTheUrnServiceAnswersTheInstancePort(): void {
		$this->assertTrue(is_subclass_of(UrnServiceInterface::class, UrnInstanceInterface::class));
		$this->assertTrue(is_subclass_of(UrnService::class, UrnInstanceInterface::class));
		$this->assertSame('nl-or', UrnServiceInterface::DEFAULT_NID);
		$this->assertSame(UrnService::class, CoreServiceBindings::BINDINGS[UrnInstanceInterface::class] ?? null);
	}
}
