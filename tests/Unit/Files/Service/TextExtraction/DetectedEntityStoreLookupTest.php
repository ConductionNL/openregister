<?php

/**
 * DetectedEntityStoreLookupTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\DetectedEntityStore;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionStores;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityVocabulary;
use OCP\AppFramework\Db\Entity;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * Tests how a detected entity is found in its organisation or stored as a new one.
 */
class DetectedEntityStoreLookupTest extends TestCase {

	/**
	 * The expression calls the lookup made, as [method, column, value].
	 *
	 * @var array<int, array{0: string, 1: string, 2: mixed}>
	 */
	private array $conditions = [];

	/**
	 * The entities inserted.
	 *
	 * @var array<int, GdprEntity>
	 */
	private array $inserted = [];

	/**
	 * The entities updated.
	 *
	 * @var array<int, GdprEntity>
	 */
	private array $updated = [];

	/**
	 * A store whose lookup finds the given entities.
	 *
	 * @param array<int, GdprEntity> $found What the lookup returns.
	 *
	 * @return DetectedEntityStore The store.
	 */
	private function store(array $found): DetectedEntityStore {
		$mapper = $this->createMock(originalClassName: GdprEntityMapperInterface::class);
		$mapper->method('findEntitiesPublic')->willReturn($found);
		$mapper->method('insert')->willReturnCallback(
			function (Entity $entity): Entity {
				$this->inserted[] = $entity;
				return $entity;
			}
		);
		$mapper->method('update')->willReturnCallback(
			function (Entity $entity): Entity {
				$this->updated[] = $entity;
				return $entity;
			}
		);

		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($this->queryBuilder());

		return new DetectedEntityStore(
			stores: new EntityRecognitionStores(
				chunkMapper: $this->createMock(originalClassName: ChunkSourceReaderInterface::class),
				entityMapper: $mapper,
				entityRelationMapper: $this->createMock(originalClassName: EntityRelationMapperInterface::class),
				db: $db
			)
		);
	}//end store()

	/**
	 * A query builder that records the conditions it is given.
	 *
	 * @return IQueryBuilder The builder.
	 */
	private function queryBuilder(): IQueryBuilder {
		$expr = $this->createMock(originalClassName: IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(
			function (string $column, mixed $value): string {
				$this->conditions[] = ['eq', $column, $value];
				return $column.'=';
			}
		);
		$expr->method('isNull')->willReturnCallback(
			function (string $column): string {
				$this->conditions[] = ['isNull', $column, null];
				return $column.' IS NULL';
			}
		);

		$qb = $this->createMock(originalClassName: IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere', 'setMaxResults'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnArgument(0);

		return $qb;
	}//end queryBuilder()

	/**
	 * A detection no stored entity matches is stored with its type, trimmed value, organisation and category.
	 *
	 * @return void
	 */
	public function testANewDetectionIsStoredInItsOrganisation(): void {
		$entity = $this->store(found: [])->findOrCreate(
			detected: ['type' => EntityVocabulary::ENTITY_TYPE_EMAIL, 'value' => '  jan@example.nl ', 'category' => 'custom'],
			organisation: 'org-1'
		);

		$this->assertCount(expectedCount: 1, haystack: $this->inserted);
		$this->assertSame(expected: $entity, actual: $this->inserted[0]);
		$this->assertSame(expected: EntityVocabulary::ENTITY_TYPE_EMAIL, actual: $entity->getType());
		$this->assertSame(expected: 'jan@example.nl', actual: $entity->getValue());
		$this->assertSame(expected: 'org-1', actual: $entity->getOrganisation());
		$this->assertSame(expected: 'custom', actual: $entity->getCategory());
		$this->assertNotEmpty(actual: $entity->getUuid());
		$this->assertSame(expected: [], actual: $this->updated);
	}//end testANewDetectionIsStoredInItsOrganisation()

	/**
	 * Without a category the detection takes the category of its type.
	 *
	 * @return void
	 */
	public function testTheCategoryDefaultsToTheTypesCategory(): void {
		$entity = $this->store(found: [])->findOrCreate(
			detected: ['type' => EntityVocabulary::ENTITY_TYPE_IBAN, 'value' => 'NL91ABNA0417164300']
		);

		$this->assertSame(expected: EntityVocabulary::CATEGORY_SENSITIVE_PII, actual: $entity->getCategory());
		$this->assertNull(actual: $entity->getOrganisation());
	}//end testTheCategoryDefaultsToTheTypesCategory()

	/**
	 * A stored match is touched and returned, and nothing new is stored.
	 *
	 * @return void
	 */
	public function testAStoredMatchIsUpdatedAndReturned(): void {
		$stored = new GdprEntity();
		$stored->setType(EntityVocabulary::ENTITY_TYPE_EMAIL);
		$stored->setValue('jan@example.nl');

		$entity = $this->store(found: [$stored])->findOrCreate(
			detected: ['type' => EntityVocabulary::ENTITY_TYPE_EMAIL, 'value' => 'jan@example.nl'],
			organisation: 'org-1'
		);

		$this->assertSame(expected: $stored, actual: $entity);
		$this->assertSame(expected: [$stored], actual: $this->updated);
		$this->assertNotNull(actual: $stored->getUpdatedAt());
		$this->assertSame(expected: [], actual: $this->inserted);
	}//end testAStoredMatchIsUpdatedAndReturned()

	/**
	 * The lookup matches type and value, and the organisation itself, or no organisation for a detection without one.
	 *
	 * @return void
	 */
	public function testTheLookupStaysWithinTheOrganisation(): void {
		$detected = ['type' => EntityVocabulary::ENTITY_TYPE_EMAIL, 'value' => 'jan@example.nl'];

		$this->store(found: [])->findOrCreate(detected: $detected, organisation: 'org-1');
		$this->assertSame(
			expected: [
				['eq', 'type', EntityVocabulary::ENTITY_TYPE_EMAIL],
				['eq', 'value', 'jan@example.nl'],
				['isNull', 'organisation', null],
				['eq', 'organisation', 'org-1'],
			],
			actual: $this->conditions
		);

		$this->conditions = [];
		$this->store(found: [])->findOrCreate(detected: $detected);
		$this->assertSame(expected: ['isNull', 'organisation', null], actual: end($this->conditions));
		$this->assertCount(expectedCount: 3, haystack: $this->conditions);
	}//end testTheLookupStaysWithinTheOrganisation()

	/**
	 * Ill-formed UTF-8 bytes are replaced, so the value can be stored; an empty value stays empty.
	 *
	 * @return void
	 */
	public function testIllFormedUtf8IsScrubbed(): void {
		$store = $this->store(found: []);

		$scrubbed = $store->scrubUtf8(value: "Caf\xC3");

		$this->assertTrue(condition: mb_check_encoding($scrubbed, 'UTF-8'));
		$this->assertStringStartsWith(prefix: 'Caf', string: $scrubbed);
		$this->assertSame(expected: '', actual: $store->scrubUtf8(value: ''));
		$this->assertSame(expected: 'Café', actual: $store->scrubUtf8(value: 'Café'));
	}//end testIllFormedUtf8IsScrubbed()
}//end class
