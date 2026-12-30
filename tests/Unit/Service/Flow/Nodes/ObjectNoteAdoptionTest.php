<?php

/**
 * ObjectNoteAdoption: matching a source comment against the notes an earlier import wrote without a source id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteAdoption;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */
class ObjectNoteAdoptionTest extends TestCase {

	public function testWhitespaceIsCollapsedAndTrimmed(): void {
		$this->assertSame('a b c', (new ObjectNoteAdoption())->normalised("  a \n\t b   c  "));
		$this->assertSame('', (new ObjectNoteAdoption())->normalised(" \n "));
	}

	public function testANoteWithTheSameTextUpToWhitespaceIsAMatch(): void {
		$matches = (new ObjectNoteAdoption())->matches([4 => "Called the\nclient", 5 => 'Other'], 'Called  the client ');
		$this->assertSame([4], $matches);
	}

	public function testEveryMatchingNoteIdIsReturnedAsAnInteger(): void {
		$matches = (new ObjectNoteAdoption())->matches(['7' => 'Same', '8' => 'Same', '9' => 'Different'], 'Same');
		$this->assertSame([7, 8], $matches);
	}

	public function testNothingMatchesWhenNoNoteHasTheText(): void {
		$this->assertSame([], (new ObjectNoteAdoption())->matches([1 => 'A'], 'B'));
		$this->assertSame([], (new ObjectNoteAdoption())->matches([], 'B'));
	}

	public function testALongNoteMatchesALongerCommentThatStartsWithIt(): void {
		$stored  = str_repeat('x', ObjectNoteAdoption::TRUNCATED_AT);
		$matches = (new ObjectNoteAdoption())->matches([3 => $stored], $stored . ' and the cut-off tail');
		$this->assertSame([3], $matches);
	}

	public function testAShortNoteDoesNotMatchALongerCommentThatStartsWithIt(): void {
		$stored = str_repeat('x', ObjectNoteAdoption::TRUNCATED_AT - ObjectNoteAdoption::CUT_SLACK - 1);
		$this->assertSame([], (new ObjectNoteAdoption())->matches([3 => $stored], $stored . ' tail'));
	}

	public function testANoteCutWithinTheSlackMatchesALongerCommentThatStartsWithIt(): void {
		$stored = str_repeat('x', ObjectNoteAdoption::TRUNCATED_AT - ObjectNoteAdoption::CUT_SLACK);
		$this->assertSame([3], (new ObjectNoteAdoption())->matches([3 => $stored], $stored . ' tail'));
	}

	public function testTheMarkerACutAddedIsIgnored(): void {
		$cut = str_repeat('x', ObjectNoteAdoption::TRUNCATED_AT);
		$this->assertSame([3], (new ObjectNoteAdoption())->matches([3 => $cut . ' [...]'], $cut . ' and the rest'));
		$this->assertSame([4], (new ObjectNoteAdoption())->matches([4 => $cut . '…'], $cut . ' and the rest'));
	}

	public function testALongNoteDoesNotMatchACommentThatMerelyContainsIt(): void {
		$stored = str_repeat('x', ObjectNoteAdoption::TRUNCATED_AT);
		$this->assertSame([], (new ObjectNoteAdoption())->matches([3 => $stored], 'head ' . $stored . ' tail'));
	}

	public function testABlankLongNoteNeverMatchesANonBlankComment(): void {
		$this->assertSame([], (new ObjectNoteAdoption())->matches([3 => str_repeat(' ', ObjectNoteAdoption::TRUNCATED_AT)], 'anything'));
	}
}
