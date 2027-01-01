<?php

/**
 * The configuration registrar wires the shareable config types listener to its event.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\Registrar;

use OCA\OpenRegister\Listener\Registrar\ConfigurationListenerRegistrar;
use OCA\OpenRegister\Listener\ShareableConfigTypeRegistrationListener;
use OCA\OpenRegister\Service\Config\RegisterShareableConfigTypesEvent;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Listener\Registrar\ConfigurationListenerRegistrar::class)]
final class ConfigurationListenerRegistrarTest extends TestCase {

	/**
	 * Exactly one line: the shareable config types event to OpenRegister's own contribution.
	 *
	 * @return void
	 */
	public function testItRegistersTheShareableConfigTypesListener(): void {
		$context = new RecordingRegistrationContext();
		ConfigurationListenerRegistrar::register($context);

		$this->assertSame(
			[['event' => RegisterShareableConfigTypesEvent::class, 'listener' => ShareableConfigTypeRegistrationListener::class]],
			array_map(
				static fn (array $line): array => ['event' => $line['event'], 'listener' => $line['listener']],
				$context->listeners
			)
		);
	}//end testItRegistersTheShareableConfigTypesListener()
}//end class
