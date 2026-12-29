<?php

/**
 * A seal pass hands each window's counters to its callback.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-bounded-resumable-seal-pass-shall-drain-unsealed-audit-rows-in-chain-order
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\AuditSealCaps;
use OCA\OpenRegister\Service\Audit\AuditSealPass;
use PHPUnit\Framework\TestCase;

final class AuditSealPassTest extends TestCase {

	public function testReportHandsTheCountersToTheCallback(): void {
		$heard = [];
		$pass  = new AuditSealPass(
			caps: new AuditSealCaps(maxRows: 3, deadline: null),
			onWindow: function (array $counters) use (&$heard): void {
				$heard[] = $counters;
			}
		);

		$pass->report(counters: ['rowsSealed' => 2]);

		$this->assertSame([['rowsSealed' => 2]], $heard);
		$this->assertSame(3, $pass->caps->maxRows);
	}

	public function testReportWithoutACallbackDoesNothing(): void {
		$pass = new AuditSealPass(caps: new AuditSealCaps(maxRows: 3, deadline: null));

		$pass->report(counters: ['rowsSealed' => 2]);

		$this->addToAssertionCount(1);
	}
}
