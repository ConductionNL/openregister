<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-marking-must-be-written-as-a-delta-never-as-a-whole-overwrite
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowRunValues;
use PHPUnit\Framework\TestCase;

/**
 * A stream id is stable per run and path; a stored marking reads as place to token count.
 */
class FlowRunValuesTest extends TestCase {

	/**
	 * The same run and path give the same 32-character id; another path or run gives another.
	 *
	 * @return void
	 */
	public function testAStreamIdIsStablePerRunAndPath(): void {
		$id = FlowRunValues::streamIdFor(runUuid: 'run-1', path: '0.1');

		self::assertSame(expected: substr(string: sha1(string: 'run-1|0.1'), offset: 0, length: 32), actual: $id);
		self::assertSame(expected: 32, actual: strlen(string: $id));
		self::assertSame(expected: $id, actual: FlowRunValues::streamIdFor(runUuid: 'run-1', path: '0.1'));
		self::assertNotSame(expected: $id, actual: FlowRunValues::streamIdFor(runUuid: 'run-1', path: '0.2'));
		self::assertNotSame(expected: $id, actual: FlowRunValues::streamIdFor(runUuid: 'run-2', path: '0.1'));
	}//end testAStreamIdIsStablePerRunAndPath()

	/**
	 * A list of places reads as one token each; a map keeps its counts, at least one.
	 *
	 * @return void
	 */
	public function testAMarkingReadsAsPlaceToTokens(): void {
		self::assertSame(expected: ['start' => 1, 'review' => 1], actual: FlowRunValues::normaliseMarking(places: ['start', 'review']));
		self::assertSame(
			expected: ['join' => 2, 'empty' => 1, 'text' => 3],
			actual: FlowRunValues::normaliseMarking(places: ['join' => 2, 'empty' => 0, 'text' => '3'])
		);
	}//end testAMarkingReadsAsPlaceToTokens()

	/**
	 * Anything that is not an array is an empty marking.
	 *
	 * @return void
	 */
	public function testANonArrayIsAnEmptyMarking(): void {
		self::assertSame(expected: [], actual: FlowRunValues::normaliseMarking(places: null));
		self::assertSame(expected: [], actual: FlowRunValues::normaliseMarking(places: '{"start":1}'));
	}//end testANonArrayIsAnEmptyMarking()
}//end class
