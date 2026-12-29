<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\Flow\Nodes\WriteFileActors;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The acting user is `runAs`, else `triggeredBy`, and must be an enabled account.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
 */
class WriteFileActorsTest extends TestCase {

	private function actors(): WriteFileActors {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => vsprintf($text, $params));
		$on = $this->createMock(IUser::class);
		$on->method('isEnabled')->willReturn(true);
		$off = $this->createMock(IUser::class);
		$off->method('isEnabled')->willReturn(false);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(static fn (string $uid): ?IUser => ['on' => $on, 'off' => $off][$uid] ?? null);
		return new WriteFileActors($users, $l10n);
	}

	public function testRunAsBeatsTriggeredBy(): void {
		$user = $this->actors()->actingUser(['runAs' => 'on', 'triggeredBy' => 'off']);
		$this->assertTrue($user->isEnabled());
	}

	public function testFallsBackToTriggeredBy(): void {
		$this->assertTrue($this->actors()->actingUser(['runAs' => ' ', 'triggeredBy' => 'on'])->isEnabled());
	}

	public function testRefusesNobody(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('acts as nobody');
		$this->actors()->actingUser([]);
	}

	public function testRefusesADisabledOrUnknownAccount(): void {
		foreach (['off', 'ghost'] as $uid) {
			try {
				$this->actors()->actingUser(['runAs' => $uid]);
				$this->fail('Expected a refusal for ' . $uid);
			} catch (RuntimeException $e) {
				$this->assertStringContainsString($uid, $e->getMessage());
			}
		}
	}
}
