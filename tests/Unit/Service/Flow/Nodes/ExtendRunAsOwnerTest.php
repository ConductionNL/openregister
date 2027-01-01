<?php

/**
 * The acting identity an extend-references step reads as: an enabled account, or a refusal.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendRunAsOwner;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ExtendRunAsOwnerTest extends TestCase {

	private IUserManager $users;

	private ExtendRunAsOwner $owner;

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $t, array $p = []): string => vsprintf($t, $p)
		);
		$this->users = $this->createMock(IUserManager::class);
		$this->owner = new ExtendRunAsOwner(
			$this->users,
			new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);
	}

	public function testScopeCarriesPropertiesAndTheTrimmedEnabledUser(): void {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(true);
		$this->users->expects($this->once())->method('get')->with('alice')->willReturn($user);

		$scope = $this->owner->scope(['a', 'b.c'], [FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => '  alice ']);

		$this->assertSame(['a', 'b.c'], $scope->properties);
		$this->assertSame($user, $scope->owner);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function missingIdentities(): array {
		return [
			'no runAs key'   => [[]],
			'null runAs'     => [[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => null]],
			'blank runAs'    => [[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => "  \t"]],
			'non-string uid' => [[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => 42]],
		];
	}

	/**
	 * @param array<string, mixed> $context
	 */
	#[DataProvider('missingIdentities')]
	public function testRefusesARunWithoutActingIdentity(array $context): void {
		$this->users->expects($this->never())->method('get');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no acting identity');

		$this->owner->scope(['a'], $context);
	}

	public function testRefusesAnUnknownAccountNamingTheUid(): void {
		$this->users->method('get')->with('ghost')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('"ghost" (runAs) is not an enabled user account');

		$this->owner->scope(['a'], [FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => 'ghost']);
	}

	public function testRefusesADisabledAccount(): void {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(false);
		$this->users->method('get')->with('bob')->willReturn($user);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('"bob" (runAs) is not an enabled user account');

		$this->owner->scope(['a'], [FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => 'bob']);
	}
}
