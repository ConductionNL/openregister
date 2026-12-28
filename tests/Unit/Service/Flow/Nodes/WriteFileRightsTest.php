<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileRights;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A user who may not update the object, or whose right cannot be read, writes nothing.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
 */
class WriteFileRightsTest extends TestCase {

	private function check(callable $answer): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => vsprintf($text, $params));
		$rights = $this->createMock(ObjectUpdateRightsInterface::class);
		$rights->method('mayUpdateObject')->willReturnCallback($answer);
		$actor = $this->createMock(IUser::class);
		$actor->method('getUID')->willReturn('betalingen');
		(new WriteFileRights($rights, $l10n))->assertMayWrite('obj-1', $actor);
	}

	public function testPassesWhenTheUserMayUpdate(): void {
		$this->check(static fn (string $uuid, string $userId): bool => $uuid === 'obj-1' && $userId === 'betalingen');
		$this->addToAssertionCount(1);
	}

	public function testRefusesWhenTheUserMayNot(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('may not change object obj-1');
		$this->check(static fn (): bool => false);
	}

	public function testRefusesWhenTheRightCannotBeRead(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('may not change object obj-1');
		$this->check(static function (): bool {
			throw new \LogicException('boom');
		});
	}
}
