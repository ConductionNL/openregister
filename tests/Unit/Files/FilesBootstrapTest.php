<?php

/**
 * FilesBootstrap registers exactly what FilesRegistrar registers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files;

use OCA\OpenRegister\Files\FilesBootstrap;
use OCA\OpenRegister\Files\FilesRegistrar;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * The Files entry Application calls: the same services, aliases and listeners as the registrar.
 *
 * @covers \OCA\OpenRegister\Files\FilesBootstrap
 * @uses   \OCA\OpenRegister\Files\FilesRegistrar
 */
final class FilesBootstrapTest extends TestCase {

	/**
	 * The entry registers the registrar's services, aliases and listeners, in the registrar's order.
	 *
	 * @return void
	 */
	public function testItRegistersWhatTheRegistrarRegisters(): void {
		$viaEntry = new RecordingRegistrationContext();
		FilesBootstrap::register(context: $viaEntry);
		$direct = new RecordingRegistrationContext();
		FilesRegistrar::register(context: $direct);

		$this->assertNotSame([], $direct->aliases);
		$this->assertSame($direct->services, $viaEntry->services);
		$this->assertSame($direct->aliases, $viaEntry->aliases);
		$this->assertSame($direct->listeners, $viaEntry->listeners);
	}//end testItRegistersWhatTheRegistrarRegisters()

	/**
	 * The registrar's own binding map reaches the container through the entry.
	 *
	 * @return void
	 */
	public function testItAliasesTheRegistrarsBindings(): void {
		$context = new RecordingRegistrationContext();
		FilesBootstrap::register(context: $context);

		$aliased = array_column($context->aliases, 'target', 'alias');
		foreach (FilesRegistrar::bindings() as $interface => $class) {
			$this->assertSame($class, $aliased[$interface] ?? null, $interface);
		}
	}//end testItAliasesTheRegistrarsBindings()
}//end class
