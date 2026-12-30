<?php

/**
 * LeanInitStateTest: step 1 of the lean entry reads the instance, the flags and the listener manifest.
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

use OC\SystemConfig;
use OCA\OpenRegister\Middleware\Support\LeanGate;
use OCA\OpenRegister\Middleware\Support\LeanInitState;
use OCA\OpenRegister\Middleware\Support\LeanRoute;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Middleware\Support\LeanInitState::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\LeanRoute::class)]
class LeanInitStateTest extends LeanStackTestCase {

	/**
	 * An installed instance out of maintenance, with an empty event dispatcher.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->system(values: ['installed' => true, 'maintenance' => false]);
		$dispatcher = $this->createMock(IEventDispatcher::class);
		\OC::$server->registerService(IEventDispatcher::class, fn () => $dispatcher);
	}//end setUp()

	/**
	 * Register a system config that answers the given values.
	 *
	 * @param array<string, mixed> $values The system values.
	 *
	 * @return void
	 */
	private function system(array $values): void {
		$system = new class($values) {
			/**
			 * Hold the values.
			 *
			 * @param array<string, mixed> $values The system values.
			 */
			public function __construct(private readonly array $values) {
			}//end __construct()

			/**
			 * One value, or the default.
			 *
			 * @param string $key     The key.
			 * @param mixed  $default The default.
			 *
			 * @return mixed
			 */
			public function getValue(string $key, mixed $default = ''): mixed {
				return $this->values[$key] ?? $default;
			}//end getValue()
		};
		\OC::$server->registerService(SystemConfig::class, fn () => $system);
	}//end system()

	/**
	 * The lean path is enabled only with lean_api_enabled on an available instance.
	 *
	 * @return void
	 */
	public function testEnabledNeedsTheFlag(): void {
		$state = new LeanInitState(route: new LeanRoute(action: 'index', urlParams: []), container: $this->container());
		self::assertTrue($state->available());
		self::assertFalse($state->enabled());
		self::assertSame('lean_api_enabled off', $state->disabledReason());

		$this->flags(flags: [LeanGate::FLAG_ENABLED]);
		self::assertTrue($state->enabled());
	}//end testEnabledNeedsTheFlag()

	/**
	 * Maintenance or a pending upgrade makes the instance unavailable, also with the flag on.
	 *
	 * @return void
	 */
	public function testMaintenanceAndUpgradeMakeItUnavailable(): void {
		$this->flags(flags: [LeanGate::FLAG_ENABLED]);
		$state = new LeanInitState(route: new LeanRoute(action: 'index', urlParams: []), container: $this->container());

		$this->system(values: ['installed' => true, 'maintenance' => true]);
		self::assertFalse($state->enabled());
		self::assertSame('instance unavailable', $state->disabledReason());

		$this->system(values: ['installed' => true]);
		$this->upgradePending(pending: true);
		self::assertFalse($state->available());
	}//end testMaintenanceAndUpgradeMakeItUnavailable()

	/**
	 * The state loads OpenRegister and carries the flags; a read never matches the listener manifest.
	 *
	 * @return void
	 */
	public function testStateOfARead(): void {
		$this->flags(flags: [LeanGate::FLAG_ENABLED, LeanGate::FLAG_DEFAULT]);
		$this->appManager->expects($this->once())->method('loadApp')->with('openregister');

		$state = (new LeanInitState(route: new LeanRoute(action: 'index', urlParams: []), container: $this->container()))->state(authorization: 'Bearer x', defaultPath: true);

		self::assertSame(
			[
				'authorization'     => 'Bearer x',
				'enabled'           => true,
				'createEnabled'     => false,
				'instanceAvailable' => true,
				'listenersMatch'    => false,
				'defaultPath'       => true,
				'defaultEnabled'    => true,
			],
			$state
		);
	}//end testStateOfARead()

	/**
	 * A create checks the listener manifest; with none recorded it does not match.
	 *
	 * @return void
	 */
	public function testStateOfACreateWithoutManifest(): void {
		$this->flags(flags: [LeanGate::FLAG_CREATE]);

		$state = (new LeanInitState(route: new LeanRoute(action: 'create', urlParams: []), container: $this->container()))->state(authorization: '', defaultPath: false);

		self::assertFalse($state['listenersMatch']);
		self::assertTrue($state['createEnabled']);
		self::assertFalse($state['defaultEnabled']);
	}//end testStateOfACreateWithoutManifest()
}//end class
