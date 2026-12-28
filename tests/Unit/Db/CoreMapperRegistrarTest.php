<?php

/**
 * CoreMapperRegistrar binds exactly Core's mapper map, the one DbRegistrar::bindings() returns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\CoreMapperRegistrar;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Db\CoreMapperRegistrar
 * @uses   \OCA\OpenRegister\Db\DbRegistrar
 * @uses   \OCA\OpenRegister\Db\ServiceAliases
 * @uses   \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses   \OCA\OpenRegister\Kernel\Compat\DirectServiceAliases
 */
final class CoreMapperRegistrarTest extends TestCase {

	/**
	 * The entry aliases every binding of DbRegistrar's map, and nothing else.
	 *
	 * @return void
	 */
	public function testItAliasesExactlyCoresMapperMap(): void {
		$context = new RecordingRegistrationContext();
		CoreMapperRegistrar::register(context: $context);

		$this->assertNotSame([], DbRegistrar::bindings());
		$this->assertSame(DbRegistrar::bindings(), array_column($context->aliases, 'target', 'alias'));
	}//end testItAliasesExactlyCoresMapperMap()

	/**
	 * The entry registers the same aliases, in the same order, as DbRegistrar itself.
	 *
	 * @return void
	 */
	public function testItRegistersWhatDbRegistrarRegisters(): void {
		$viaEntry = new RecordingRegistrationContext();
		CoreMapperRegistrar::register(context: $viaEntry);
		$direct = new RecordingRegistrationContext();
		DbRegistrar::register(context: $direct);

		$this->assertSame($direct->aliases, $viaEntry->aliases);
	}//end testItRegistersWhatDbRegistrarRegisters()
}//end class
