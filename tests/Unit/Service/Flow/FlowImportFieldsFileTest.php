<?php

/**
 * The field tables ConfigurationFlowTransfer reads from flow-import-fields.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\ConfigurationFlowTransfer;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins flow-import-fields.json: the importable fields per kind, each written
 * through the setter of a real Flow field.
 */
class FlowImportFieldsFileTest extends TestCase {

	/**
	 * The decoded file.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function tables(): array {
		$file = dirname((new ReflectionClass(ConfigurationFlowTransfer::class))->getFileName()) . '/flow-import-fields.json';

		return json_decode((string) file_get_contents($file), true, 3, JSON_THROW_ON_ERROR);
	}//end tables()

	/**
	 * The three kinds, with the fields the class constants listed.
	 *
	 * @return void
	 */
	public function testFieldsPerKind(): void {
		$this->assertSame(
			expected: [
				'string'      => [
					'name', 'description', 'app', 'applicationSlug', 'slug', 'configuration', 'trigger',
					'triggerRegister', 'triggerSchema', 'cron', 'executionMode', 'notes', 'comment',
				],
				'array'       => ['nodes', 'edges', 'annotations', 'limits'],
				'inheritable' => ['retentionDays', 'auditEnabled'],
			],
			actual: array_map('array_keys', $this->tables())
		);
	}//end testFieldsPerKind()

	/**
	 * Every setter is set + the field's name and writes a declared Flow property.
	 *
	 * @return void
	 */
	public function testEverySetterWritesAFlowField(): void {
		foreach ($this->tables() as $fields) {
			foreach ($fields as $field => $setter) {
				$this->assertSame(expected: 'set' . ucfirst($field), actual: $setter);
				$this->assertTrue(condition: property_exists(Flow::class, $field), message: $field . ' is no Flow field');
			}
		}
	}//end testEverySetterWritesAFlowField()
}//end class
