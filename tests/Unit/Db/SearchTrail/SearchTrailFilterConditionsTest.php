<?php

/**
 * SearchTrailFilterConditionsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\SearchTrail
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\SearchTrail;

use OCA\OpenRegister\Db\SearchTrail\SearchTrailFilterConditions;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailFilterRun;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests the filter conditions moved out of SearchTrailMapper, one value shape at a time.
 */
final class SearchTrailFilterConditionsTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * Each value shape with the WHERE call it adds.
	 *
	 * @return array<string, array{mixed, string}>
	 */
	public static function values(): array {
		return [
			'equality'    => ['alpha', '#1 andWhere(eq(search_term, :p1, NULL))'],
			'comma list'  => ['alpha, beta', '#1 andWhere(in(search_term, :p1, NULL))'],
			'is null'     => ['IS NULL', '#1 andWhere(isNull(search_term))'],
			'is not null' => ['IS NOT NULL', '#1 andWhere(isNotNull(search_term))'],
			'any of'      => [['alpha', 'IS NULL'], '#1 andWhere(orX(eq(search_term, :p1, NULL), isNull(search_term)))'],
		];
	}//end values()

	/**
	 * Applying a value adds exactly its one andWhere.
	 *
	 * @param mixed  $value     The filter value.
	 * @param string $predicate The andWhere call it must add.
	 *
	 * @return void
	 */
	#[DataProvider('values')]
	public function testEachValueAddsOneCondition(mixed $value, string $predicate): void {
		$qb = $this->recordingBuilder();

		(new SearchTrailFilterConditions())->apply(run: new SearchTrailFilterRun(qb: $qb, field: 'search_term'), value: $value);

		$where = array_values(array_filter($this->queryLog, fn (string $line): bool => str_contains($line, 'andWhere(')));
		$this->assertSame([$predicate], $where);
	}//end testEachValueAddsOneCondition()

	/**
	 * An empty any-of list adds nothing.
	 *
	 * @return void
	 */
	public function testEmptyListAddsNothing(): void {
		$qb = $this->recordingBuilder();

		(new SearchTrailFilterConditions())->apply(run: new SearchTrailFilterRun(qb: $qb, field: 'search_term'), value: []);

		$this->assertSame([], array_values(array_filter($this->queryLog, fn (string $line): bool => str_contains($line, 'andWhere('))));
	}//end testEmptyListAddsNothing()
}//end class
