<?php

/**
 * Unit tests for ManualEntityRelationRows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Files\Db\DetectionMethod;
use OCA\OpenRegister\Files\Db\EntityMention;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\EntityPlacement;
use OCA\OpenRegister\Files\Service\File\ManualEntityRelationRows;
use PHPUnit\Framework\TestCase;

class ManualEntityRelationRowsTest extends TestCase {
	private function placement(): EntityPlacement {
		$entity = new GdprEntity();
		$entity->setId(5);
		$entity->setValue('Jan');
		$entity->setType('ORGANIZATION');
		return new EntityPlacement(fileId: 7, entity: $entity);
	}

	private static function match(int $start): array {
		return ['chunkId' => 3, 'positionStart' => $start, 'positionEnd' => $start + 3, 'context' => 'ctx ' . $start];
	}

	public function testOnlyPositionsWithoutARelationAreInsertedAsManualRows(): void {
		$mapper = $this->createMock(EntityRelationMapperInterface::class);
		$mapper->method('existsForFileAtPosition')->willReturnCallback(
			static fn (int $fileId, EntityMention $mention): bool => $fileId === 7 && $mention->positionStart === 10
		);
		$inserted = [];
		$mapper->expects($this->once())->method('insertBatch')->willReturnCallback(
			static function (array $rows) use (&$inserted): array {
				$inserted = $rows;
				return ['relation'];
			}
		);

		[$relations, $skipped] = (new ManualEntityRelationRows(entityRelationMapper: $mapper))
			->insertForMatches(placement: $this->placement(), matches: [self::match(10), self::match(20)]);

		$this->assertSame(['relation'], $relations);
		$this->assertSame(1, $skipped);
		$this->assertCount(1, $inserted);
		$this->assertSame(5, $inserted[0]['entityId']);
		$this->assertSame(7, $inserted[0]['fileId']);
		$this->assertSame(3, $inserted[0]['chunkId']);
		$this->assertSame(20, $inserted[0]['positionStart']);
		$this->assertSame(23, $inserted[0]['positionEnd']);
		$this->assertSame('ctx 20', $inserted[0]['context']);
		$this->assertSame(DetectionMethod::MANUAL, $inserted[0]['detectionMethod']);
		$this->assertSame('anonymisable', $inserted[0]['role']);
		$this->assertSame(1.0, $inserted[0]['confidence']);
		$this->assertArrayNotHasKey('capacity', $inserted[0]);
	}
}
