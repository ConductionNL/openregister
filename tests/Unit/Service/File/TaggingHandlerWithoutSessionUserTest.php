<?php

/**
 * TaggingHandler tag creation without a session user.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Files\Service\File\TaggingHandler;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCP\IUser;
use OCP\IUserSession;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use OCP\SystemTag\TagCreationForbiddenException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Nextcloud creates a system tag only for a session user. Without one,
 * OpenRegister creates its own object tag and app bookkeeping tags with an
 * allow-listed prefix as its file-owner account, and nothing else.
 *
 * @covers \OCA\OpenRegister\Files\Service\File\TaggingHandler
 */
class TaggingHandlerWithoutSessionUserTest extends TestCase {

	/**
	 * Attach tags to a file and record which tags were created, and as whom.
	 *
	 * @param IUser|null $sessionUser The request's session user.
	 * @param array<int, string> $tags The tags to attach.
	 * @param array<int, IUser|null> $activeUsers Receives each volatile active user set, in order.
	 *
	 * @return array<string, string> The created tag names, mapped to the user they were created as ('' for none).
	 */
	private function attach(?IUser $sessionUser, array $tags, array &$activeUsers = []): array {
		$active = $sessionUser;
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $active);
		$session->method('setVolatileActiveUser')->willReturnCallback(
			function (?IUser $user) use (&$active, &$activeUsers): void {
				$active = $user;
				$activeUsers[] = $user;
			}
		);

		$created = [];
		$manager = $this->createMock(ISystemTagManager::class);
		$manager->method('getAllTags')->willReturn([]);
		$manager->method('createTag')->willReturnCallback(
			function (string $tagName) use (&$created, &$active): ISystemTag {
				// Nextcloud's own rule: no session user, no new tag.
				if ($active === null) {
					throw new TagCreationForbiddenException('Tag creation forbidden');
				}

				$created[$tagName] = $active->getUID();
				$tag = $this->createMock(ISystemTag::class);
				$tag->method('getId')->willReturn((string)count($created));
				$tag->method('getName')->willReturn($tagName);

				return $tag;
			}
		);

		$mapper = $this->createMock(ISystemTagObjectMapper::class);
		$mapper->method('getTagIdsForObjects')->willReturn([]);

		$account = $this->createMock(FileAccountInterface::class);
		$account->method('getUser')->willReturn($this->user(uid: 'OpenRegister'));

		$handler = new TaggingHandler($manager, $mapper, $this->createMock(LoggerInterface::class), $session, $account);
		$handler->attachTagsToFile(fileId: '12', tags: $tags);

		return $created;
	}//end attach()

	/**
	 * A user with a uid.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser The user.
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * The object tag and an app's allow-listed tag are created as the file owner; a free label is not created.
	 *
	 * @return void
	 */
	public function testAnAnonymousWriteCreatesOnlyAllowListedTagsAsTheFileOwner(): void {
		$activeUsers = [];
		$created = $this->attach(
			sessionUser: null,
			tags: ['object:3f2c-uuid', 'portaliq-form-field:bijlage', 'anything-a-visitor-typed'],
			activeUsers: $activeUsers
		);

		$this->assertSame(['object:3f2c-uuid' => 'OpenRegister', 'portaliq-form-field:bijlage' => 'OpenRegister'], $created);
		$this->assertNull(end($activeUsers), 'the request is anonymous again afterwards');
	}//end testAnAnonymousWriteCreatesOnlyAllowListedTagsAsTheFileOwner()

	/**
	 * A signed-in caller creates every tag as itself, as before.
	 *
	 * @return void
	 */
	public function testASessionUserCreatesTagsAsItself(): void {
		$activeUsers = [];
		$created = $this->attach(
			sessionUser: $this->user(uid: 'marieke'),
			tags: ['object:3f2c-uuid', 'invoice'],
			activeUsers: $activeUsers
		);

		$this->assertSame(['object:3f2c-uuid' => 'marieke', 'invoice' => 'marieke'], $created);
		$this->assertSame([], $activeUsers, 'the active user is never switched');
	}//end testASessionUserCreatesTagsAsItself()

	/**
	 * Only a name with something after an allow-listed prefix qualifies.
	 *
	 * @return void
	 */
	public function testOnlyAPrefixedNameIsSystemCreatable(): void {
		$this->assertTrue(TaggingHandler::isSystemCreatable(tagName: 'object:3f2c'));
		$this->assertTrue(TaggingHandler::isSystemCreatable(tagName: 'portaliq-form-field:bijlage'));
		$this->assertFalse(TaggingHandler::isSystemCreatable(tagName: 'object:'));
		$this->assertFalse(TaggingHandler::isSystemCreatable(tagName: 'portaliq-form-field:'));
		$this->assertFalse(TaggingHandler::isSystemCreatable(tagName: 'invoice'));
		$this->assertFalse(TaggingHandler::isSystemCreatable(tagName: 'xobject:3f2c'));
	}//end testOnlyAPrefixedNameIsSystemCreatable()
}//end class
