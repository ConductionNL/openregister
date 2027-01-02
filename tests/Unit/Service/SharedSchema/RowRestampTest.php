<?php

/**
 * Unit tests for RowRestamp.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SharedSchema
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\SharedSchema;

use OCA\OpenRegister\Service\SharedSchema\RowRestamp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the register-bounded `_uri` rewrite parameters of a restamp.
 *
 * @spec openspec/changes/archive/2026-10-30-dedupe-shared-schemas/proposal.md
 */
#[CoversClass(RowRestamp::class)]
final class RowRestampTest extends TestCase {

	/**
	 * The old and new segments carry the register id, and the match pattern finds the old one anywhere.
	 *
	 * @return void
	 */
	public function testTheUriRewriteIsBoundedByTheRegister(): void {
		$restamp = new RowRestamp(registerId: 4, oldId: 17, newId: 42);

		$this->assertSame(
			['old' => '/4/17/', 'new' => '/4/42/', 'match' => '%/4/17/%'],
			$restamp->uriRewriteParameters()
		);
	}//end testTheUriRewriteIsBoundedByTheRegister()
}//end class
