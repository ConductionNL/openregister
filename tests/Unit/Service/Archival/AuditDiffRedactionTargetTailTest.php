<?php

/**
 * Tail tests for AuditDiffRedactionTarget::leftovers().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\AuditDiffRedactionTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A diff that does not serialise, and removed values that are not text.
 */
#[CoversClass(AuditDiffRedactionTarget::class)]
final class AuditDiffRedactionTargetTailTest extends TestCase {

	/**
	 * A redacted diff with invalid UTF-8 cannot be read back, which is reported as a leftover.
	 *
	 * @return void
	 */
	public function testADiffThatDoesNotSerialiseIsReported(): void {
		$this->assertSame(
			['the redacted diff could not be read back'],
			(new AuditDiffRedactionTarget())->leftovers(['note' => ['old' => "\xB1\x31", 'new' => null]], ['Jan'])
		);
	}//end testADiffThatDoesNotSerialiseIsReported()

	/**
	 * A removed value that is a list is not searched for; a text value still is.
	 *
	 * @return void
	 */
	public function testANonScalarRemovedValueIsNotALeftover(): void {
		$this->assertSame(
			['Jan'],
			(new AuditDiffRedactionTarget())->leftovers(['note' => ['old' => null, 'new' => 'Jan Array']], [['Array'], 'Jan'])
		);
	}//end testANonScalarRemovedValueIsNotALeftover()
}//end class
