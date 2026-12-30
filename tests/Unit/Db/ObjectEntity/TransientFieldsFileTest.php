<?php

/**
 * The transient `@self` keys ObjectEntityJson reads from transient-fields.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\ObjectEntity
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\ObjectEntity;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins transient-fields.json: every `@self` key reads a declared ObjectEntity
 * field, and `favourite` mirrors `watching`.
 */
class TransientFieldsFileTest extends TestCase {

	/**
	 * The decoded file.
	 *
	 * @return array<string, string>
	 */
	private function fields(): array {
		$file = dirname((new ReflectionClass(ObjectEntityJson::class))->getFileName()) . '/transient-fields.json';

		return json_decode((string) file_get_contents($file), true, 2, JSON_THROW_ON_ERROR);
	}//end fields()

	/**
	 * The twenty-three keys, every one read from a declared entity field.
	 *
	 * @return void
	 */
	public function testEveryKeyReadsAnEntityField(): void {
		$fields = $this->fields();

		$this->assertCount(expectedCount: 23, haystack: $fields);
		foreach ($fields as $key => $field) {
			$this->assertTrue(condition: property_exists(ObjectEntity::class, $field), message: $key . ' reads no ObjectEntity field');
		}
	}//end testEveryKeyReadsAnEntityField()

	/**
	 * The keys whose entity field has another name.
	 *
	 * @return void
	 */
	public function testRenamedKeys(): void {
		$this->assertSame(
			expected: [
				'_retention' => 'archivalRetention',
				'_clocks'    => 'retentionClocks',
				'registry'   => 'registryState',
				'key'        => 'identityKey',
				'favourite'  => 'watching',
			],
			actual: array_filter($this->fields(), static fn (string $field, string $key): bool => $field !== $key, ARRAY_FILTER_USE_BOTH)
		);
	}//end testRenamedKeys()
}//end class
