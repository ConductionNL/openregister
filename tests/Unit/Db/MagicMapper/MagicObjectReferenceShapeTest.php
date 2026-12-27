<?php

/**
 * MagicObjectReferenceShapeTest: object properties get a reference or ordered JSON column.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectReferenceShape;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @spec openspec/specs/magic-table-columns/spec.md
 */
class MagicObjectReferenceShapeTest extends TestCase {

	/**
	 * An object without a reference is ordered JSON.
	 *
	 * @return void
	 */
	public function testPlainObjectIsOrderedJson(): void {
		$shape = (new MagicObjectReferenceShape(logger: new NullLogger()))->shape(propertyName: 'meta', propertyConfig: ['type' => 'object']);

		self::assertSame('json_ordered', $shape['type']);
	}

	/**
	 * A related-object reference stores a UUID string.
	 *
	 * @return void
	 */
	public function testRelatedObjectReferenceIsUuidString(): void {
		$config = ['type' => 'object', '$ref' => '#/x', 'objectConfiguration' => ['handling' => 'related-object']];
		$shape  = (new MagicObjectReferenceShape(logger: new NullLogger()))->shape(propertyName: 'owner', propertyConfig: $config);

		self::assertSame('string', $shape['type']);
		self::assertSame(255, $shape['length']);
	}

	/**
	 * The first relating items.oneOf entry decides.
	 *
	 * @return void
	 */
	public function testOneOfItemDecides(): void {
		$config = ['type' => 'object', 'items' => ['oneOf' => [['x' => 1], ['$ref' => '#/y', 'objectConfiguration' => ['handling' => 'related-schema']]]]];
		$shape  = (new MagicObjectReferenceShape(logger: new NullLogger()))->shape(propertyName: 'p', propertyConfig: $config);

		self::assertSame('string', $shape['type']);
	}
}
