<?php

/**
 * The parts of MagicSearchHandler's ordering: the rank CASE branches and the reference path.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Db\MagicMapper\SortRequest;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

#[CoversClass(MagicSearchHandler::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\SortRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class MagicSearchHandlerOrderPartsTest extends TestCase {

	/**
	 * Call a private method of a handler built without its services.
	 *
	 * @param string            $method The method.
	 * @param array<int, mixed> $args   Its arguments.
	 *
	 * @return mixed The answer.
	 */
	private static function call(string $method, array $args): mixed {
		$handler = (new ReflectionClass(objectOrClass: MagicSearchHandler::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod(objectOrMethod: MagicSearchHandler::class, method: $method))->invokeArgs(object: $handler, args: $args);
	}//end call()

	/**
	 * A sort request on a schema with one property, `owner`.
	 *
	 * @return SortRequest The request.
	 */
	private function sortOnOwner(): SortRequest {
		$schema = new Schema();
		$schema->setProperties(['owner' => ['type' => 'string']]);

		return new SortRequest(order: [], schema: $schema);
	}//end sortOnOwner()

	/**
	 * Each value is bound and ranked by its position; anything else ranks after the last.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function testRankBranchesBindEachValueAtItsPosition(): void {
		$bound = [];
		$qb    = $this->createMock(IQueryBuilder::class);
		$qb->method('createNamedParameter')->willReturnCallback(
			static function (mixed $value) use (&$bound): string {
				$bound[] = $value;
				return ':p'.count($bound);
			}
		);

		$sql = self::call(method: 'rankBranches', args: [$qb, [5 => 'low', 9 => 'high']]);

		$this->assertSame(expected: 'WHEN :p1 THEN 0 WHEN :p2 THEN 1 ELSE 2 END', actual: $sql);
		$this->assertSame(expected: ['low', 'high'], actual: $bound);
	}//end testRankBranchesBindEachValueAtItsPosition()

	/**
	 * A dotted key on a schema property is a reference path; a plain, `@self` or unknown key is not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-field-of-a-referenced-object
	 */
	public function testOnlyADottedKeyOnASchemaPropertyIsAReferencePath(): void {
		$sort = $this->sortOnOwner();

		$this->assertSame(expected: ['owner', 'address.city'], actual: self::call(method: 'referencePath', args: [$sort, 'owner.address.city']));
		$this->assertNull(self::call(method: 'referencePath', args: [$sort, 'owner']));
		$this->assertNull(self::call(method: 'referencePath', args: [$sort, '@self.created']));
		$this->assertNull(self::call(method: 'referencePath', args: [$sort, 'other.name']));
	}//end testOnlyADottedKeyOnASchemaPropertyIsAReferencePath()

	/**
	 * A search that names no register refuses to order on a reference, naming the key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-field-of-a-referenced-object
	 */
	public function testASearchWithoutARegisterRefusesAReferenceOrder(): void {
		$this->expectException(RelatedRowFilterNotSupportedException::class);
		$this->expectExceptionMessage('_order[owner.name] cannot be ordered on here');

		self::call(method: 'requireReferenceOrder', args: [$this->sortOnOwner(), 'owner.name']);
	}//end testASearchWithoutARegisterRefusesAReferenceOrder()

	/**
	 * A search with a reference order hands it back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-field-of-a-referenced-object
	 */
	public function testASearchWithAReferenceOrderHandsItBack(): void {
		$sort = $this->sortOnOwner();
		$sort->referenceOrder = static fn (string $property, string $field, string $alias): string => "$alias.$field";

		$order = self::call(method: 'requireReferenceOrder', args: [$sort, 'owner.name']);

		$this->assertSame(expected: 'ro1.name', actual: $order('owner', 'name', 'ro1'));
	}//end testASearchWithAReferenceOrderHandsItBack()
}//end class
