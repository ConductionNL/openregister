<?php

/**
 * SchemaChangelog answers the changelog-entry contract that readers outside Core use.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogEntryInterface;
use PHPUnit\Framework\TestCase;

/**
 * The schema id, version and moment read back through the contract, and null before they are set.
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-clients-see-a-breaking-change-on-the-schemas-responses
 */
class SchemaChangelogTest extends TestCase {

	/**
	 * A set entry reads back the values it was given, through the contract.
	 *
	 * @return void
	 */
	public function testTheContractReadsTheSetValues(): void {
		$created = new DateTime('2026-12-01T10:00:00+00:00');
		$entry   = new SchemaChangelog();
		$entry->setSchemaId(42);
		$entry->setVersion('3.0.0');
		$entry->setCreated($created);

		$this->assertInstanceOf(SchemaChangelogEntryInterface::class, $entry);
		$this->assertSame(42, $entry->getSchemaId());
		$this->assertSame('3.0.0', $entry->getVersion());
		$this->assertSame($created, $entry->getCreated());
	}//end testTheContractReadsTheSetValues()

	/**
	 * A fresh entry has no schema, version or moment.
	 *
	 * @return void
	 */
	public function testAFreshEntryReadsNull(): void {
		$entry = new SchemaChangelog();

		$this->assertNull($entry->getSchemaId());
		$this->assertNull($entry->getVersion());
		$this->assertNull($entry->getCreated());
	}//end testAFreshEntryReadsNull()

	/**
	 * The explicit getters still feed the serialised entry.
	 *
	 * @return void
	 */
	public function testTheSerialisedEntryKeepsTheValues(): void {
		$entry = new SchemaChangelog();
		$entry->setSchemaId(7);
		$entry->setVersion('1.1.0');

		$json = $entry->jsonSerialize();

		$this->assertSame(7, $json['schemaId']);
		$this->assertSame('1.1.0', $json['version']);
	}//end testTheSerialisedEntryKeepsTheValues()
}//end class
