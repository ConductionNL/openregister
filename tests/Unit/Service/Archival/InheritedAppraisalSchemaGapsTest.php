<?php

/**
 * InheritedAppraisal when an object's schema is missing or cannot be read: it declares no ancestors,
 * the walk stops there, and an unreadable schema is asked for once.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Archival\InheritedAppraisal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Archival\InheritedAppraisal::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class InheritedAppraisalSchemaGapsTest extends TestCase {

	/**
	 * An object of a schema.
	 *
	 * @param string               $uuid   The uuid.
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object data.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, string $schema, array $data=[]): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema($schema);
		$object->setObject($data);
		$object->setRetention(['archiefnominatie' => 'vernietigen']);

		return $object;
	}//end object()

	/**
	 * An object without a schema declares no ancestors: nothing is looked up or read.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutASchemaIsNotHeldBack(): void {
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->expects($this->never())->method('findAcross');
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->never())->method('find');

		$appraisal = new InheritedAppraisal($finder, $schemas, $this->createMock(LoggerInterface::class));

		$this->assertNull($appraisal->holdBack($this->object(uuid: 'o-1', schema: '', data: ['zaak' => 'parent-1'])));
	}//end testAnObjectWithoutASchemaIsNotHeldBack()

	/**
	 * An object whose schema cannot be read declares no ancestors, and the schema is asked for once.
	 *
	 * @return void
	 */
	public function testAnUnreadableSchemaIsAskedOnceAndHoldsNothingBack(): void {
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->expects($this->never())->method('findAcross');
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->willThrowException(new RuntimeException('schema gone'));

		$appraisal = new InheritedAppraisal($finder, $schemas, $this->createMock(LoggerInterface::class));

		$this->assertNull($appraisal->holdBack($this->object(uuid: 'o-1', schema: 'lost', data: ['zaak' => 'parent-1'])));
		$this->assertNull($appraisal->holdBack($this->object(uuid: 'o-2', schema: 'lost', data: ['zaak' => 'parent-2'])));
	}//end testAnUnreadableSchemaIsAskedOnceAndHoldsNothingBack()

	/**
	 * The walk stops at an ancestor whose schema cannot be read: its own ancestors are not read.
	 *
	 * @return void
	 */
	public function testTheWalkStopsAtAnAncestorWithAnUnreadableSchema(): void {
		$parent = $this->object(uuid: 'parent-1', schema: 'lost', data: ['zaak' => 'grandparent-1']);
		$reads = [];
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->method('findAcross')->willReturnCallback(
			function (MagicIdentifierFind $find) use ($parent, &$reads): array {
				$identifier = $find->identifier;
				$reads[] = (string) $identifier;
				return ['object' => $parent];
			}
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (string|int $id): Schema {
				if ($id === 'lost') {
					throw new RuntimeException('schema gone');
				}

				$schema = new Schema();
				$schema->setConfiguration([InheritedAppraisal::ANNOTATION => [InheritedAppraisal::KEY => ['zaak']]]);
				return $schema;
			}
		);

		$appraisal = new InheritedAppraisal($finder, $schemas, $this->createMock(LoggerInterface::class));

		$this->assertNull($appraisal->holdBack($this->object(uuid: 'child-1', schema: 'child', data: ['zaak' => 'parent-1'])));
		$this->assertSame(['parent-1'], $reads);
	}//end testTheWalkStopsAtAnAncestorWithAnUnreadableSchema()
}//end class
