<?php

/**
 * FilesBootstrap registers exactly what FilesRegistrar registers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files;

use OCA\OpenRegister\Files\FilesBootstrap;
use OCA\OpenRegister\Files\FilesRegistrar;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FilesBootstrap::class)]
#[UsesClass(FilesRegistrar::class)]
final class FilesBootstrapTest extends TestCase {

	/**
	 * The entry registers the same services, factories and aliases as the registrar, in the same order.
	 *
	 * @return void
	 */
	public function testTheEntryRegistersWhatTheRegistrarRegisters(): void {
		$viaBootstrap = new RecordingRegistrationContext();
		FilesBootstrap::register(context: $viaBootstrap);
		$direct = new RecordingRegistrationContext();
		FilesRegistrar::register(context: $direct);

		$this->assertNotEmpty(actual: $viaBootstrap->services);
		$this->assertSame(expected: array_keys($direct->services), actual: array_keys($viaBootstrap->services));
		$this->assertSame(expected: array_keys($direct->factories), actual: array_keys($viaBootstrap->factories));
		$this->assertSame(expected: $direct->aliases, actual: $viaBootstrap->aliases);
	}//end testTheEntryRegistersWhatTheRegistrarRegisters()
}//end class
