<?php

/**
 * RegisterLinkedSchemasTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\RegisterLinkedSchemas;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A register's linked schemas are preloaded in one go, then read one by one in order without multitenancy, with the
 * caller's RBAC choice; a schema that no longer exists is skipped.
 */
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Db\RegisterLinkedSchemas::class)]
class RegisterLinkedSchemasTest extends TestCase {

	public function testTheSchemasArePreloadedThenReadInOrderSkippingAMissingOne(): void {
		$found  = [3 => new Schema(), 9 => new Schema()];
		$reads  = [];
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->expects($this->once())->method('preloadUnfiltered')->with([3, 5, 9]);
		$mapper->method('find')->willReturnCallback(
			static function (string|int $id, ?array $_extend, bool $_rbac, bool $_multitenancy) use ($found, &$reads): Schema {
				$reads[] = [$id, $_extend, $_rbac, $_multitenancy];
				if (isset($found[$id]) === false) {
					throw new DoesNotExistException('gone');
				}

				return $found[$id];
			}
		);

		$schemas = (new RegisterLinkedSchemas(schemaMapper: $mapper))->find(schemaIds: ['3', 5, '9'], rbac: true);

		$this->assertSame([$found[3], $found[9]], $schemas);
		$this->assertSame([[3, [], true, false], [5, [], true, false], [9, [], true, false]], $reads);
	}//end testTheSchemasArePreloadedThenReadInOrderSkippingAMissingOne()

	public function testTheCallersRbacChoiceIsPassedOn(): void {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->expects($this->once())->method('find')->with(4, [], false, false)->willReturn(new Schema());

		$this->assertCount(1, (new RegisterLinkedSchemas(schemaMapper: $mapper))->find(schemaIds: [4], rbac: false));
	}//end testTheCallersRbacChoiceIsPassedOn()

	public function testNoIdsReadNothing(): void {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->expects($this->never())->method('find');

		$this->assertSame([], (new RegisterLinkedSchemas(schemaMapper: $mapper))->find(schemaIds: [], rbac: true));
	}//end testNoIdsReadNothing()
}//end class
