<?php

/**
 * LeanMinimalStackTest: the minimal boot refuses a request in the order ADR-015 checks it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Middleware\Support\LeanGate;
use OCA\OpenRegister\Middleware\Support\LeanMinimalStack;
use OCA\OpenRegister\Middleware\Support\LeanRoute;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Middleware\Support\LeanMinimalStack::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\LeanRoute::class)]
class LeanMinimalStackTest extends LeanStackTestCase {

	/**
	 * Without a recorded listener plan the full stack answers, whatever the flags say.
	 *
	 * @return void
	 */
	public function testNoRecordedPlanComesFirst(): void {
		$this->flags(flags: [LeanGate::FLAG_ENABLED, LeanGate::FLAG_DEFAULT, LeanGate::FLAG_CREATE]);
		$this->appManager->expects($this->never())->method('loadApp');

		$stack = new LeanMinimalStack(route: new LeanRoute(action: 'index', urlParams: []), container: $this->container());

		self::assertSame('listener plan not recorded', $stack->reason(defaultPath: false));
	}//end testNoRecordedPlanComesFirst()

	/**
	 * A flag reads on only as the string '1'.
	 *
	 * @return void
	 */
	public function testFlagIsOnOnlyWhenOne(): void {
		$this->flags(flags: [LeanGate::FLAG_CREATE]);
		$stack = new LeanMinimalStack(route: new LeanRoute(action: 'index', urlParams: []), container: $this->container());

		self::assertTrue($stack->flag(name: LeanGate::FLAG_CREATE));
		self::assertFalse($stack->flag(name: LeanGate::FLAG_ENABLED));
	}//end testFlagIsOnOnlyWhenOne()

	/**
	 * With a plan recorded, a pending upgrade sends the request to the full stack before any flag is read.
	 *
	 * @return void
	 */
	public function testUpgradePendingComesSecond(): void {
		$this->planRecorded();
		$this->flags(flags: [LeanGate::FLAG_ENABLED, LeanGate::FLAG_DEFAULT, LeanGate::FLAG_CREATE]);
		$this->upgradePending(pending: true);
		$this->appManager->expects($this->never())->method('loadApp');

		self::assertSame('upgrade pending', $this->stack(action: 'create')->reason(defaultPath: true));
	}//end testUpgradePendingComesSecond()

	/**
	 * With a plan and no upgrade, an OpenRegister disabled for everyone sends the request to the full stack.
	 *
	 * @return void
	 */
	public function testAppDisabledComesThird(): void {
		$this->planRecorded();
		$this->flags(flags: [LeanGate::FLAG_ENABLED, LeanGate::FLAG_DEFAULT, LeanGate::FLAG_CREATE]);
		$manager = $this->createMock(IAppManager::class);
		$manager->method('isEnabledForAnyone')->willReturn(false);
		$manager->method('getAppInstalledVersions')->willReturn(['openregister' => '1.0.0']);
		$manager->expects($this->never())->method('loadApp');
		\OC::$server->registerService(IAppManager::class, fn () => $manager);

		self::assertSame('app disabled', $this->stack(action: 'create')->reason(defaultPath: true));
	}//end testAppDisabledComesThird()

	/**
	 * The enabled flag is read before the default-path and create flags.
	 *
	 * @return void
	 */
	public function testEnabledFlagComesBeforeTheOtherFlags(): void {
		$this->planRecorded();
		$this->appManager->expects($this->never())->method('loadApp');

		self::assertSame('lean_api_enabled off', $this->stack(action: 'create')->reason(defaultPath: true));
	}//end testEnabledFlagComesBeforeTheOtherFlags()

	/**
	 * On the default v1 path the default flag must be on; off that path it is not read.
	 *
	 * @return void
	 */
	public function testDefaultFlagIsReadOnlyOnTheDefaultPath(): void {
		$this->planRecorded();
		$this->flags(flags: [LeanGate::FLAG_ENABLED]);
		$this->appManager->expects($this->never())->method('loadApp');

		self::assertSame('lean_api_default off', $this->stack(action: 'create')->reason(defaultPath: true));
		self::assertSame('lean_api_create off', $this->stack(action: 'create')->reason(defaultPath: false));
	}//end testDefaultFlagIsReadOnlyOnTheDefaultPath()

	/**
	 * A create needs the create flag even when every other check passes.
	 *
	 * @return void
	 */
	public function testACreateNeedsTheCreateFlag(): void {
		$this->planRecorded();
		$this->flags(flags: [LeanGate::FLAG_ENABLED, LeanGate::FLAG_DEFAULT]);
		$this->appManager->expects($this->never())->method('loadApp');

		self::assertSame('lean_api_create off', $this->stack(action: 'create')->reason(defaultPath: true));
	}//end testACreateNeedsTheCreateFlag()

	/**
	 * A minimal stack for a request on the given action.
	 *
	 * @param string $action The matched controller action.
	 *
	 * @return LeanMinimalStack
	 */
	private function stack(string $action): LeanMinimalStack {
		return new LeanMinimalStack(route: new LeanRoute(action: $action, urlParams: []), container: $this->container());
	}//end stack()

	/**
	 * Make the distributed cache answer a well-formed listener plan for every key.
	 *
	 * @return void
	 */
	private function planRecorded(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturn(['apps' => ['openregister'], 'counts' => ['listeners' => 1]]);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		\OC::$server->registerService(ICacheFactory::class, fn () => $factory);
	}//end planRecorded()
}//end class
