<?php

/**
 * The acting identity of an extend-references step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ExtendRunOwner;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\ExtendRunOwner
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\ExtendReferenceScope
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation
 */
final class ExtendRunOwnerTest extends TestCase {

	/**
	 * The resolver over a user manager that knows the given user.
	 *
	 * @param IUser|null $user The user the manager returns.
	 *
	 * @return ExtendRunOwner
	 */
	private function owners(?IUser $user): ExtendRunOwner {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($user);

		return new ExtendRunOwner(
			userManager: $users,
			presentation: new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);
	}//end owners()

	/**
	 * The scope pairs the properties with the enabled run-as user.
	 *
	 * @return void
	 */
	public function testTheScopeHoldsThePropertiesAndTheOwner(): void {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(true);

		$scope = $this->owners($user)->scope(properties: ['a', 'b.c'], context: ['runAs' => 'alice']);

		$this->assertSame(['a', 'b.c'], $scope->properties);
		$this->assertSame($user, $scope->owner);
	}//end testTheScopeHoldsThePropertiesAndTheOwner()

	/**
	 * No runAs, an unknown user and a disabled user are each refused.
	 *
	 * @return void
	 */
	public function testMissingUnknownAndDisabledIdentitiesAreRefused(): void {
		$disabled = $this->createMock(IUser::class);
		$disabled->method('isEnabled')->willReturn(false);

		$cases = [
			[null, [], 'no acting identity'],
			[null, ['runAs' => 'bob'], 'is not an enabled user account'],
			[$disabled, ['runAs' => 'bob'], 'is not an enabled user account'],
		];
		foreach ($cases as [$user, $context, $reason]) {
			try {
				$this->owners($user)->resolve(context: $context);
				$this->fail('Expected a refusal: ' . $reason);
			} catch (\RuntimeException $e) {
				$this->assertStringContainsString($reason, $e->getMessage());
			}
		}
	}//end testMissingUnknownAndDisabledIdentitiesAreRefused()
}//end class
