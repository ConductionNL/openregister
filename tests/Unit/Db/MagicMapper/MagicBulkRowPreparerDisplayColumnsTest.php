<?php

/**
 * MagicBulkRowPreparerDisplayColumnsTest: the display columns read `@self` first and the payload second.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicBulkRowPreparer;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The six display columns of a prepared row, in column order.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class MagicBulkRowPreparerDisplayColumnsTest extends TestCase {

	/**
	 * Run the private displayColumns() on an object payload.
	 *
	 * @param array $object The raw object payload.
	 *
	 * @return array The display columns.
	 */
	private function displayColumns(array $object): array {
		$preparer = (new ReflectionClass(MagicBulkRowPreparer::class))->newInstanceWithoutConstructor();
		$method = new ReflectionMethod(MagicBulkRowPreparer::class, 'displayColumns');
		return $method->invoke($preparer, $object, false);
	}//end displayColumns()

	public function testTheMetadataBlockWinsOverThePayload(): void {
		$row = $this->displayColumns(
			object: [
				'@self' => ['name' => 'Kadernota', 'description' => 'From self', 'summary' => 'Short', 'image' => 'self.png', 'uri' => 'https://example.org/self'],
				'name' => 'Payload name',
				'description' => 'From payload',
				'summary' => 'Payload summary',
				'image' => 'payload.png',
				'uri' => 'https://example.org/payload',
			]
		);

		$this->assertSame(['_name', '_description', '_summary', '_image', '_slug', '_uri'], array_keys($row));
		$this->assertSame('Kadernota', $row['_name']);
		$this->assertSame('From self', $row['_description']);
		$this->assertSame('Short', $row['_summary']);
		$this->assertSame('self.png', $row['_image']);
		$this->assertSame('https://example.org/self', $row['_uri']);
	}//end testTheMetadataBlockWinsOverThePayload()

	public function testThePayloadFillsWhatTheMetadataBlockLacks(): void {
		$row = $this->displayColumns(
			object: [
				'@self' => ['name' => 'Kadernota'],
				'description' => 'From payload',
				'image' => 'payload.png',
			]
		);

		$this->assertSame('From payload', $row['_description']);
		$this->assertSame('payload.png', $row['_image']);
		$this->assertNull($row['_summary']);
		$this->assertNull($row['_uri']);
	}//end testThePayloadFillsWhatTheMetadataBlockLacks()

	public function testAnObjectWithoutMetadataBlockIsItsOwnMetadata(): void {
		$row = $this->displayColumns(object: ['summary' => 'Flat summary', 'uri' => 'https://example.org/flat']);

		$this->assertSame('Flat summary', $row['_summary']);
		$this->assertSame('https://example.org/flat', $row['_uri']);
		$this->assertNull($row['_description']);
	}//end testAnObjectWithoutMetadataBlockIsItsOwnMetadata()
}//end class
