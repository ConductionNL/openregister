<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileActors;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFilePlanner;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFilePreparation;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Preparation plans every item and resolves the acting user from the run context.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
class WriteFilePreparationTest extends TestCase {

	private function preparation(bool $enabled): WriteFilePreparation {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => vsprintf($text, $params));
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn($enabled);
		$user->method('getUID')->willReturn('betalingen');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($user);

		return new WriteFilePreparation(new WriteFilePlanner($l10n), new WriteFileActors($users, $l10n));
	}

	private function call(array $items): FlowNodeCall {
		return new FlowNodeCall(items: $items, config: ['fileName' => '{{n}}.txt'], context: ['runAs' => 'betalingen']);
	}

	public function testPlansEveryItem(): void {
		$writes = $this->preparation(true)->writesFor($this->call([['json' => ['uuid' => 'a', 'n' => '1', 'content' => 'x']], ['json' => ['uuid' => 'b', 'n' => '2', 'content' => 'y']]]));

		$this->assertCount(2, $writes);
		$this->assertSame('1.txt', $writes[0]['name']);
		$this->assertSame('b', $writes[1]['uuid']);
	}

	public function testAnItemWithoutAnObjectRefusesThePlan(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Item 0 names no object');
		$this->preparation(true)->writesFor($this->call([['json' => ['n' => '1', 'content' => 'x']]]));
	}

	public function testResolvesTheEnabledActingUser(): void {
		$this->assertSame('betalingen', $this->preparation(true)->actorFor($this->call([]))->getUID());
	}

	public function testADisabledActingUserIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->preparation(false)->actorFor($this->call([]));
	}
}
