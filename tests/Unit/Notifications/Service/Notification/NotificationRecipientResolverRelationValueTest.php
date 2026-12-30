<?php

/**
 * Characterisation tests for NotificationRecipientResolver::extractUidsFromRelation().
 *
 * Pins every relation shape the method reads — a uid string, a list of uids,
 * a list of objects carrying `userId`, `uid` or `user_id`, and mixtures — and
 * that everything else (null, numbers, empty strings, objects without a uid)
 * names nobody.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\GroupRecipients::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\WatcherRecipients::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver::class)]
final class NotificationRecipientResolverRelationValueTest extends TestCase {

	/**
	 * @return array<string, array{0: mixed, 1: array<int, string>}>
	 */
	public static function relationValues(): array {
		return [
			'null' => [null, []],
			'a uid' => ['alice', ['alice']],
			'an empty string' => ['', []],
			'a number' => [42, []],
			'a list of uids' => [['alice', '', 'bob'], ['alice', 'bob']],
			'objects by userId, uid and user_id' => [[['userId' => 'a'], ['uid' => 'b'], ['user_id' => 'c']], ['a', 'b', 'c']],
			'userId wins over uid' => [[['userId' => 'a', 'uid' => 'b']], ['a']],
			'an empty or non-string uid' => [[['userId' => ''], ['uid' => 7], ['name' => 'x']], []],
			'a null userId falls through to uid' => [[['userId' => null, 'uid' => 'b']], ['b']],
			'a mixture' => [['alice', 3, null, ['uid' => 'bob'], ['carol']], ['alice', 'bob']],
		];
	}

	#[DataProvider('relationValues')]
	public function testRelationShapes(mixed $value, array $expected): void {
		$resolver = new NotificationRecipientResolver(
			$this->createMock(IUserManager::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame($expected, $resolver->extractUidsFromRelation(value: $value));
	}
}//end class
