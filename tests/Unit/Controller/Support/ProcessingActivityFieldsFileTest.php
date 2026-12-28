<?php

/**
 * The field tables ProcessingActivityHydrator reads from processing-activity-fields.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ProcessingActivityHydrator;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins processing-activity-fields.json: the payload fields per kind, each
 * written through the setter of a real processing activity field.
 */
class ProcessingActivityFieldsFileTest extends TestCase {

	/**
	 * The decoded file.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function tables(): array {
		$file = dirname((new ReflectionClass(ProcessingActivityHydrator::class))->getFileName()) . '/processing-activity-fields.json';

		return json_decode((string) file_get_contents($file), true, 3, JSON_THROW_ON_ERROR);
	}//end tables()

	/**
	 * The two kinds, with the fields the class constants listed.
	 *
	 * @return void
	 */
	public function testFieldsPerKind(): void {
		$this->assertSame(
			expected: [
				'string' => [
					'code', 'name', 'description', 'purpose', 'legalBasis', 'retentionPeriod', 'technicalMeasures',
					'organisationalMeasures', 'organisationId', 'status', 'specialCategoriesBasis',
					'legitimateInterestAssessment',
				],
				'array'  => [
					'dataSubjectCategories', 'personalDataCategories', 'recipients', 'internationalTransfers',
					'controller', 'dpoContactDetails',
				],
			],
			actual: array_map('array_keys', $this->tables())
		);
	}//end testFieldsPerKind()

	/**
	 * Every setter is set + the field's name and writes a declared property of the entity.
	 *
	 * @return void
	 */
	public function testEverySetterWritesAnEntityField(): void {
		foreach ($this->tables() as $fields) {
			foreach ($fields as $field => $setter) {
				$this->assertSame(expected: 'set' . ucfirst($field), actual: $setter);
				$this->assertTrue(condition: property_exists(Verwerkingsactiviteit::class, $field), message: $field . ' is no entity field');
			}
		}
	}//end testEverySetterWritesAnEntityField()
}//end class
