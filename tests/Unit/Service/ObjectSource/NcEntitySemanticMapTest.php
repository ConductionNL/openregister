<?php

/**
 * NcEntitySemanticMapTest: the NC-entity rows, read from their JSON file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Service\ObjectSource\NcEntitySemanticMap;
use PHPUnit\Framework\TestCase;

/**
 * The rules the class docblock states for every row.
 */
class NcEntitySemanticMapTest extends TestCase {

	/**
	 * The core rows sit in the directory register; every other row on its own app-named register.
	 *
	 * @return void
	 */
	public function testCoreRowsUseTheDirectoryAndAppRowsTheirOwnRegister(): void {
		$entities = NcEntitySemanticMap::entities();

		$inDirectory = static fn (array $row): bool => $row['register'] === NcEntitySemanticMap::DIRECTORY_REGISTER;
		$this->assertSame(expected: ['user', 'group', 'organisation'], actual: array_keys(array: array_filter(array: $entities, callback: $inDirectory)));
		$appRegisters = [];
		foreach ($entities as $row) {
			if ($row['register'] !== NcEntitySemanticMap::DIRECTORY_REGISTER) {
				$appRegisters[] = $row['register'];
			}
		}

		$this->assertSame(expected: array_unique(array: $appRegisters), actual: $appRegisters);
	}//end testCoreRowsUseTheDirectoryAndAppRowsTheirOwnRegister()

	/**
	 * Every schema slug is `nc-`-prefixed and every row names a schema.org type and a provider.
	 *
	 * @return void
	 */
	public function testEverySchemaIsPrefixedAndTyped(): void {
		foreach (NcEntitySemanticMap::entities() as $key => $row) {
			$this->assertStringStartsWith(prefix: 'nc-', string: $row['schema'], message: $key);
			$this->assertStringStartsWith(prefix: 'schema:', string: $row['schemaOrg'], message: $key);
			$this->assertNotSame(expected: '', actual: $row['provider'], message: $key);
		}
	}//end testEverySchemaIsPrefixedAndTyped()

	/**
	 * Tasks reuse the caldav-vtodo provider and a second read returns the same rows.
	 *
	 * @return void
	 */
	public function testTasksReuseTheVtodoProviderAndReadsAreStable(): void {
		$this->assertSame(expected: 'caldav-vtodo', actual: NcEntitySemanticMap::entities()['task']['provider']);
		$this->assertSame(expected: NcEntitySemanticMap::entities(), actual: NcEntitySemanticMap::entities());
	}//end testTasksReuseTheVtodoProviderAndReadsAreStable()
}//end class
