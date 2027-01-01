<?php

/**
 * ImportedSchemaUpdateTest: the update pair reads the shipped and the stored schema version, 0.0.0 when missing.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\ImportedSchemaUpdate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Configuration\ImportedSchemaUpdate::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ImportedSchemaUpdateTest extends TestCase {

	/**
	 * Build a stored schema with an optional version.
	 *
	 * @param string|null $version The stored version.
	 *
	 * @return Schema
	 */
	private function stored(?string $version): Schema {
		$schema = new Schema();
		$schema->setVersion($version);

		return $schema;
	}//end stored()

	/**
	 * Both versions are read as given.
	 *
	 * @return void
	 */
	public function testBothVersionsAreReadAsGiven(): void {
		$update = new ImportedSchemaUpdate(data: ['version' => '1.2.0'], existing: $this->stored(version: '1.1.0'));

		$this->assertSame('1.2.0', $update->incomingVersion());
		$this->assertSame('1.1.0', $update->existingVersion());
	}//end testBothVersionsAreReadAsGiven()

	/**
	 * A missing version on either side reads as 0.0.0.
	 *
	 * @return void
	 */
	public function testAMissingVersionReadsAsZero(): void {
		$update = new ImportedSchemaUpdate(data: [], existing: $this->stored(version: null));

		$this->assertSame('0.0.0', $update->incomingVersion());
		$this->assertSame('0.0.0', $update->existingVersion());
	}//end testAMissingVersionReadsAsZero()
}//end class
