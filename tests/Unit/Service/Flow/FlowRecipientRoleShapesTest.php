<?php

/**
 * A send-notification step reads every role shape a case carries.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Notifications\Service\Notification\MessageAudience;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationPreferenceServiceInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver;
use OCA\OpenRegister\Notifications\Service\Notification\RateLimiterInterface;
use OCA\OpenRegister\Service\Flow\FlowRecipientAddresses;
use OCA\OpenRegister\Service\Flow\RecipientLookup;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The four role shapes of the spec's case, through the real recipient resolver.
 *
 * Only the user manager is stubbed: `bob`, `carol` and `alice` exist. The
 * single owner object names `carol` as its uid and `alice` as its display
 * name, so reading the display name as a uid would notify a real user who is
 * not the owner.
 *
 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#scenario-role-shapes-on-a-case
 */
class FlowRecipientRoleShapesTest extends TestCase {

	/**
	 * The case item the spec describes.
	 *
	 * @var array<string, mixed>
	 */
	private const ITEM = [
		'handler'        => 'bob',
		'handlerMembers' => ['carol', 'alice'],
		'reviewers'      => [['userId' => 'bob']],
		'owner'          => ['uid' => 'carol', 'displayName' => 'alice'],
	];

	/**
	 * Each field notifies the uids it names and only those.
	 *
	 * @param string             $field    The role field the step addresses.
	 * @param array<int, string> $expected The uids notified.
	 *
	 * @return void
	 */
	#[DataProvider('roleFields')]
	public function testEachRoleFieldNotifiesTheUidsItNames(string $field, array $expected): void {
		$resolved = $this->addresses()->resolveTemplate(
			field: $field,
			lookup: new RecipientLookup(json: self::ITEM, acceptAddresses: false)
		);

		$this->assertSame($expected, $resolved['uids']);
		$this->assertSame([], $resolved['unknown']);
	}//end testEachRoleFieldNotifiesTheUidsItNames()

	/**
	 * The four shapes: a uid, a list of uids, a list of objects, one object.
	 *
	 * @return array<string, array{0: string, 1: array<int, string>}>
	 */
	public static function roleFields(): array {
		return [
			'a uid'              => ['handler', ['bob']],
			'a list of uids'     => ['handlerMembers', ['carol', 'alice']],
			'a list of objects'  => ['reviewers', ['bob']],
			'one object (owner)' => ['owner', ['carol']],
		];
	}//end roleFields()

	/**
	 * The resolver chain a send-notification step uses, over three existing users.
	 *
	 * @return FlowRecipientAddresses
	 */
	private function addresses(): FlowRecipientAddresses {
		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturnCallback(
			static fn (string $uid): bool => in_array($uid, ['bob', 'carol', 'alice'], true)
		);

		return new FlowRecipientAddresses(
			recipientResolver: new MessageAudience(
				recipients: new NotificationRecipientResolver(
					userManager: $users,
					groupManager: $this->createMock(IGroupManager::class),
					logger: $this->createMock(LoggerInterface::class)
				),
				preferences: $this->createMock(NotificationPreferenceServiceInterface::class),
				rateLimiter: $this->createMock(RateLimiterInterface::class)
			)
		);
	}//end addresses()
}//end class
