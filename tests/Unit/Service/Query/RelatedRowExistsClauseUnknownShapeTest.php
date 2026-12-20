<?php

/**
 * The related-row clause refuses an engine or storage shape it has no SQL for, at every helper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Query\RelatedRowBoundCondition;
use OCA\OpenRegister\Service\Query\RelatedRowExistsClause;
use OCA\OpenRegister\Service\Query\RelatedRowSqlSpelling;
use OCA\OpenRegister\Service\Query\RelatedRowField;
use OCA\OpenRegister\Service\Query\RelatedRowSqlTarget;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Service\Query\RelatedRowExistsClause
 * @covers \OCA\OpenRegister\Service\Query\RelatedRowSqlSpelling
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowSqlTarget
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowField
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowBoundCondition
 */
final class RelatedRowExistsClauseUnknownShapeTest extends TestCase {

	/**
	 * Invoke a private helper of the clause and expect the refusal.
	 *
	 * @param string $method  The helper name
	 * @param array  $args    Named arguments
	 * @param string $message The expected refusal
	 *
	 * @return void
	 */
	private function assertRefused(string $method, array $args, string $message): void {
		try {
			(new ReflectionMethod(RelatedRowExistsClause::class, $method))->invokeArgs(new RelatedRowExistsClause(), $args);
			$this->fail($method . ' accepted an unknown shape.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame($message, $e->getMessage());
		}
	}//end assertRefused()

	/**
	 * A numeric comparison on an unknown engine is refused.
	 *
	 * @return void
	 */
	public function testANumericComparisonOnAnUnknownEngineIsRefused(): void {
		$this->assertRefused(
			'numericComparison',
			['engine' => 'sqlite', 'bound' => new RelatedRowBoundCondition('r.age', 'p0', 'gt', 3)],
			"No related-row SQL for engine 'sqlite'."
		);
	}//end testANumericComparisonOnAnUnknownEngineIsRefused()

	/**
	 * A field expression or list expression on an unknown storage is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownStorageIsRefused(): void {
		$target = new RelatedRowSqlTarget(RelatedRowExistsClause::ENGINE_POSTGRES, 'oc_t', 'o', 'blob');
		$field = new RelatedRowField('r', 'name');

		$this->assertRefused('fieldExpression', ['target' => $target, 'field' => $field], "No related-row SQL for storage 'blob'.");
		$this->assertRefused('listExpression', ['target' => $target, 'field' => $field], "No related-row SQL for storage 'blob'.");
	}//end testAnUnknownStorageIsRefused()

	/**
	 * A list membership test or JSON field on an unknown engine is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownEngineIsRefusedForListsAndJsonFields(): void {
		$target = new RelatedRowSqlTarget('sqlite', 'oc_t', 'o', RelatedRowExistsClause::STORAGE_JSON);
		$field = new RelatedRowField('r', 'tags');

		$this->assertRefused(
			'listContains',
			['target' => $target, 'outerField' => $field, 'innerUuid' => 'i.uuid'],
			"No related-row SQL for engine 'sqlite'."
		);
		try {
			(new RelatedRowSqlSpelling())->jsonField(engine: 'sqlite', field: $field);
			$this->fail('jsonField accepted an unknown shape.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame("No related-row SQL for engine 'sqlite'.", $e->getMessage());
		}
	}//end testAnUnknownEngineIsRefusedForListsAndJsonFields()
}//end class
