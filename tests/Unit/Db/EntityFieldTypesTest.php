<?php

/**
 * Every entity registers the column types its FieldTypes table names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of entity column typing (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Application;
use OCA\OpenRegister\Db\Application\ApplicationFieldTypes;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJob\BulkJobFieldTypes;
use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\CaseItem\CaseItemFieldTypes;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRun\ExportRunFieldTypes;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowFieldTypes;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimer\FlowTimerFieldTypes;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersion\FlowVersionFieldTypes;
use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The FieldTypes table of an entity is the one source of its column types: the
 * entity must register exactly those types, and every name in the table must be
 * a field of the entity, or a column silently reads back as a string.
 */
class EntityFieldTypesTest extends TestCase {

	/**
	 * The entities whose column types live in a FieldTypes table.
	 *
	 * @return array<string, array{class-string<Entity>, array<string, string>}>
	 */
	public static function entities(): array {
		return [
			'Application' => [Application::class, ApplicationFieldTypes::TYPES],
			'BulkJob' => [BulkJob::class, BulkJobFieldTypes::TYPES],
			'CaseItem' => [CaseItem::class, CaseItemFieldTypes::TYPES],
			'ExportRun' => [ExportRun::class, ExportRunFieldTypes::TYPES],
			'Flow' => [Flow::class, FlowFieldTypes::TYPES],
			'FlowTimer' => [FlowTimer::class, FlowTimerFieldTypes::TYPES],
			'FlowVersion' => [FlowVersion::class, FlowVersionFieldTypes::TYPES],
		];
	}//end entities()

	/**
	 * The entity registers every type of its table, unchanged.
	 *
	 * @param class-string<Entity> $class The entity class.
	 * @param array<string, string> $types The table.
	 *
	 * @return void
	 */
	#[DataProvider('entities')]
	public function testTheEntityRegistersEveryTypeOfItsTable(string $class, array $types): void {
		$registered = (new $class())->getFieldTypes();

		foreach ($types as $field => $type) {
			$this->assertArrayHasKey(key: $field, array: $registered, message: $class . ' does not register ' . $field);
			$this->assertSame(expected: $type, actual: $registered[$field], message: $class . '::' . $field);
		}
	}//end testTheEntityRegistersEveryTypeOfItsTable()

	/**
	 * Every name in the table is a field the entity holds.
	 *
	 * @param class-string<Entity> $class The entity class.
	 * @param array<string, string> $types The table.
	 *
	 * @return void
	 */
	#[DataProvider('entities')]
	public function testEveryTypedNameIsAFieldOfTheEntity(string $class, array $types): void {
		foreach (array_keys($types) as $field) {
			$this->assertTrue(condition: property_exists($class, $field), message: $class . ' has no field ' . $field);
		}
	}//end testEveryTypedNameIsAFieldOfTheEntity()

	/**
	 * The tables use only the types the entity layer knows.
	 *
	 * @param class-string<Entity> $class The entity class.
	 * @param array<string, string> $types The table.
	 *
	 * @return void
	 */
	#[DataProvider('entities')]
	public function testTheTableUsesOnlyKnownTypes(string $class, array $types): void {
		$known = ['string', 'integer', 'int', 'boolean', 'bool', 'float', 'double', 'json', 'datetime', 'blob'];
		foreach ($types as $field => $type) {
			$this->assertContains(needle: $type, haystack: $known, message: $class . '::' . $field);
		}
	}//end testTheTableUsesOnlyKnownTypes()
}//end class
