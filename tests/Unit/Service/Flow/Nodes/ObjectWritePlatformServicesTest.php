<?php

/**
 * The write platform hands on the lifecycle services and the checks it is given, and none when it is given none.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesKeeperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriteValidationInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordOwnerAssignmentInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleOffEdgeMoveInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleTransientInputsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteChecks;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteLifecycleServices;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform;
use OCP\IAppConfig;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the two service groups {@see ObjectWritePlatform} carries:
 * {@see ObjectWriteLifecycleServices} and {@see ObjectWriteChecks}.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-can-import-a-lifecycle-state-req-fesr-013
 */
class ObjectWritePlatformServicesTest extends TestCase {

	public function testAPlatformBuiltWithOnlyTheUserManagerAndConfigHasNoOptionalService(): void {
		$platform = new ObjectWritePlatform(
			userManager: $this->createMock(IUserManager::class),
			appConfig: $this->createMock(IAppConfig::class),
		);

		$this->assertNull($platform->lifecycle->keeper);
		$this->assertNull($platform->lifecycle->move);
		$this->assertNull($platform->lifecycle->transientInputs);
		$this->assertNull($platform->checks->validator);
		$this->assertNull($platform->checks->ownership);
	}

	public function testEachServiceGivenToAGroupIsTheOneThePlatformHandsOn(): void {
		$keeper    = $this->createMock(LifecycleStatesKeeperInterface::class);
		$move      = $this->createMock(LifecycleOffEdgeMoveInterface::class);
		$inputs    = $this->createMock(LifecycleTransientInputsInterface::class);
		$validator = $this->createMock(ObjectWriteValidationInterface::class);
		$ownership = $this->createMock(RecordOwnerAssignmentInterface::class);

		$platform = new ObjectWritePlatform(
			userManager: $this->createMock(IUserManager::class),
			appConfig: $this->createMock(IAppConfig::class),
			lifecycle: new ObjectWriteLifecycleServices(keeper: $keeper, move: $move, transientInputs: $inputs),
			checks: new ObjectWriteChecks(validator: $validator, ownership: $ownership),
		);

		$this->assertSame($keeper, $platform->lifecycle->keeper);
		$this->assertSame($move, $platform->lifecycle->move);
		$this->assertSame($inputs, $platform->lifecycle->transientInputs);
		$this->assertSame($validator, $platform->checks->validator);
		$this->assertSame($ownership, $platform->checks->ownership);
	}
}//end class
