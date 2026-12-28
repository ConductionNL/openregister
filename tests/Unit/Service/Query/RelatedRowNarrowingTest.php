<?php

/**
 * RelatedRowNarrowing: one related-row block and the related table it narrows over.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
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
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use OCA\OpenRegister\Service\Query\RelatedRowNarrowing;
use OCA\OpenRegister\Service\Query\RelatedRowSource;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Query\RelatedRowNarrowing
 */
class RelatedRowNarrowingTest extends TestCase {

	private static function filter(): RelatedRowFilter {
		return new RelatedRowFilter(schema: 'contactmoment', foreignKey: 'zaak', conditions: ['status' => 'open']);
	}

	private static function source(): RelatedRowSource {
		return new RelatedRowSource(
			schema: new Schema(),
			tableName: 'oc_openregister_table_1_7',
			alias: 'rr0',
			scope: ['mode' => 'all', 'uuids' => []]
		);
	}

	public function testTheNarrowingKeepsTheBlockAndTheSourceItWasGiven(): void {
		$filter = self::filter();
		$source = self::source();

		$narrowing = new RelatedRowNarrowing(filter: $filter, source: $source);

		self::assertSame($filter, $narrowing->filter);
		self::assertSame($source, $narrowing->source);
	}

	public function testTheBlockAndTheTableReadThroughTheNarrowing(): void {
		$narrowing = new RelatedRowNarrowing(filter: self::filter(), source: self::source());

		self::assertSame('contactmoment', $narrowing->filter->schema);
		self::assertSame('zaak', $narrowing->filter->foreignKey);
		self::assertSame(['status' => 'open'], $narrowing->filter->conditions);
		self::assertSame(RelatedRowFilter::DIRECTION_INVERSE, $narrowing->filter->direction);
		self::assertSame('oc_openregister_table_1_7', $narrowing->source->tableName);
		self::assertSame('rr0', $narrowing->source->alias);
		self::assertSame(['mode' => 'all', 'uuids' => []], $narrowing->source->scope);
	}

	public function testTheNarrowingIsReadOnly(): void {
		$narrowing = new RelatedRowNarrowing(filter: self::filter(), source: self::source());

		$this->expectException(Error::class);
		$narrowing->source = self::source();
	}
}
