<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Db\AccessLink\AccessLinkFieldTypes}.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\AccessLink
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\AccessLink;

use DateTime;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\AccessLink\AccessLinkFieldTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * The access link's column types name exactly the entity's columns, agree with each
 * property's declared PHP type, and are registered by the entity as given.
 */
#[CoversClass(AccessLinkFieldTypes::class)]
#[UsesClass(AccessLink::class)]
class AccessLinkFieldTypesTest extends TestCase {

	/**
	 * The column type each declared PHP type is stored as.
	 */
	private const COLUMN_TYPE_OF = [
		'string' => 'string',
		'int' => 'integer',
		'bool' => 'boolean',
		DateTime::class => 'datetime',
	];

	/**
	 * The entity's own protected properties, by name.
	 *
	 * @return array<string, ReflectionProperty>
	 */
	private static function columns(): array {
		$columns = [];
		foreach ((new ReflectionClass(AccessLink::class))->getProperties(ReflectionProperty::IS_PROTECTED) as $property) {
			if ($property->getDeclaringClass()->getName() === AccessLink::class) {
				$columns[$property->getName()] = $property;
			}
		}

		return $columns;

	}//end columns()

	/**
	 * Every typed field is a column of AccessLink, and every column but the id has a type.
	 *
	 * @return void
	 */
	public function testTheTypesNameExactlyTheEntityColumns(): void {
		$columns = array_keys(self::columns());
		$typed   = array_keys(AccessLinkFieldTypes::types());
		sort($columns);
		sort($typed);

		$this->assertSame($columns, $typed);

	}//end testTheTypesNameExactlyTheEntityColumns()

	/**
	 * Each column type matches the PHP type its property is declared with.
	 *
	 * @return void
	 */
	public function testEachTypeAgreesWithThePropertyDeclaration(): void {
		foreach (self::columns() as $name => $property) {
			$declared = $property->getType();
			$this->assertInstanceOf(ReflectionNamedType::class, $declared, $name);
			$this->assertArrayHasKey($declared->getName(), self::COLUMN_TYPE_OF, $name);
			$this->assertSame(self::COLUMN_TYPE_OF[$declared->getName()], AccessLinkFieldTypes::types()[$name], $name);
		}

	}//end testEachTypeAgreesWithThePropertyDeclaration()

	/**
	 * A new AccessLink registers every one of these types for its columns.
	 *
	 * @return void
	 */
	public function testTheEntityRegistersTheseTypes(): void {
		$registered = (new AccessLink())->getFieldTypes();

		foreach (AccessLinkFieldTypes::types() as $field => $type) {
			$this->assertArrayHasKey($field, $registered);
			$this->assertSame($type, $registered[$field], $field);
		}

	}//end testTheEntityRegistersTheseTypes()
}//end class
