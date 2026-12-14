<?php

/**
 * Tail tests for AuditTrailAnonymisationTarget: a stored diff entry that is a bare value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#requirement-the-trail-keeps-the-act-and-loses-the-values-req-aao-006
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\AuditTrail\AuditDiffStoreInterface;
use OCA\OpenRegister\Service\Archival\AnonymisationAuthority;
use OCA\OpenRegister\Service\Archival\AnonymisationPlan;
use OCA\OpenRegister\Service\Archival\AnonymisedPayload;
use OCA\OpenRegister\Service\Archival\AuditDiffRedactionTarget;
use OCA\OpenRegister\Service\Archival\AuditTrailAnonymisationTarget;
use OCA\OpenRegister\Service\Audit\AuditResealInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A former value stored as a bare value is still a removed value.
 */
#[CoversClass(AuditTrailAnonymisationTarget::class)]
#[UsesClass(AnonymisationPlan::class)]
#[UsesClass(AnonymisedPayload::class)]
#[UsesClass(AnonymisationAuthority::class)]
#[UsesClass(AuditDiffRedactionTarget::class)]
final class AuditTrailAnonymisationTargetTailTest extends TestCase {

	/**
	 * A bare old name in one property, quoted in another, refuses the redaction.
	 *
	 * @return void
	 */
	public function testABareFormerValueQuotedElsewhereIsRefused(): void {
		$uuid = 'c0ffee00-0000-4000-8000-000000000042';
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->willReturn(
			[7 => ['name' => 'Piet Pietersen', 'note' => ['old' => null, 'new' => 'gebeld met Piet Pietersen']]]
		);
		$chain = $this->createMock(AuditResealInterface::class);
		$chain->expects($this->never())->method('verifyChain');
		$before = ['name' => 'Jan Jansen', 'status' => 'open'];
		$plan = new AnonymisationPlan(
			$uuid,
			'persoonsgegevens',
			new AnonymisedPayload($before, ['name' => 'hash-name', 'status' => 'open'], ['name'], ['status']),
			'salt-fp-1'
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('audit row 7 would still hold 1 removed value(s)');

		(new AuditTrailAnonymisationTarget($store, $chain, new AnonymisationAuthority('archivist-1', 'Anna Archief', 'Besluit 2026/14')))->prepare($plan);
	}//end testABareFormerValueQuotedElsewhereIsRefused()
}//end class
