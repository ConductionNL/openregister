<?php

/**
 * DetectedEntityStore stores a new detected entity trimmed, valid UTF-8 and stamped with
 * its organisation, and reuses a stored one with a fresh timestamp.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\DetectedEntityStore;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionStores;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\DetectedEntityStore::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionStores::class)]
#[UsesClass(\OCA\OpenRegister\Db\GdprEntity::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory::class)]
final class DetectedEntityStoreTest extends TestCase {

	private GdprEntityMapperInterface&MockObject $entities;

	private DetectedEntityStore $store;

	protected function setUp(): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$qb   = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		foreach (['select', 'from', 'where', 'andWhere', 'setMaxResults'] as $chained) {
			$qb->method($chained)->willReturnSelf();
		}

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$this->entities = $this->createMock(GdprEntityMapperInterface::class);
		$this->store    = new DetectedEntityStore(
			new EntityRecognitionStores(
				chunkMapper: $this->createMock(ChunkSourceReaderInterface::class),
				entityMapper: $this->entities,
				entityRelationMapper: $this->createMock(EntityRelationMapperInterface::class),
				db: $db
			)
		);
	}

	public function testANewEntityIsStoredTrimmedValidAndInItsOrganisation(): void {
		$this->entities->method('findEntitiesPublic')->willReturn([]);
		$this->entities->expects($this->once())->method('insert')->willReturnArgument(0);

		$stored = $this->store->findOrCreate(['type' => 'EMAIL', 'value' => "  jan\xC3@voorbeeld.nl  ", 'category' => 'contact'], 'org-1');

		$this->assertSame('EMAIL', $stored->getType());
		$this->assertTrue(mb_check_encoding($stored->getValue(), 'UTF-8'));
		$this->assertSame('jan?@voorbeeld.nl', $stored->getValue());
		$this->assertSame('org-1', $stored->getOrganisation());
		$this->assertSame('contact', $stored->getCategory());
		$this->assertNotEmpty($stored->getUuid());
	}

	public function testAStoredEntityIsReusedWithAFreshTimestamp(): void {
		$existing = new GdprEntity();
		$existing->setType('EMAIL');
		$existing->setValue('jan@voorbeeld.nl');
		$this->entities->method('findEntitiesPublic')->willReturn([$existing]);
		$this->entities->expects($this->never())->method('insert');
		$this->entities->expects($this->once())->method('update')->with($existing);

		$found = $this->store->findOrCreate(['type' => 'EMAIL', 'value' => 'jan@voorbeeld.nl']);

		$this->assertSame($existing, $found);
		$this->assertNotNull($existing->getUpdatedAt());
	}
}//end class
