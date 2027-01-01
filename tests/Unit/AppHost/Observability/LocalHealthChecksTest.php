<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit test for LocalHealthChecks, which routes a declared health check to the probe of its type.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Observability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Observability;

use OCA\OpenRegister\AppHost\Observability\AppStateHealthChecks;
use OCA\OpenRegister\AppHost\Observability\HealthCheckDescriptor;
use OCA\OpenRegister\AppHost\Observability\HealthCheckTarget;
use OCA\OpenRegister\AppHost\Observability\LocalHealthChecks;
use OCA\OpenRegister\AppHost\Observability\StorageHealthChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each check type reaches its own probe, with the app and descriptor it needs, and an unknown type
 * is not answered locally.
 */
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\HealthCheckDescriptor::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\HealthCheckTarget::class)]
#[CoversClass(\OCA\OpenRegister\AppHost\Observability\LocalHealthChecks::class)]
class LocalHealthChecksTest extends TestCase {

	/**
	 * The database and filesystem checks answer with the storage probe's result.
	 *
	 * @return void
	 */
	public function testStorageTypesAnswerWithTheStorageProbe(): void {
		$storage = $this->createMock(type: StorageHealthChecks::class);
		$storage->expects($this->once())->method('database')->willReturn(['status' => 'ok', 'check' => 'db']);
		$storage->expects($this->once())->method('filesystem')->willReturn(['status' => 'fail', 'check' => 'fs']);
		$appState = $this->createMock(type: AppStateHealthChecks::class);
		$appState->expects($this->never())->method('appEnabled');

		$checks = new LocalHealthChecks($storage, $appState);

		$this->assertSame(['status' => 'ok', 'check' => 'db'], $checks->run('myapp', new HealthCheckDescriptor('db', 'database', 'critical')));
		$this->assertSame(['status' => 'fail', 'check' => 'fs'], $checks->run('myapp', new HealthCheckDescriptor('fs', 'filesystem', 'warning')));
	}//end testStorageTypesAnswerWithTheStorageProbe()

	/**
	 * The appEnabled check asks about the app the descriptor names, not the calling app.
	 *
	 * @return void
	 */
	public function testAppEnabledAsksAboutTheNamedApp(): void {
		$storage = $this->createMock(type: StorageHealthChecks::class);
		$appState = $this->createMock(type: AppStateHealthChecks::class);
		$appState->expects($this->once())->method('appEnabled')->with('openregister')->willReturn(['status' => 'ok']);

		$descriptor = new HealthCheckDescriptor('or', 'appEnabled', 'critical', new HealthCheckTarget(app: 'openregister'));

		$this->assertSame(['status' => 'ok'], (new LocalHealthChecks($storage, $appState))->run('myapp', $descriptor));
	}//end testAppEnabledAsksAboutTheNamedApp()

	/**
	 * The appConfig check gets the calling app and the whole descriptor.
	 *
	 * @return void
	 */
	public function testAppConfigGetsTheCallingAppAndTheDescriptor(): void {
		$storage = $this->createMock(type: StorageHealthChecks::class);
		$appState = $this->createMock(type: AppStateHealthChecks::class);
		$descriptor = new HealthCheckDescriptor('key', 'appConfig', 'warning', new HealthCheckTarget(key: 'api_url', assert: 'nonEmpty'));
		$appState->expects($this->once())->method('appConfig')->with('myapp', $descriptor)->willReturn(['status' => 'fail']);

		$this->assertSame(['status' => 'fail'], (new LocalHealthChecks($storage, $appState))->run('myapp', $descriptor));
	}//end testAppConfigGetsTheCallingAppAndTheDescriptor()

	/**
	 * A type with no local probe answers null and touches no probe.
	 *
	 * @return void
	 */
	public function testAnUnknownTypeIsNotAnsweredLocally(): void {
		$storage = $this->createMock(type: StorageHealthChecks::class);
		$storage->expects($this->never())->method($this->anything());
		$appState = $this->createMock(type: AppStateHealthChecks::class);
		$appState->expects($this->never())->method($this->anything());

		$this->assertNull((new LocalHealthChecks($storage, $appState))->run('myapp', new HealthCheckDescriptor('remote', 'http', 'warning')));
	}//end testAnUnknownTypeIsNotAnsweredLocally()
}//end class
