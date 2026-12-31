<?php

/**
 * Unit tests for NoteSourceVersions: numbers compare as numbers, dated texts as times,
 * anything else as text.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\NoteSourceVersions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\NoteSourceVersions::class)]
final class NoteSourceVersionsTest extends TestCase {

	/**
	 * @return array<string, array{0: string, 1: string, 2: int}> Left, right and the expected sign.
	 */
	public static function versions(): array {
		return [
			'numbers as numbers, not as text' => ['10', '9', 1],
			'equal numbers in another spelling' => ['2.5', '2.50', 0],
			'a smaller number' => ['3', '12', -1],
			'times across zones' => ['2026-01-01T10:00:00+02:00', '2026-01-01T09:00:00Z', -1],
			'the same moment in two zones' => ['2026-01-01T10:00:00+01:00', '2026-01-01T09:00:00Z', 0],
			'a later day' => ['2026-02-01', '2026-01-31T23:59:59Z', 1],
			// Both words parse as times (now after yesterday, so 1), but as text "now" sorts before "yesterday".
			'words as text, never as a parsed time' => ['now', 'yesterday', -1],
			'a date against a word is text' => ['2026-01-01', 'v2', -1],
		];
	}//end versions()

	#[DataProvider('versions')]
	public function testTwoVersionsCompare(string $left, string $right, int $sign): void {
		$result = (new NoteSourceVersions())->compare($left, $right);

		$this->assertSame($sign, $result <=> 0);
		$this->assertSame(-$sign, (new NoteSourceVersions())->compare($right, $left) <=> 0, 'the comparison is symmetric');
	}//end testTwoVersionsCompare()
}//end class
