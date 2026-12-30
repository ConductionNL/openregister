<?php

/**
 * ChunkSourceRef: the condition that selects one source's chunks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Db\ChunkSourceRef;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChunkSourceRef::class)]
final class ChunkSourceRefTest extends TestCase {

	public function testTheConditionBindsTheTypeAsAStringAndTheIdAsAnIntegerAndJoinsThemWithAnd(): void {
		$bound = [];
		$qb    = $this->createMock(IQueryBuilder::class);
		$qb->method('createNamedParameter')->willReturnCallback(
			static function (mixed $value, mixed $type) use (&$bound): string {
				$bound[] = [$value, $type];
				return ':p'.count($bound);
			}
		);

		$both = $this->createMock(ICompositeExpression::class);
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn (string $column, string $param): string => $column.' = '.$param);
		$expr->expects($this->once())->method('andX')->with('source_type = :p1', 'source_id = :p2')->willReturn($both);
		$qb->method('expr')->willReturn($expr);

		$ref = new ChunkSourceRef(sourceType: 'file', sourceId: 42);

		$this->assertSame($both, $ref->conditionOn(qb: $qb));
		$this->assertSame([['file', IQueryBuilder::PARAM_STR], [42, IQueryBuilder::PARAM_INT]], $bound);
		$this->assertSame('file', $ref->sourceType);
		$this->assertSame(42, $ref->sourceId);
	}
}
