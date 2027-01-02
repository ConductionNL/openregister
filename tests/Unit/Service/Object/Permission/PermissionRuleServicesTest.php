<?php

/**
 * PermissionRuleServices tests: the bundle keeps the services it is given and
 * supplies its own scope and party bundles when it gets none.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\Permission
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\Permission;

use OCA\OpenRegister\Kernel\Contracts\Core\ConditionMatcherInterface;
use OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices;
use OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices;
use OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests PermissionRuleServices.
 */
#[CoversClass(PermissionRuleServices::class)]
#[UsesClass(PermissionScopeServices::class)]
#[UsesClass(PermissionPartyServices::class)]
class PermissionRuleServicesTest extends TestCase
{
	/**
	 * Without optional arguments the bundle has no dispatcher and its own scope and party bundles.
	 *
	 * @return void
	 */
	public function testDefaultsHaveNoDispatcherAndFreshScopeAndPartyBundles(): void
	{
		$matcher  = $this->createMock(ConditionMatcherInterface::class);
		$services = new PermissionRuleServices(conditionMatcher: $matcher);

		$this->assertSame($matcher, $services->conditionMatcher);
		$this->assertNull($services->eventDispatcher);
		$this->assertInstanceOf(PermissionScopeServices::class, $services->scopes);
		$this->assertInstanceOf(PermissionPartyServices::class, $services->parties);

	}//end testDefaultsHaveNoDispatcherAndFreshScopeAndPartyBundles()

	/**
	 * The services passed in are the ones the bundle exposes.
	 *
	 * @return void
	 */
	public function testGivenServicesAreKept(): void
	{
		$matcher    = $this->createMock(ConditionMatcherInterface::class);
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$scopes     = new PermissionScopeServices();
		$parties    = new PermissionPartyServices();

		$services = new PermissionRuleServices(
			conditionMatcher: $matcher,
			eventDispatcher: $dispatcher,
			scopes: $scopes,
			parties: $parties,
		);

		$this->assertSame($dispatcher, $services->eventDispatcher);
		$this->assertSame($scopes, $services->scopes);
		$this->assertSame($parties, $services->parties);

	}//end testGivenServicesAreKept()
}//end class
