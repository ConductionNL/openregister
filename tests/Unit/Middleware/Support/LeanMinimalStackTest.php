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

/**
 * @covers \OCA\OpenRegister\Middleware\Support\LeanMinimalStack
 */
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
	 * Each check before the minimal registration names its own reason, with every earlier check passing.
	 *
	 * @return array<string, array{0: string, 1: array<int, string>, 2: string, 3: bool, 4: bool, 5: bool}>
	 */
	public static function fallbackReasons(): array {
		$all = [LeanGate::FLAG_ENABLED, LeanGate::FLAG_DEFAULT, LeanGate::FLAG_CREATE];
		return [
			'upgrade pending'      => ['upgrade pending', $all, 'index', true, true, true],
			'app disabled'         => ['app disabled', $all, 'index', true, false, false],
			'lean_api_enabled off' => ['lean_api_enabled off', [LeanGate::FLAG_DEFAULT, LeanGate::FLAG_CREATE], 'index', true, true, false],
			'lean_api_default off' => ['lean_api_default off', [LeanGate::FLAG_ENABLED, LeanGate::FLAG_CREATE], 'index', true, true, false],
			'lean_api_create off'  => ['lean_api_create off', [LeanGate::FLAG_ENABLED, LeanGate::FLAG_DEFAULT], 'create', true, true, false],
		];
	}//end fallbackReasons()

	/**
	 * With a recorded plan, the first failing check is the reason, and OpenRegister is not loaded.
	 *
	 * @param string             $reason      The reason expected.
	 * @param array<int, string> $flags       The lean flags that are on.
	 * @param string             $action      The controller action of the route.
	 * @param bool               $defaultPath Whether the request came in on the normal v1 path.
	 * @param bool               $enabled     Whether OpenRegister is enabled.
	 * @param bool               $upgrade     Whether an upgrade is pending.
	 *
	 * @return void
	 *
	 * @dataProvider fallbackReasons
	 */
	public function testEachCheckNamesItsReason(
		string $reason,
		array $flags,
		string $action,
		bool $defaultPath,
		bool $enabled,
		bool $upgrade
	): void {
		$this->cache->method('get')->willReturn(['apps' => [], 'counts' => []]);
		$this->flags(flags: $flags);
		$this->upgradePending(pending: $upgrade);
		$appManager = $this->createMock(\OCP\App\IAppManager::class);
		$appManager->method('isEnabledForAnyone')->willReturn($enabled);
		$appManager->method('getAppInstalledVersions')->willReturn(['openregister' => '1.0.0']);
		$appManager->expects($this->never())->method('loadApp');
		\OC::$server->registerService(\OCP\App\IAppManager::class, fn () => $appManager);

		$stack = new LeanMinimalStack(route: new LeanRoute(action: $action, urlParams: []), container: $this->container());

		self::assertSame($reason, $stack->reason(defaultPath: $defaultPath));
	}//end testEachCheckNamesItsReason()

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
}//end class
