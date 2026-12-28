<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use OCA\OpenRegister\Service\RedactionPolicy\PolicyIndex;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyLookup;
use PHPUnit\Framework\TestCase;

/**
 * The term lists and the request of one call travel together.
 *
 * @covers \OCA\OpenRegister\Service\RedactionPolicy\PolicyLookup
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */
class PolicyLookupTest extends TestCase {

	/**
	 * It carries the index and the request it was given.
	 *
	 * @return void
	 */
	public function testItCarriesTheIndexAndTheRequest(): void {
		$index  = new PolicyIndex([]);
		$lookup = new PolicyLookup(index: $index, requestRef: 'request-7');

		$this->assertSame($index, $lookup->index);
		$this->assertSame('request-7', $lookup->requestRef);
	}

	/**
	 * Without a request it carries none.
	 *
	 * @return void
	 */
	public function testWithoutARequestItCarriesNone(): void {
		$this->assertNull((new PolicyLookup(index: new PolicyIndex([])))->requestRef);
	}
}
