<?php

/**
 * The acting identity of an object read step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadOwner;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadOwner::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
final class ObjectReadOwnerTest extends TestCase {

	/**
	 * The resolver over a user manager that knows the given user.
	 *
	 * @param IUser|null $user The user the manager returns.
	 *
	 * @return ObjectReadOwner
	 */
	private function owners(?IUser $user): ObjectReadOwner {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($user);

		return new ObjectReadOwner(
			userManager: $users,
			presentation: new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);
	}//end owners()

	/**
	 * An enabled user named by runAs is the owner, whitespace trimmed.
	 *
	 * @return void
	 */
	public function testAnEnabledRunAsUserIsTheOwner(): void {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(true);

		$this->assertSame($user, $this->owners($user)->resolve(context: ['runAs' => ' alice ']));
	}//end testAnEnabledRunAsUserIsTheOwner()

	/**
	 * No runAs, or an unknown or disabled user, is refused with a reason that names the problem.
	 *
	 * @return void
	 */
	public function testMissingUnknownAndDisabledIdentitiesAreRefused(): void {
		$disabled = $this->createMock(IUser::class);
		$disabled->method('isEnabled')->willReturn(false);

		$cases = [
			[null, ['runAs' => '  '], 'no acting identity'],
			[null, ['runAs' => 'bob'], 'is not a user account'],
			[$disabled, ['runAs' => 'bob'], 'is a disabled account'],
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
