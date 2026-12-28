<?php

/**
 * Unit tests for ReferenceRelinkUuids: how one scalar reference to a merge's loser moves to the survivor.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

use OCA\OpenRegister\Service\Merge\ReferenceRelinkUuids;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReferenceRelinkUuids::class)]
final class ReferenceRelinkUuidsTest extends TestCase {

	private function uuids(): ReferenceRelinkUuids {
		return new ReferenceRelinkUuids(loserUuid: 'loser-1', survivorUuid: 'survivor-2');
	}

	public function testTheLoserUuidBecomesTheSurvivor(): void {
		$this->assertSame('survivor-2', $this->uuids()->rewriteScalar(value: 'loser-1'));
	}

	public function testAUriKeepsItsPrefix(): void {
		$this->assertSame(
			'https://example.org/api/objects/survivor-2',
			$this->uuids()->rewriteScalar(value: 'https://example.org/api/objects/loser-1')
		);
	}

	public function testAValueThatDoesNotNameTheLoserIsUnchanged(): void {
		$this->assertSame('other-3', $this->uuids()->rewriteScalar(value: 'other-3'));
		$this->assertSame('xloser-1', $this->uuids()->rewriteScalar(value: 'xloser-1'));
		$this->assertSame('loser-1/child', $this->uuids()->rewriteScalar(value: 'loser-1/child'));
	}

	public function testTheUuidsAreKeptAsGiven(): void {
		$this->assertSame('loser-1', $this->uuids()->loserUuid);
		$this->assertSame('survivor-2', $this->uuids()->survivorUuid);
	}
}//end class
