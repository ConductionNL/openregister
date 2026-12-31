<?php

/**
 * GeneratedIdentifierReadBack: a rendered value read back apart by its format.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierReadBack;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The read-back names each captured number by its placeholder, accepts a sequence that outgrew its pad, and refuses what the format did not render.
 *
 */
#[CoversClass(\OCA\OpenRegister\Service\Schemas\GeneratedIdentifierReadBack::class)]
final class GeneratedIdentifierReadBackTest extends TestCase {

	/**
	 * A year-then-sequence format captures both, by name.
	 *
	 * @return void
	 */
	public function testCapturesYearAndSequenceByName(): void {
		$captured = GeneratedIdentifierReadBack::capture(format: 'Z-{year}-{seq:5}', value: 'Z-2026-00120');

		$this->assertSame(['year' => '2026', 'seq' => '00120'], $captured);
	}//end testCapturesYearAndSequenceByName()

	/**
	 * The same placeholders in the other order still land under the right names.
	 *
	 * @return void
	 */
	public function testOrderDoesNotSwapTheNames(): void {
		$captured = GeneratedIdentifierReadBack::capture(format: '{seq:3}/{year}', value: '007/2025');

		$this->assertSame(['seq' => '007', 'year' => '2025'], $captured);
	}//end testOrderDoesNotSwapTheNames()

	/**
	 * A sequence longer than its pad still reads back; one shorter than its pad does not.
	 *
	 * @return void
	 */
	public function testPadIsALowerBoundOnly(): void {
		$this->assertSame(['seq' => '123456'], GeneratedIdentifierReadBack::capture(format: 'C{seq:5}', value: 'C123456'));
		$this->assertNull(GeneratedIdentifierReadBack::capture(format: 'C{seq:5}', value: 'C1234'));
	}//end testPadIsALowerBoundOnly()

	/**
	 * An unpadded sequence reads one digit or more; a month reads exactly two.
	 *
	 * @return void
	 */
	public function testUnpaddedSequenceAndMonth(): void {
		$this->assertSame(['month' => '03', 'seq' => '9'], GeneratedIdentifierReadBack::capture(format: 'M{month}.{seq}', value: 'M03.9'));
		$this->assertNull(GeneratedIdentifierReadBack::capture(format: 'M{month}.{seq}', value: 'M3.9'));
	}//end testUnpaddedSequenceAndMonth()

	/**
	 * Literal text is matched literally, regex characters included, and the whole value must match.
	 *
	 * @return void
	 */
	public function testLiteralTextIsQuotedAndAnchored(): void {
		$this->assertSame(['seq' => '42'], GeneratedIdentifierReadBack::capture(format: 'A.B+{seq}', value: 'A.B+42'));
		$this->assertNull(GeneratedIdentifierReadBack::capture(format: 'A.B+{seq}', value: 'AxB+42'));
		$this->assertNull(GeneratedIdentifierReadBack::capture(format: 'A.B+{seq}', value: 'A.B+42-extra'));
	}//end testLiteralTextIsQuotedAndAnchored()

	/**
	 * A format without placeholders captures nothing for its own text and refuses any other.
	 *
	 * @return void
	 */
	public function testFormatWithoutPlaceholders(): void {
		$this->assertSame([], GeneratedIdentifierReadBack::capture(format: 'FIXED', value: 'FIXED'));
		$this->assertNull(GeneratedIdentifierReadBack::capture(format: 'FIXED', value: 'OTHER'));
	}//end testFormatWithoutPlaceholders()

	/**
	 * The placeholder expression is the one rendering uses: it finds the three kinds and the pad.
	 *
	 * @return void
	 */
	public function testPlaceholderExpressionFindsEveryKind(): void {
		preg_match_all(GeneratedIdentifierReadBack::PLACEHOLDER, '{seq}{seq:4}{year}{month}{day}', $matches);

		$this->assertSame(['seq', 'seq:4', 'year', 'month'], $matches[1]);
		$this->assertSame(['', '4', '', ''], $matches[2]);
	}//end testPlaceholderExpressionFindsEveryKind()
}//end class
