<?php

/**
 * RelatedRowNarrowingTest
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use Error;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use OCA\OpenRegister\Service\Query\RelatedRowNarrowing;
use OCA\OpenRegister\Service\Query\RelatedRowSource;
use PHPUnit\Framework\TestCase;

/**
 * A narrowing bundles one related-row block with the related table it narrows over.
 */
class RelatedRowNarrowingTest extends TestCase {

	/**
	 * The narrowing hands back the block and the source it was built with.
	 *
	 * @return void
	 */
	public function testItKeepsTheBlockAndTheSource(): void {
		$filter = new RelatedRowFilter(schema: 'besluit', foreignKey: 'zaak', conditions: ['status' => 'open']);
		$source = new RelatedRowSource(schema: $this->schema(), tableName: 'oc_openregister_table_1_2', alias: 'rr0', scope: ['register' => 1]);

		$narrowing = new RelatedRowNarrowing(filter: $filter, source: $source);

		$this->assertSame($filter, $narrowing->filter);
		$this->assertSame($source, $narrowing->source);
		$this->assertSame(RelatedRowFilter::DIRECTION_INVERSE, $narrowing->filter->direction);
		$this->assertSame('rr0', $narrowing->source->alias);
		$this->assertSame('oc_openregister_table_1_2', $narrowing->source->tableName);
	}//end testItKeepsTheBlockAndTheSource()

	/**
	 * The source's text columns are its plain string properties: not dates or times, not other types.
	 *
	 * @return void
	 */
	public function testTheSourceNamesOnlyItsPlainStringColumnsAsText(): void {
		$narrowing = new RelatedRowNarrowing(
			filter: new RelatedRowFilter(schema: 'besluit', foreignKey: 'zaak', conditions: [], direction: RelatedRowFilter::DIRECTION_FORWARD),
			source: new RelatedRowSource(schema: $this->schema(), tableName: 'oc_openregister_table_1_2', alias: 'rr0', scope: [])
		);

		$this->assertSame(['title', 'code'], $narrowing->source->textColumns());
	}//end testTheSourceNamesOnlyItsPlainStringColumnsAsText()

	/**
	 * The block cannot be swapped once the narrowing is built.
	 *
	 * @return void
	 */
	public function testTheBlockCannotChangeAfterwards(): void {
		$narrowing = new RelatedRowNarrowing(
			filter: new RelatedRowFilter(schema: 'besluit', foreignKey: 'zaak', conditions: []),
			source: new RelatedRowSource(schema: $this->schema(), tableName: 't', alias: 'rr0', scope: [])
		);

		$this->expectException(Error::class);
		$narrowing->filter = new RelatedRowFilter(schema: 'other', foreignKey: 'x', conditions: []);
	}//end testTheBlockCannotChangeAfterwards()

	/**
	 * A schema with string, date, time, number and malformed properties.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'title' => ['type' => 'string'],
				'decided' => ['type' => 'string', 'format' => 'date'],
				'stamp' => ['type' => 'string', 'format' => 'date-time'],
				'legacy' => ['type' => 'string', 'format' => 'datetime'],
				'at' => ['type' => 'string', 'format' => 'time'],
				'amount' => ['type' => 'number'],
				'code' => ['type' => 'string', 'format' => 'uuid'],
				'broken' => 'string',
			]
		);

		return $schema;
	}//end schema()
}//end class
