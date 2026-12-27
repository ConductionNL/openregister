<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DsarNewCasePayload;
use PHPUnit\Framework\TestCase;

/**
 * The payload a new case is saved with: no identity, and its legal deadline.
 */
final class DsarNewCasePayloadTest extends TestCase {
	public function testDropsIdentityAndFrameworkKeysButKeepsOtherSelfKeys(): void {
		$payload = (new DsarNewCasePayload())->fromRequest(params: [
			'_route' => 'x', 'id' => 'a', 'uuid' => 'b', 'subject' => 'Jan',
			'@self' => ['id' => 'c', 'uuid' => 'd', 'owner' => 'admin'],
		]);

		$this->assertSame(['subject' => 'Jan', '@self' => ['owner' => 'admin']], $payload);
	}

	public function testDropsSelfWhenOnlyIdentityWasInIt(): void {
		$payload = (new DsarNewCasePayload())->fromRequest(params: ['@self' => ['id' => 'c'], 'subject' => 'Jan']);

		$this->assertSame(['subject' => 'Jan'], $payload);
	}

	public function testStampsDueAtOneMonthAfterReceivedAt(): void {
		$payload = (new DsarNewCasePayload())->fromRequest(params: ['receivedAt' => '2026-01-10T00:00:00+00:00']);

		$this->assertSame('2026-02-10', substr((string)$payload['dueAt'], 0, 10));
	}

	public function testKeepsADueAtTheCallerSent(): void {
		$payload = (new DsarNewCasePayload())->fromRequest(params: ['receivedAt' => '2026-01-10', 'dueAt' => '2026-03-01']);

		$this->assertSame('2026-03-01', $payload['dueAt']);
	}

	public function testLeavesAnUnparseableOrMissingReceivedAtAlone(): void {
		$this->assertArrayNotHasKey('dueAt', (new DsarNewCasePayload())->fromRequest(params: ['receivedAt' => 'not a date']));
		$this->assertArrayNotHasKey('dueAt', (new DsarNewCasePayload())->fromRequest(params: ['receivedAt' => '']));
		$this->assertArrayNotHasKey('dueAt', (new DsarNewCasePayload())->fromRequest(params: []));
	}
}
