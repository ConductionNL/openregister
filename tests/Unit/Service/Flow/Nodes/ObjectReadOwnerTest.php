<?php

/**
 * Unit tests for ObjectReadOwner: an object read runs as the run's `runAs`, and only as an existing, enabled account.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadOwner;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\ObjectReadOwner
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation
 */
final class ObjectReadOwnerTest extends TestCase {

	/**
	 * The owner resolver over a user manager that knows `alice` (enabled) and `dormant` (disabled).
	 *
	 * @param list<string> $asked Receives every uid the user manager is asked for.
	 *
	 * @return ObjectReadOwner
	 */
	private function owners(array &$asked = []): ObjectReadOwner {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			function (string $uid) use (&$asked): ?IUser {
				$asked[] = $uid;
				if (in_array($uid, ['alice', 'dormant'], true) === false) {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$user->method('isEnabled')->willReturn($uid === 'alice');
				return $user;
			}
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);

		return new ObjectReadOwner(userManager: $users, presentation: new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class)));
	}//end owners()

	/**
	 * The run's `runAs`, trimmed, is the account the read runs as.
	 *
	 * @return void
	 */
	public function testTheRunAsAccountIsTheOwner(): void {
		$asked = [];
		$owner = $this->owners($asked)->resolveOwner(context: ['runAs' => '  alice ', 'triggeredBy' => 'bob']);

		$this->assertSame('alice', $owner->getUID());
		$this->assertSame(['alice'], $asked);
	}//end testTheRunAsAccountIsTheOwner()

	/**
	 * A run without `runAs` is refused, even when it names who triggered it.
	 *
	 * @return void
	 */
	public function testARunWithoutRunAsIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('has no acting identity (runAs)');

		$this->owners()->resolveOwner(context: ['triggeredBy' => 'alice', 'runAs' => '   ']);
	}//end testARunWithoutRunAsIsRefused()

	/**
	 * A `runAs` that is no user account is refused, naming the uid.
	 *
	 * @return void
	 */
	public function testAnUnknownAccountIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('"ghost" (runAs) is not a user account');

		$this->owners()->resolveOwner(context: ['runAs' => 'ghost']);
	}//end testAnUnknownAccountIsRefused()

	/**
	 * A disabled account is refused rather than read on behalf of.
	 *
	 * @return void
	 */
	public function testADisabledAccountIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('"dormant" (runAs) is a disabled account');

		$this->owners()->resolveOwner(context: ['runAs' => 'dormant']);
	}//end testADisabledAccountIsRefused()
}//end class
