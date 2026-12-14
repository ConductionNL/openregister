<?php

/**
 * Unit tests for DeferralOptions' default chunk size (Y52).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deferral;

use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface as DeferralPort;
use OCA\OpenRegister\Service\Deferral\DeferralOptions;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralInterface;
use PHPUnit\Framework\TestCase;

/**
 * DeferralOptions writes its default chunk size out so it names nothing;
 * it must stay the deferral contract's DEFAULT_CHUNK_SIZE.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class DeferralOptionsTest extends TestCase {

	/**
	 * The default chunk size is the contract's, and nothing coalesces by default.
	 *
	 * @return void
	 */
	public function testTheDefaultsAreTheContractsDefaults(): void {
		$options = new DeferralOptions();

		self::assertSame(DeferralPort::DEFAULT_CHUNK_SIZE, $options->chunkSize);
		self::assertSame(ListenerDeferralInterface::DEFAULT_CHUNK_SIZE, $options->chunkSize);
		self::assertNull($options->dedupeKey);
	}//end testTheDefaultsAreTheContractsDefaults()
}//end class
