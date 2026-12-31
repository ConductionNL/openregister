<?php

/**
 * MagicRowMetadataFieldsFileTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use PHPUnit\Framework\TestCase;

/**
 * MagicRowMetadata reads its write, JSON and date fields from
 * magic-row-metadata-fields.json beside the class.
 */
class MagicRowMetadataFieldsFileTest extends TestCase {

	/**
	 * The file, decoded.
	 *
	 * @return array<string, mixed>
	 */
	private static function fieldFile(): array {
		$path = dirname(__DIR__, 4).'/lib/Db/MagicMapper/magic-row-metadata-fields.json';

		return json_decode((string) file_get_contents($path), true, 4, JSON_THROW_ON_ERROR);
	}

	public function testTheFileHoldsTheThreeListsOfTheFormerConstants(): void {
		$fields = self::fieldFile();

		$this->assertCount(33, $fields['write']);
		$this->assertSame(['uuid', 'slug', 'uri'], array_slice($fields['write'], 0, 3));
		$this->assertSame('expires', $fields['write'][32]);
		$this->assertCount(13, $fields['json']);
		$this->assertSame(['created', 'updated', 'last_user_activity', 'expires'], $fields['date']);
		foreach (['write', 'json', 'date'] as $kind) {
			$this->assertTrue(array_is_list($fields[$kind]), $kind);
			$this->assertSame(count($fields[$kind]), count(array_unique($fields[$kind])), $kind);
		}
	}

	public function testAuthorizationIsNeverAWriteField(): void {
		// A write field named on every UPDATE would overwrite the stored per-object rules with NULL.
		$fields = self::fieldFile();

		$this->assertNotContains('authorization', $fields['write']);
		$this->assertArrayHasKey('authorization', $fields['notes']);
	}

	public function testTheCarriedForwardFieldsAreWriteFields(): void {
		$fields = self::fieldFile();

		foreach (['locked', 'archived', 'frozen', 'status'] as $field) {
			$this->assertContains($field, $fields['write'], $field);
		}
	}

	public function testEveryDateFieldIsAWriteField(): void {
		$fields = self::fieldFile();

		$this->assertSame([], array_values(array_diff($fields['date'], $fields['write'])));
	}
}//end class
