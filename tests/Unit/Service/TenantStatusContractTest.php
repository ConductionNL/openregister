<?php

/**
 * The tenant statuses are a contract the Core area offers, and their former name still works.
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

use OCA\OpenRegister\Kernel\Contracts\Core\TenantStatusInterface;
use OCA\OpenRegister\Service\TenantLifecycleServiceInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class TenantStatusContractTest extends TestCase {

	/**
	 * The lifecycle contract extends the statuses under their new and their former name.
	 *
	 * @return void
	 */
	public function testTheLifecycleKeepsTheFormerStatusName(): void {
		$former = 'OCA\\OpenRegister\\Service\\TenantStatusInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(TenantLifecycleServiceInterface::class, TenantStatusInterface::class));
		$this->assertTrue(is_subclass_of(TenantLifecycleServiceInterface::class, $former));
	}//end testTheLifecycleKeepsTheFormerStatusName()

	/**
	 * The contract lives in the Core contracts and keeps its statuses, with archived as the purgeable one.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractWithTheStatuses(): void {
		$contract = new ReflectionClass(TenantStatusInterface::class);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame([], $contract->getMethods());
		$this->assertSame('active', TenantStatusInterface::STATUS_ACTIVE);
		$this->assertSame('retained', TenantStatusInterface::STATUS_RETAINED);
		$this->assertSame(TenantStatusInterface::STATUS_ARCHIVED, TenantStatusInterface::PURGEABLE_STATUS);
		$this->assertSame('suspended', TenantLifecycleServiceInterface::STATUS_SUSPENDED);
	}//end testTheContractIsACoreContractWithTheStatuses()
}//end class
