<?php

/**
 * Direct tests for InheritedAppraisal::holdBack(): the reason string it returns names the permanent ancestor,
 * or the property and reference of the ancestor it could not read; every reference shape is followed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Archival\InheritedAppraisal;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Archival\InheritedAppraisal::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
final class InheritedAppraisalHoldBackTest extends TestCase {

	/**
	 * Stored objects by uuid.
	 *
	 * @var array<string, ObjectEntity>
	 */
	private array $objects = [];

	/**
	 * Identifiers read, in order.
	 *
	 * @var list<string>
	 */
	private array $reads = [];

	/**
	 * The appraisal under test, over the objects above; schema 'child' inherits from 'parent' and 'other'.
	 *
	 * @return InheritedAppraisal
	 */
	private function appraisal(): InheritedAppraisal {
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->method('findAcross')->willReturnCallback(
			function (MagicIdentifierFind $find): array {
				$identifier = $find->identifier;
				$this->reads[] = (string) $identifier;
				if (isset($this->objects[(string) $identifier]) === false) {
					throw new DoesNotExistException('gone');
				}

				return ['object' => $this->objects[(string) $identifier]];
			}
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (string|int $id): Schema {
				$schema = new Schema();
				if ($id === 'child') {
					$schema->setConfiguration(['x-openregister-retention' => ['inheritAppraisalFrom' => ['parent', 'other']]]);
				}

				return $schema;
			}
		);

		return new InheritedAppraisal($finder, $schemas, $this->createMock(LoggerInterface::class));
	}

	/**
	 * Store an object.
	 *
	 * @param string $uuid      The uuid.
	 * @param string $schema    The schema id.
	 * @param string $appraisal The archiefnominatie.
	 * @param array  $data      The object data.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, string $schema, string $appraisal, array $data=[]): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema($schema);
		$object->setObject($data);
		$object->setRetention(['archiefnominatie' => $appraisal]);
		$this->objects[$uuid] = $object;

		return $object;
	}

	/**
	 * A permanent ancestor is named by its uuid, whatever shape the reference had.
	 *
	 * @param mixed $reference The stored reference.
	 *
	 * @return void
	 */
	#[DataProvider('referenceShapes')]
	public function testAPermanentAncestorIsNamedForEveryReferenceShape(mixed $reference): void {
		$this->object('p-1', 'leaf', 'bewaren');
		$child = $this->object('c-1', 'child', 'vernietigen', ['parent' => $reference]);

		$this->assertSame('inherited_permanent_appraisal:p-1', $this->appraisal()->holdBack($child));
		$this->assertSame(['p-1'], $this->reads);
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function referenceShapes(): array {
		return [
			'string'           => ['p-1'],
			'padded string'    => ['  p-1 '],
			'id key'           => [['id' => 'p-1']],
			'uuid key'         => [['uuid' => ' p-1']],
			'@self id'         => [['@self' => ['id' => 'p-1']]],
			'id beats uuid'    => [['id' => 'p-1', 'uuid' => 'x-9']],
			'list of one'      => [['p-1']],
			'list of objects'  => [[['id' => 'p-1']]],
			'map with fields'  => [['title' => 'Gone', 'id' => 'p-1']],
		];
	}

	/**
	 * An unreadable ancestor holds the object back, naming the property and the reference.
	 *
	 * @return void
	 */
	public function testAnUnreadableAncestorNamesThePropertyAndReference(): void {
		$child = $this->object('c-1', 'child', 'vernietigen', ['other' => 'missing-7']);

		$this->assertSame('unresolved_ancestor:other:missing-7', $this->appraisal()->holdBack($child));
	}

	/**
	 * Blank, numeric and missing references are not followed.
	 *
	 * @return void
	 */
	public function testBlankAndNonStringReferencesAreNotFollowed(): void {
		$child = $this->object('c-1', 'child', 'vernietigen', ['parent' => ['  ', 42, null, ['name' => 'x']]]);

		$this->assertNull($this->appraisal()->holdBack($child));
		$this->assertSame([], $this->reads);
	}

	/**
	 * Every alias of permanent retention counts; a destroyable ancestor does not.
	 *
	 * @return void
	 */
	public function testEveryPermanentAliasCounts(): void {
		foreach (['retain_permanently', 'bewaren', 'blijvend_bewaren'] as $alias) {
			$this->object('p-1', 'leaf', $alias);
			$child = $this->object('c-1', 'child', 'vernietigen', ['parent' => 'p-1']);
			$this->assertSame('inherited_permanent_appraisal:p-1', $this->appraisal()->holdBack($child), $alias);
		}

		$this->object('p-1', 'leaf', 'vernietigen');
		$this->assertNull($this->appraisal()->holdBack($this->object('c-1', 'child', 'vernietigen', ['parent' => 'p-1'])));
		$this->object('p-1', 'leaf', 'Bewaren');
		$this->assertNull($this->appraisal()->holdBack($this->object('c-1', 'child', 'vernietigen', ['parent' => 'p-1'])));
	}

	/**
	 * The object itself is never read back as its own ancestor.
	 *
	 * @return void
	 */
	public function testTheObjectItselfIsNotItsOwnAncestor(): void {
		$child = $this->object('c-1', 'child', 'bewaren', ['parent' => 'c-1']);

		$this->assertNull($this->appraisal()->holdBack($child));
		$this->assertSame([], $this->reads);
	}

	/**
	 * Properties are walked in declared order: the first one decides.
	 *
	 * @return void
	 */
	public function testTheFirstDeclaredPropertyDecidesFirst(): void {
		$this->object('p-1', 'leaf', 'bewaren');
		$child = $this->object('c-1', 'child', 'vernietigen', ['other' => 'missing-7', 'parent' => 'p-1']);

		$this->assertSame('inherited_permanent_appraisal:p-1', $this->appraisal()->holdBack($child));
	}
}//end class
