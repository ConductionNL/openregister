<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of RelatedRowExistsClause::joinOn and innerFieldExpression:
 * the join condition is exactly the row part of the EXISTS clause (schema
 * pin on JSON storage, the key, not deleted, the access predicate), a blank
 * access predicate is refused, and an inner field renders the same
 * expression the EXISTS clause compares.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Query\RelatedRowExistsClause;
use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use OCA\OpenRegister\Service\Query\RelatedRowInnerRow;
use OCA\OpenRegister\Service\Query\RelatedRowSqlTarget;
use OCA\OpenRegister\Service\Query\RelatedRowStorage;
use OCA\OpenRegister\Service\Query\RelatedRowSubquery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowExistsClause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowInnerRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubquery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowBoundCondition::class)]
final class RelatedRowJoinOnTest extends TestCase {

	private function subquery(string $engine, string $storage, string $predicate = 'r0.o = 1'): RelatedRowSubquery {
		return new RelatedRowSubquery(
			target: new RelatedRowSqlTarget(engine: $engine, table: 'tbl', outerAlias: 't', layout: new RelatedRowStorage(shape: $storage)),
			inner: new RelatedRowInnerRow(alias: 'r0', accessPredicate: $predicate, parameterPrefix: 'p0')
		);
	}//end subquery()

	public function testTheJoinIsTheRowPartOfTheExistsClause(): void {
		$clause = new RelatedRowExistsClause();
		$this->assertSame(
			[
				'sql' => 'r0."schema" = :p0_schema AND r0.object ->> \'caseRef\' = t.uuid AND r0.deleted IS NULL AND (r0.o = 1)',
				'parameters' => ['p0_schema' => 'cp'],
			],
			$clause->joinOn(new RelatedRowFilter('cp', 'caseRef', []), $this->subquery('pgsql', 'json'))
		);
		$this->assertSame(
			['sql' => 'r0.`case_ref` = t._uuid AND r0._deleted IS NULL AND (r0.o = 1)', 'parameters' => []],
			$clause->joinOn(new RelatedRowFilter('cp', 'caseRef', []), $this->subquery('mysql', 'columns'))
		);

		foreach ([['pgsql', 'json'], ['pgsql', 'columns'], ['mysql', 'json'], ['mysql', 'columns']] as [$engine, $storage]) {
			$filter = new RelatedRowFilter('cp', 'caseRef', []);
			$join = $clause->joinOn($filter, $this->subquery($engine, $storage));
			$exists = $clause->render($filter, $this->subquery($engine, $storage));
			$this->assertSame('EXISTS (SELECT 1 FROM tbl r0 WHERE '.$join['sql'].')', $exists['sql'], $engine.'/'.$storage);
			$this->assertSame($exists['parameters'], $join['parameters']);
		}
	}//end testTheJoinIsTheRowPartOfTheExistsClause()

	public function testTheJoinLeavesTheFilterConditionsOut(): void {
		$filter = new RelatedRowFilter('cp', 'caseRef', [['field' => 'title', 'operator' => 'eq', 'value' => 'x']]);
		$join = (new RelatedRowExistsClause())->joinOn($filter, $this->subquery('pgsql', 'json'));
		$this->assertStringNotContainsString('title', $join['sql']);
		$this->assertSame(['p0_schema' => 'cp'], $join['parameters']);
	}//end testTheJoinLeavesTheFilterConditionsOut()

	public function testABlankAccessPredicateIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage(
			'A related-row join needs the access predicate for the related schema. Without it rows the caller may not read would be counted.'
		);
		(new RelatedRowExistsClause())->joinOn(new RelatedRowFilter('cp', 'caseRef', []), $this->subquery('pgsql', 'json', '  '));
	}//end testABlankAccessPredicateIsRefused()

	public function testAnInnerFieldIsTheExpressionTheClauseCompares(): void {
		$clause = new RelatedRowExistsClause();
		$this->assertSame("r0.object ->> 'title'", $clause->innerFieldExpression($this->subquery('pgsql', 'json'), 'title'));
		$this->assertSame('r0.`title`', $clause->innerFieldExpression($this->subquery('mysql', 'columns'), 'title'));
		$this->assertSame('r0.`nested_code`', $clause->innerFieldExpression($this->subquery('mysql', 'columns'), 'nested.code'));

		$filter = new RelatedRowFilter('cp', 'caseRef', [['field' => 'title', 'operator' => 'eq', 'value' => 'x']]);
		$this->assertStringEndsWith(
			' AND '.$clause->innerFieldExpression($this->subquery('pgsql', 'columns'), 'title').' = :p0_c0)',
			$clause->render($filter, $this->subquery('pgsql', 'columns'))['sql']
		);
	}//end testAnInnerFieldIsTheExpressionTheClauseCompares()
}//end class
