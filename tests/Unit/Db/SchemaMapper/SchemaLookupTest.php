<?php

/**
 * OpenRegister SchemaLookupTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\SchemaMapper\SchemaLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The not-found message of one schema lookup.
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaLookup::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class SchemaLookupTest extends TestCase {
	/**
	 * The not-found message names the id as given and both flags.
	 *
	 * @return void
	 */
	public function testTheNotFoundMessageNamesTheLookup(): void {
		self::assertSame(
			"Schema not found (id='publicatie', multitenancy=true, rbac=false)",
			(new SchemaLookup(id: 'publicatie', rbac: false, multitenancy: true))->notFoundMessage()
		);
		self::assertSame(
			'Schema not found (id=7, multitenancy=false, rbac=true)',
			(new SchemaLookup(id: 7, rbac: true, multitenancy: false))->notFoundMessage()
		);
	}//end testTheNotFoundMessageNamesTheLookup()
}//end class
