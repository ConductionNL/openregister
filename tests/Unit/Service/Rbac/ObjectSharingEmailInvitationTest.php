<?php

/**
 * An email invitation to an object reaches core as an email share, carries no
 * object data, and is revocable after it has been delivered.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;
use OCA\OpenRegister\Service\Rbac\GrantChangeAuditor;
use OCA\OpenRegister\Service\Rbac\GrantManageGuard;
use OCA\OpenRegister\Service\Rbac\InheritedGrantLister;
use OCA\OpenRegister\Service\Rbac\LinkInvitation;
use OCA\OpenRegister\Service\Rbac\LinkProtection;
use OCA\OpenRegister\Service\Rbac\ObjectAuthorizationWriter;
use OCA\OpenRegister\Service\Rbac\ObjectGrantRecords;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCA\OpenRegister\Service\Rbac\ObjectShareSurface;
use OCA\OpenRegister\Service\Rbac\ObjectSharingContext;
use OCA\OpenRegister\Service\Rbac\ObjectSharingService;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRights;
use OCA\OpenRegister\Service\Rbac\SharerFolderAccess;
use OCP\Files\Folder;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Share\IManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\ObjectSharingService::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantManageGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\LinkInvitation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\LinkProtection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectGrantRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectShareSurface::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectShareGrantParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectSharingContext::class)]
final class ObjectSharingEmailInvitationTest extends TestCase {

	/**
	 * The core share manager.
	 *
	 * @var IManager&MockObject
	 */
	private IManager&MockObject $shareManager;

	/**
	 * The share core hands back.
	 *
	 * @var IShare&MockObject
	 */
	private IShare&MockObject $share;

	/**
	 * What the share setters were given, by setter name.
	 *
	 * @var array<string, mixed>
	 */
	private array $set = [];

	/**
	 * The object that is shared.
	 *
	 * @var ObjectEntity
	 */
	private ObjectEntity $record;

	/**
	 * An object owned by `pjansen`, whose folder is node 9, and a share manager that hands the created share back.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->set    = [];
		$this->record = new ObjectEntity();
		$this->record->setUuid('710d44a4-0000-4000-8000-000000000042');
		$this->record->setOwner('pjansen');

		$this->share = $this->createMock(originalClassName: IShare::class);
		$setters = ['setNode', 'setShareType', 'setSharedWith', 'setSharedBy', 'setPermissions'];
		$setters = array_merge($setters, ['setExpirationDate', 'setPassword', 'setNote', 'setAttributes']);
		foreach ($setters as $setter) {
			$this->share->method($setter)->willReturnCallback(
				function (mixed $value) use ($setter): IShare {
					$this->set[$setter] = $value;
					return $this->share;
				}
			);
		}

		$this->share->method('getFullId')->willReturn('ocMailShare:41');
		$this->share->method('getToken')->willReturn('tok');
		$this->share->method('getNodeId')->willReturn(9);
		$this->share->method('getExpirationDate')->willReturn(null);
		$this->share->method('getAttributes')->willReturn(null);
		$this->share->method('getPermissions')->willReturnCallback(fn (): int => ($this->set['setPermissions'] ?? 0));
		$this->share->method('getSharedWith')->willReturnCallback(fn (): ?string => ($this->set['setSharedWith'] ?? null));
		$this->share->method('getShareType')->willReturnCallback(fn (): int => ($this->set['setShareType'] ?? 0));

		$this->shareManager = $this->createMock(originalClassName: IManager::class);
		$this->shareManager->method('newShare')->willReturn($this->share);
		$this->shareManager->method('createShare')->willReturnArgument(0);
	}//end setUp()

	/**
	 * The service as `pjansen`, the owner, on an object whose folder has node id 9.
	 *
	 * @return ObjectSharingService The service.
	 */
	private function sharing(): ObjectSharingService {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('pjansen');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn([]);
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getId')->willReturn(9);
		$folders = $this->createMock(originalClassName: ObjectFolderLookupInterface::class);
		$folders->method('getObjectFolder')->willReturn($folder);

		return new ObjectSharingService(
			shares: new ObjectShareSurface(
				folders: $folders,
				shareManager: $this->shareManager,
				sharerAccess: $this->createMock(originalClassName: SharerFolderAccess::class)
			),
			records: new ObjectGrantRecords(
				authorizationWriter: $this->createMock(originalClassName: ObjectAuthorizationWriter::class),
				scopeResolver: new ObjectScopeResolver(),
				grantResolver: $this->createMock(originalClassName: ObjectGrantResolver::class),
				inheritedGrants: $this->createMock(originalClassName: InheritedGrantLister::class)
			),
			context: new ObjectSharingContext(
				userSession: $session,
				groupManager: $groups,
				logger: new NullLogger(),
				auditor: $this->createMock(originalClassName: GrantChangeAuditor::class)
			),
			grantManage: new GrantManageGuard(
				scopeResolver: new ObjectScopeResolver(),
				specialRights: $this->createMock(originalClassName: OrganisationSpecialRights::class)
			)
		);
	}//end sharing()

	/**
	 * An invitation is an email share for the trimmed address at the granted permission, and the answer names the token the recipient follows.
	 *
	 * @return void
	 */
	public function testAnInvitationIsAnEmailShareThatCanBeFollowedByItsToken(): void {
		$invitation = new LinkInvitation(recipient: ' a@example.nl ', permissions: 3, protection: new LinkProtection(password: null, expiration: null));

		$answer = $this->sharing()->inviteByEmail(object: $this->record, invitation: $invitation);

		$this->assertSame(expected: IShare::TYPE_EMAIL, actual: $this->set['setShareType']);
		$this->assertSame(expected: 'a@example.nl', actual: $this->set['setSharedWith']);
		$this->assertSame(expected: 'email', actual: $answer['type']);
		$this->assertSame(expected: 'tok', actual: $answer['token']);
		$this->assertSame(expected: 3, actual: $answer['permissions']);
	}//end testAnInvitationIsAnEmailShareThatCanBeFollowedByItsToken()

	/**
	 * Nothing of the object's data goes into the invitation: the share has no note and the answer holds only the share's own fields.
	 *
	 * @return void
	 */
	public function testTheInvitationCarriesNoObjectContents(): void {
		$this->record->setObject(['name' => 'Geheim dossier', 'bsn' => '999999990']);
		$invitation = new LinkInvitation(recipient: 'a@example.nl', permissions: 1, protection: new LinkProtection(password: null, expiration: null));

		$answer = $this->sharing()->inviteByEmail(object: $this->record, invitation: $invitation);

		$this->assertArrayNotHasKey(key: 'setNote', array: $this->set);
		$this->assertSame(expected: ['id', 'type', 'sharedWith', 'token', 'permissions', 'expiration'], actual: array_keys($answer));
		$visible = json_encode(value: [$answer, array_map('strval', array_filter($this->set, 'is_scalar'))]);
		$this->assertStringNotContainsString(needle: 'Geheim dossier', haystack: $visible);
		$this->assertStringNotContainsString(needle: '999999990', haystack: $visible);
	}//end testTheInvitationCarriesNoObjectContents()

	/**
	 * After the invitation was delivered, the owner can still revoke it, which deletes the share the link follows.
	 *
	 * @return void
	 */
	public function testADeliveredInvitationIsRevocable(): void {
		$sharing    = $this->sharing();
		$invitation = new LinkInvitation(recipient: 'a@example.nl', permissions: 1, protection: new LinkProtection(password: null, expiration: null));
		$answer     = $sharing->inviteByEmail(object: $this->record, invitation: $invitation);

		$this->shareManager->method('getShareById')->with($answer['id'])->willReturn($this->share);
		$this->shareManager->expects($this->once())->method('deleteShare')->with($this->share);

		$sharing->revoke(object: $this->record, shareId: $answer['id']);
	}//end testADeliveredInvitationIsRevocable()
}//end class
