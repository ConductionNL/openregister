<?php

/**
 * SearchAnswerRowsTest: every shape a search answers in is read as plain rows.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/cross-register-existence-query/spec.md#requirement-a-caller-can-ask-whether-a-row-exists-without-reading-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use JsonSerializable;
use OCA\OpenRegister\Service\SearchAnswerRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A bare list and a paged envelope give the same rows; entities become arrays; non-rows drop out.
 */
#[CoversClass(SearchAnswerRows::class)]
final class SearchAnswerRowsTest extends TestCase {

	/**
	 * A bare list of arrays is read as it is.
	 *
	 * @return void
	 */
	public function testBareListIsReadAsRows(): void {
		$rows = [['id' => 'a'], ['id' => 'b']];

		$this->assertSame(expected: $rows, actual: (new SearchAnswerRows())->of(value: $rows));
	}//end testBareListIsReadAsRows()

	/**
	 * A paged envelope is read through its `results` list, and its paging keys are not rows.
	 *
	 * @return void
	 */
	public function testPagedEnvelopeIsReadThroughResults(): void {
		$answer = ['results' => [['id' => 'a']], 'total' => 1, 'page' => 1];

		$this->assertSame(expected: [['id' => 'a']], actual: (new SearchAnswerRows())->of(value: $answer));
	}//end testPagedEnvelopeIsReadThroughResults()

	/**
	 * A serialisable entity becomes its array; scalars, nulls and plain objects drop out.
	 *
	 * @return void
	 */
	public function testEntitiesBecomeArraysAndNonRowsDropOut(): void {
		$entity = new class implements JsonSerializable {

			/**
			 * The entity's array form.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'e'];
			}//end jsonSerialize()
		};

		$answer = ['results' => [$entity, 'text', 3, null, new \stdClass(), ['id' => 'b']]];

		$this->assertSame(
			expected: [['id' => 'e'], ['id' => 'b']],
			actual: (new SearchAnswerRows())->of(value: $answer)
		);
	}//end testEntitiesBecomeArraysAndNonRowsDropOut()

	/**
	 * An answer that is no list at all, or an envelope whose results are not a list, has no rows.
	 *
	 * @return void
	 */
	public function testNonListAnswersHaveNoRows(): void {
		$rows = new SearchAnswerRows();

		$this->assertSame(expected: [], actual: $rows->of(value: null));
		$this->assertSame(expected: [], actual: $rows->of(value: 'nothing'));
		$this->assertSame(expected: [], actual: $rows->of(value: ['results' => 'nothing']));
	}//end testNonListAnswersHaveNoRows()
}//end class
