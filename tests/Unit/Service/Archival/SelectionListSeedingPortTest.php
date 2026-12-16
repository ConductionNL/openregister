<?php

/**
 * The selection-list seeder answers the Compliance SelectionListSeedingInterface port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Kernel\Contracts\Compliance\AnonymisationInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchiveTransferConnectionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\SelectionListSeedingInterface;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService;
use OCA\OpenRegister\Service\Archival\SelectionListSeeder;
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\Edepot\TransferConnections;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The seeder is the port, and Compliance binds its three new ports to their implementations.
 */
class SelectionListSeedingPortTest extends TestCase {

	/**
	 * The seeder is the port.
	 *
	 * @return void
	 */
	public function testTheSeederIsThePort(): void {
		$this->assertTrue(is_subclass_of(SelectionListSeeder::class, SelectionListSeedingInterface::class));
	}

	/**
	 * Compliance binds its ports.
	 *
	 * @return void
	 */
	public function testComplianceBindsItsPorts(): void {
		$map = (new ReflectionClass(ComplianceServiceBindings::class))->getConstants();
		$bindings = [];
		foreach ($map as $value) {
			if (is_array($value) === true) {
				$bindings += $value;
			}
		}

		$this->assertSame(SelectionListSeeder::class, $bindings[SelectionListSeedingInterface::class] ?? null);
		$this->assertSame(TransferConnections::class, $bindings[ArchiveTransferConnectionsInterface::class] ?? null);
		$this->assertSame(AnonymisationBackendService::class, $bindings[AnonymisationInterface::class] ?? null);
	}
}
