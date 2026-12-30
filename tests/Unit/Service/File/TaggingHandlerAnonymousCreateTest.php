<?php

/**
 * TaggingHandler: tags an anonymous write may create.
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

use OCA\OpenRegister\Files\Service\File\TagCaller;
use OCA\OpenRegister\Files\Service\File\TaggingHandler;
use OCA\OpenRegister\Files\Service\File\FileOwnershipHandlerInterface;
use OCP\IUser;
use OCP\IUserSession;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A caller without a Nextcloud user gets `object:` and allow-listed app tags created
 * as openregister's file account, and nothing else; a signed-in caller is unchanged.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\TagCaller::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\TaggingHandler::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\TagColour::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\InternalTagHider::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\NamedTagResolver::class)]
class TaggingHandlerAnonymousCreateTest extends TestCase {

	/**
	 * Who the session held at each createTag call, per tag name.
	 *
	 * @var array<string, string|null>
	 */
	private array $creators = [];

	/**
	 * The session's current subject, as the fake session holds it.
	 *
	 * @var IUser|null
	 */
	private ?IUser $active = null;

	/**
	 * The incognito state is static on OC_User; leave it off for the next test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		\OC_User::setIncognitoMode(false);
		parent::tearDown();
	}//end tearDown()

	/**
	 * The session's user as Nextcloud answers it: none while incognito.
	 *
	 * @return IUser|null The user.
	 */
	private function sessionUser(): ?IUser {
		if (\OC_User::isIncognitoMode() === true) {
			return null;
		}

		return $this->active;
	}//end sessionUser()

	/**
	 * Build a handler whose session starts with $user and whose createTag records the creator.
	 *
	 * @param IUser|null $user       The caller.
	 * @param bool       $failCreate  Whether createTag throws.
	 * @param bool       $failAccount Whether the file account lookup throws.
	 *
	 * @return TaggingHandler The handler.
	 */
	private function handler(?IUser $user, bool $failCreate = false, bool $failAccount = false): TaggingHandler {
		$this->active = $user;

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->sessionUser());
		$session->method('setVolatileActiveUser')->willReturnCallback(
			function (?IUser $next): void {
				$this->active = $next;
			}
		);

		$manager = $this->createMock(ISystemTagManager::class);
		$manager->method('getAllTags')->willReturn([]);
		$manager->method('createTag')->willReturnCallback(
			function (string $tagName) use ($failCreate): ISystemTag {
				$this->creators[$tagName] = $this->sessionUser()?->getUID();
				if ($failCreate === true) {
					throw new RuntimeException('refused');
				}

				$tag = $this->createMock(ISystemTag::class);
				$tag->method('getId')->willReturn((string) count($this->creators));
				$tag->method('getName')->willReturn($tagName);

				return $tag;
			}
		);

		$mapper = $this->createMock(ISystemTagObjectMapper::class);
		$mapper->method('getTagIdsForObjects')->willReturn([]);

		$account = $this->createMock(FileOwnershipHandlerInterface::class);
		if ($failAccount === true) {
			$account->method('getUser')->willThrowException(new RuntimeException('no file account'));
		} else {
			$account->method('getUser')->willReturn($this->user(uid: 'openregister'));
		}

		return new TaggingHandler(
			systemTagManager: $manager,
			systemTagMapper: $mapper,
			logger: $this->createMock(LoggerInterface::class),
			caller: new TagCaller(userSession: $session, systemTagManager: $manager, fileAccount: $account)
		);
	}//end handler()

	/**
	 * A user stub with a uid.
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
	 * An anonymous upload's object link and field tag are created as the file account.
	 *
	 * @return void
	 */
	public function testAnAnonymousWriteCreatesTheObjectAndFieldTagsAsTheFileAccount(): void {
		\OC_User::setIncognitoMode(true);
		$handler = $this->handler(user: null);

		$handler->attachTagsToFile(fileId: '12', tags: [$handler->generateObjectTag('3f2c-uuid'), 'portaliq-form-field:photo']);

		$this->assertSame(
			['object:3f2c-uuid' => 'openregister', 'portaliq-form-field:photo' => 'openregister'],
			$this->creators
		);
		$this->assertNull($this->active, 'the caller has no user again afterwards');
		$this->assertTrue(\OC_User::isIncognitoMode(), 'incognito mode is restored');
	}//end testAnAnonymousWriteCreatesTheObjectAndFieldTagsAsTheFileAccount()

	/**
	 * Any other label, and a bare prefix, are not created as the file account.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-an-anonymous-write-creates-only-allow-listed-tags-as-the-file-account-req-faat-001
	 */
	public function testAnAnonymousCallerCannotMintAnotherTag(): void {
		$handler = $this->handler(user: null);

		$handler->attachTagsToFile(fileId: '12', tags: ['confidential', 'portaliq-form-field:']);

		$this->assertSame(['confidential' => null, 'portaliq-form-field:' => null], $this->creators);
	}//end testAnAnonymousCallerCannotMintAnotherTag()

	/**
	 * A signed-in caller creates with their own rights.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-an-anonymous-write-creates-only-allow-listed-tags-as-the-file-account-req-faat-001
	 */
	public function testASignedInCallerIsUnchanged(): void {
		$handler = $this->handler(user: $this->user(uid: 'sanne'));

		$handler->attachTagsToFile(fileId: '12', tags: ['portaliq-form-field:photo']);

		$this->assertSame(['portaliq-form-field:photo' => 'sanne'], $this->creators);
		$this->assertSame('sanne', $this->active?->getUID());
	}//end testASignedInCallerIsUnchanged()

	/**
	 * A failed create still hands the request back without a user and with incognito as it was.
	 *
	 * @return void
	 */
	public function testAFailedCreateStillRestoresTheCaller(): void {
		\OC_User::setIncognitoMode(true);
		$handler = $this->handler(user: null, failCreate: true);

		$handler->attachTagsToFile(fileId: '12', tags: ['portaliq-form-field:photo']);

		$this->assertSame(['portaliq-form-field:photo' => 'openregister'], $this->creators);
		$this->assertNull($this->active);
		$this->assertTrue(\OC_User::isIncognitoMode());
	}//end testAFailedCreateStillRestoresTheCaller()

	/**
	 * A failing file account lookup leaves incognito mode and the empty subject as they were.
	 *
	 * @return void
	 */
	public function testAFailedAccountLookupLeavesIncognitoOn(): void {
		\OC_User::setIncognitoMode(true);
		$handler = $this->handler(user: null, failAccount: true);

		$handler->attachTagsToFile(fileId: '12', tags: ['portaliq-form-field:photo']);

		$this->assertSame([], $this->creators, 'nothing is created without the file account');
		$this->assertNull($this->active);
		$this->assertTrue(\OC_User::isIncognitoMode(), 'incognito mode is never lifted');
	}//end testAFailedAccountLookupLeavesIncognitoOn()

	/**
	 * The allow-list reads prefixes with something after them.
	 *
	 * @return void
	 */
	public function testTheAllowListNeedsANameAfterThePrefix(): void {
		$this->assertTrue(TagCaller::isAllowListed(tagName: 'object:3f2c'));
		$this->assertTrue(TagCaller::isAllowListed(tagName: 'portaliq-form-field:photo'));
		$this->assertFalse(TagCaller::isAllowListed(tagName: 'object:'));
		$this->assertFalse(TagCaller::isAllowListed(tagName: 'invoice'));
		$this->assertFalse(TagCaller::isAllowListed(tagName: 'x-portaliq-form-field:photo'));
	}//end testTheAllowListNeedsANameAfterThePrefix()
}//end class
