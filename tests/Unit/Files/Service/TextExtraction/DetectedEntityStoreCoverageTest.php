<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use DateTime;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\DetectedEntityStore;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionStores;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Pins how a detected entity is stored: one row per type, value and
 * organisation (a NULL organisation matched with IS NULL), an existing row
 * only touched, a new row given a UUID, its category and both timestamps,
 * and the value trimmed and scrubbed to valid UTF-8 first.
 */
final class DetectedEntityStoreCoverageTest extends TestCase {

	/** @var GdprEntityMapperInterface&MockObject */
	private GdprEntityMapperInterface $mapper;

	/** @var IExpressionBuilder&MockObject */
	private IExpressionBuilder $expr;

	/** @var list<array{string, mixed}> The named parameters the lookup bound, in order. */
	private array $bound = [];

	private DetectedEntityStore $store;

	protected function setUp(): void {
		$this->mapper = $this->createMock(GdprEntityMapperInterface::class);
		$this->expr   = $this->createMock(IExpressionBuilder::class);
		$this->expr->method('eq')->willReturnCallback(static fn (string $col, $param): string => $col . '=' . $param);
		$this->expr->method('isNull')->willReturnCallback(static fn (string $col): string => $col . ' IS NULL');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->expr);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('createNamedParameter')->willReturnCallback(function ($value): string {
			$this->bound[] = $value;
			return ':p' . (count($this->bound) - 1);
		});

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$this->store = new DetectedEntityStore(
			stores: new EntityRecognitionStores(
				chunkMapper: $this->createMock(ChunkSourceReaderInterface::class),
				entityMapper: $this->mapper,
				entityRelationMapper: $this->createMock(EntityRelationMapperInterface::class),
				db: $db,
			)
		);
	}

	public function testANewEntityIsInsertedWithUuidCategoryAndTimestamps(): void {
		$this->mapper->method('findEntitiesPublic')->willReturn([]);
		$this->mapper->expects($this->never())->method('update');
		$this->mapper->expects($this->once())->method('insert')->willReturnArgument(0);

		$entity = $this->store->findOrCreate(detected: ['type' => EntityRecognitionHandler::ENTITY_TYPE_IBAN, 'value' => '  NL91ABNA0417164300 '], organisation: 'org-1');

		$this->assertSame(EntityRecognitionHandler::ENTITY_TYPE_IBAN, $entity->getType());
		$this->assertSame('NL91ABNA0417164300', $entity->getValue());
		$this->assertSame('org-1', $entity->getOrganisation());
		$this->assertSame(EntityRecognitionHandler::CATEGORY_SENSITIVE_PII, $entity->getCategory());
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string) $entity->getUuid());
		$this->assertInstanceOf(DateTime::class, $entity->getDetectedAt());
		$this->assertInstanceOf(DateTime::class, $entity->getUpdatedAt());
	}

	public function testAnExplicitCategoryWinsOverTheTypeDefault(): void {
		$this->mapper->method('findEntitiesPublic')->willReturn([]);
		$this->mapper->method('insert')->willReturnArgument(0);

		$entity = $this->store->findOrCreate(detected: ['type' => EntityRecognitionHandler::ENTITY_TYPE_EMAIL, 'value' => 'a@b.nl', 'category' => 'custom']);

		$this->assertSame('custom', $entity->getCategory());
	}

	public function testAnExistingEntityIsOnlyTouchedNotInsertedAgain(): void {
		$existing = new GdprEntity();
		$existing->setUuid('kept-uuid');
		$existing->setCategory('personal_data');
		$this->mapper->method('findEntitiesPublic')->willReturn([$existing]);
		$this->mapper->expects($this->never())->method('insert');
		$this->mapper->expects($this->once())->method('update')->with($this->identicalTo($existing))->willReturnArgument(0);

		$found = $this->store->findOrCreate(detected: ['type' => EntityRecognitionHandler::ENTITY_TYPE_EMAIL, 'value' => 'a@b.nl', 'category' => 'other']);

		$this->assertSame($existing, $found);
		$this->assertSame('kept-uuid', $found->getUuid());
		$this->assertSame('personal_data', $found->getCategory());
		$this->assertInstanceOf(DateTime::class, $found->getUpdatedAt());
	}

	public function testANotFoundLookupInsertsANewRow(): void {
		$this->mapper->method('findEntitiesPublic')->willThrowException(new DoesNotExistException('none'));
		$this->mapper->expects($this->once())->method('insert')->willReturnArgument(0);

		$entity = $this->store->findOrCreate(detected: ['type' => EntityRecognitionHandler::ENTITY_TYPE_EMAIL, 'value' => 'a@b.nl']);

		$this->assertSame('a@b.nl', $entity->getValue());
	}

	public function testWithoutAnOrganisationTheLookupMatchesIsNull(): void {
		$this->mapper->method('findEntitiesPublic')->willReturn([]);
		$this->mapper->method('insert')->willReturnArgument(0);
		$this->expr->expects($this->once())->method('isNull')->with('organisation');

		$this->store->findOrCreate(detected: ['type' => EntityRecognitionHandler::ENTITY_TYPE_EMAIL, 'value' => 'a@b.nl']);

		$this->assertSame([EntityRecognitionHandler::ENTITY_TYPE_EMAIL, 'a@b.nl'], $this->bound);
	}

	public function testWithAnOrganisationTheLookupIsScopedToIt(): void {
		$this->mapper->method('findEntitiesPublic')->willReturn([]);
		$this->mapper->method('insert')->willReturnArgument(0);

		$this->store->findOrCreate(detected: ['type' => EntityRecognitionHandler::ENTITY_TYPE_EMAIL, 'value' => 'a@b.nl'], organisation: 'org-2');

		$this->assertSame([EntityRecognitionHandler::ENTITY_TYPE_EMAIL, 'a@b.nl', 'org-2'], $this->bound);
	}

	public function testScrubUtf8ReplacesInvalidBytesAndKeepsValidText(): void {
		$this->assertSame('', $this->store->scrubUtf8(value: ''));
		$this->assertSame('Jürgen', $this->store->scrubUtf8(value: 'Jürgen'));

		$scrubbed = $this->store->scrubUtf8(value: "ab\xC3\x28cd");
		$this->assertTrue(mb_check_encoding($scrubbed, 'UTF-8'));
		$this->assertStringStartsWith('ab', $scrubbed);
		$this->assertStringEndsWith('(cd', $scrubbed);
	}

	public function testTheStoredValueIsScrubbed(): void {
		$this->mapper->method('findEntitiesPublic')->willReturn([]);
		$this->mapper->method('insert')->willReturnArgument(0);

		$entity = $this->store->findOrCreate(detected: ['type' => EntityRecognitionHandler::ENTITY_TYPE_PERSON, 'value' => "Jan\xFF"]);

		$this->assertTrue(mb_check_encoding((string) $entity->getValue(), 'UTF-8'));
		$this->assertStringStartsWith('Jan', (string) $entity->getValue());
	}
}
