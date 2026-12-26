<?php

/**
 * How a declared import match key becomes a list of property names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core\Import;

use OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchKey;
use PHPUnit\Framework\TestCase;

/**
 * MatchKey::normalise() splits, trims, drops blanks and keeps the first of a repeat.
 */
final class MatchKeyTest extends TestCase {

	public function testNoKeyIsAnEmptyList(): void {
		$this->assertSame([], MatchKey::normalise(null));
		$this->assertSame([], MatchKey::normalise(''));
		$this->assertSame([], MatchKey::normalise([]));
	}

	public function testAStringIsSplitOnCommasAndTrimmed(): void {
		$this->assertSame(['bsn', 'naam'], MatchKey::normalise(' bsn , naam,,bsn '));
	}

	public function testAListIsTrimmedAndItsBlanksDropped(): void {
		$this->assertSame(['bsn', '1'], MatchKey::normalise(['bsn', ' ', 1]));
	}

	public function testARepeatKeepsItsFirstPosition(): void {
		$this->assertSame(['naam', 'bsn'], MatchKey::normalise(['naam', 'bsn', ' naam']));
	}

	public function testTheResultIsAList(): void {
		$this->assertTrue(array_is_list(MatchKey::normalise('a,,b,a,c')));
		$this->assertSame(['a', 'b', 'c'], MatchKey::normalise('a,,b,a,c'));
	}
}
