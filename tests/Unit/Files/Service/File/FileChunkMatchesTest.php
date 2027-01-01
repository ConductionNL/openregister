<?php

/**
 * Unit tests for FileChunkMatches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\FileChunkMatches;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The matcher output travels with the organisation of the chunks it was found in.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\FileChunkMatches::class)]
class FileChunkMatchesTest extends TestCase {

	public function testItCarriesTheMatchesAndTheirOrganisation(): void {
		$matches = [
			['chunkId' => 4, 'positionStart' => 10, 'positionEnd' => 15, 'context' => 'see Alice here'],
			['chunkId' => 5, 'positionStart' => 0, 'positionEnd' => 5, 'context' => 'Alice again'],
		];

		$found = new FileChunkMatches(matches: $matches, organisation: 'org-1');

		$this->assertSame($matches, $found->matches);
		$this->assertSame('org-1', $found->organisation);
	}

	public function testChunksWithoutAnOrganisationCarryNull(): void {
		$found = new FileChunkMatches(matches: [], organisation: null);

		$this->assertSame([], $found->matches);
		$this->assertNull($found->organisation);
	}
}//end class
