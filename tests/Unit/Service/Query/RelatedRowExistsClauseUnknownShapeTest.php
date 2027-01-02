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
use OCA\OpenRegister\Service\Query\RelatedRowComparison;
use OCA\OpenRegister\Service\Query\RelatedRowColumnSql;
use OCA\OpenRegister\Service\Query\RelatedRowExistsClause;
use OCA\OpenRegister\Service\Query\RelatedRowField;
use OCA\OpenRegister\Service\Query\RelatedRowInnerRow;
use OCA\OpenRegister\Service\Query\RelatedRowSqlTarget;
use OCA\OpenRegister\Service\Query\RelatedRowStorage;
use OCA\OpenRegister\Service\Query\RelatedRowSubquery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowExistsClause::class)]
#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowBoundCondition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubquery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowInnerRow::class)]
final class RelatedRowExistsClauseUnknownShapeTest extends TestCase {

	/**
	 * Invoke a private helper of the clause and expect the refusal.
	 *
	 * @param string $method  The helper name
	 * @param array  $args    Named arguments
	 * @param string $message The expected refusal
	 * @param string $class   The class that holds the helper
	 *
	 * @return void
	 */
	private function assertRefused(string $method, array $args, string $message, string $class=RelatedRowExistsClause::class): void {
		try {
			(new ReflectionMethod($class, $method))->invokeArgs(new $class(), $args);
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
			['engine' => 'sqlite', 'bound' => new RelatedRowBoundCondition('r.age', 'p0', new RelatedRowComparison('gt', 3))],
			"No related-row SQL for engine 'sqlite'."
		);
	}//end testANumericComparisonOnAnUnknownEngineIsRefused()

	/**
	 * A field expression or list expression on an unknown storage is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownStorageIsRefused(): void {
		$target = new RelatedRowSqlTarget(RelatedRowExistsClause::ENGINE_POSTGRES, 'oc_t', 'o', new RelatedRowStorage('blob'));
		$field = new RelatedRowField('r', 'name');

		$this->assertRefused('field', ['target' => $target, 'field' => $field], "No related-row SQL for storage 'blob'.", RelatedRowColumnSql::class);
		$this->assertRefused('list', ['target' => $target, 'field' => $field], "No related-row SQL for storage 'blob'.", RelatedRowColumnSql::class);
	}//end testAnUnknownStorageIsRefused()

	/**
	 * A list membership test or JSON field on an unknown engine is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownEngineIsRefusedForListsAndJsonFields(): void {
		$target = new RelatedRowSqlTarget('sqlite', 'oc_t', 'o', new RelatedRowStorage(RelatedRowExistsClause::STORAGE_JSON));
		$field = new RelatedRowField('r', 'tags');

		$inner = new RelatedRowInnerRow(alias: 'i', accessPredicate: '1 = 1', parameterPrefix: 'rr0');

		$this->assertRefused(
			'listContains',
			['subquery' => new RelatedRowSubquery(target: $target, inner: $inner), 'outerField' => $field],
			"No related-row SQL for engine 'sqlite'."
		);
		$this->assertRefused('jsonField', ['engine' => 'sqlite', 'field' => $field], "No related-row SQL for engine 'sqlite'.", RelatedRowColumnSql::class);
	}//end testAnUnknownEngineIsRefusedForListsAndJsonFields()
}//end class
