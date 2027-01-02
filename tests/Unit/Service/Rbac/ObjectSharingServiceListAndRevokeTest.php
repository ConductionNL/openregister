<?php

/**
 * Tests for listing an object's grants and the refusals of a revoke.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;
use OCA\OpenRegister\Service\Rbac\GrantChangeAuditor;
use OCA\OpenRegister\Service\Rbac\GrantManageGuard;
use OCA\OpenRegister\Service\Rbac\GrantRequest;
use OCA\OpenRegister\Service\Rbac\GrantTerms;
use OCA\OpenRegister\Service\Rbac\InheritedGrantLister;
use OCA\OpenRegister\Service\Rbac\ObjectAuthorizationWriter;
use OCA\OpenRegister\Service\Rbac\ObjectGrantRecords;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCA\OpenRegister\Service\Rbac\ObjectShareReader;
use OCA\OpenRegister\Service\Rbac\ObjectShareGrantParts;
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
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

/**
 * The owner lists the grants on their object and revokes one; a revoke off this object's folder is refused.
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ObjectSharingService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantManageGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantTerms::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantMoments::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantedPrincipal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectGrantRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectShareSurface::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectShareGrantParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectSharingContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class ObjectSharingServiceListAndRevokeTest extends TestCase {

	/**
	 * The object's uuid.
	 *
	 * @var string
	 */
	private const UUID = '710d44a4-0000-4000-8000-000000000009';

	private ObjectFolderLookupInterface&MockObject $folders;

	private IManager&MockObject $shareManager;

	private ObjectShareReader&MockObject $reader;

	private ObjectGrantResolver&MockObject $resolver;

	private InheritedGrantLister&MockObject $inherited;

	private GrantChangeAuditor&MockObject $auditor;

	/**
	 * The warnings logged, as [message, context].
	 *
	 * @var array<int, array{0: string, 1: array}>
	 */
	private array $warnings = [];

	private ObjectEntity $record;

	/**
	 * Build the fakes around an object owned by `pjansen`, who is asking.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->warnings = [];
		$this->folders = $this->createMock(ObjectFolderLookupInterface::class);
		$this->shareManager = $this->createMock(IManager::class);
		$this->reader = $this->createMock(ObjectShareReader::class);
		$this->resolver = $this->createMock(ObjectGrantResolver::class);
		$this->inherited = $this->createMock(InheritedGrantLister::class);
		$this->auditor = $this->createMock(GrantChangeAuditor::class);

		$this->record = new ObjectEntity();
		$this->record->setUuid(self::UUID);
		$this->record->setOwner('pjansen');
	}//end setUp()

	/**
	 * The service as `pjansen`.
	 *
	 * @return ObjectSharingService The service.
	 */
	private function sharing(): ObjectSharingService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('pjansen');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn([]);

		$warnings = &$this->warnings;
		$logger = new class($warnings) extends AbstractLogger {
			/**
			 * Constructor.
			 *
			 * @param array $warnings Where the warnings go.
			 */
			public function __construct(private array &$warnings) {
			}

			/**
			 * Keep a warning.
			 *
			 * @param mixed              $level   The level.
			 * @param string|Stringable $message The message.
			 * @param array             $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				if ($level === 'warning') {
					$this->warnings[] = [(string)$message, $context];
				}
			}
		};

		return new ObjectSharingService(
			shares: new ObjectShareSurface(
				folders: $this->folders,
				shareManager: $this->shareManager,
				sharerAccess: $this->createMock(SharerFolderAccess::class),
				grants: new ObjectShareGrantParts(shareReader: $this->reader)
			),
			records: new ObjectGrantRecords(
				authorizationWriter: $this->createMock(ObjectAuthorizationWriter::class),
				scopeResolver: new ObjectScopeResolver(),
				grantResolver: $this->resolver,
				inheritedGrants: $this->inherited
			),
			context: new ObjectSharingContext(userSession: $session, groupManager: $groups, logger: $logger, auditor: $this->auditor),
			grantManage: new GrantManageGuard(new ObjectScopeResolver(), $this->createMock(OrganisationSpecialRights::class))
		);
	}//end sharing()

	/**
	 * A share as core hands it back.
	 *
	 * @param array<string, mixed> $fields The getters' answers.
	 *
	 * @return IShare The share.
	 */
	private function share(array $fields): IShare {
		$share = $this->createMock(IShare::class);
		foreach ($fields as $getter => $value) {
			$share->method($getter)->willReturn($value);
		}

		return $share;
	}//end share()

	/**
	 * The folder of the object, with an id.
	 *
	 * @param int $id The node id.
	 *
	 * @return Folder The folder.
	 */
	private function folder(int $id): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('getId')->willReturn($id);

		return $folder;
	}//end folder()

	/**
	 * Each share is listed under its provider-prefixed id, local and marked inheritable or not, before the inherited ones.
	 *
	 * @return void
	 */
	public function testListingNamesEachShareUnderItsFullIdBeforeTheInheritedGrants(): void {
		$user = $this->share(['getSharedWith' => 'tvisser', 'getPermissions' => 1, 'getExpirationDate' => new DateTime('2026-12-31T00:00:00+00:00')]);
		$link = $this->share(['getSharedWith' => null, 'getPermissions' => 17, 'getExpirationDate' => null]);
		$this->reader->expects($this->once())->method('sharesOn')
			->with($this->record, ['pjansen', 'pjansen'])
			->willReturn(['ocinternal:7' => ['type' => 'user', 'share' => $user], 'ocinternal:8' => ['type' => 'link', 'share' => $link]]);
		$this->resolver->method('isInheritable')->with(self::UUID)->willReturn(true);
		$this->inherited->method('inheritedGrantsFor')->willReturn([['id' => 'parent:3', 'inherited' => true]]);

		$grants = $this->sharing()->listGrants(object: $this->record);

		$this->assertSame(
			[
				[
					'id' => 'ocinternal:7',
					'type' => 'user',
					'sharedWith' => 'tvisser',
					'permissions' => 1,
					'expiration' => '2026-12-31T00:00:00+00:00',
'note' => null,
					'inherited' => false,
					'inheritable' => true,
				],
				[
					'id' => 'ocinternal:8',
					'type' => 'link',
					'sharedWith' => null,
					'permissions' => 17,
					'expiration' => null,
'note' => null,
					'inherited' => false,
					'inheritable' => true,
				],
				['id' => 'parent:3', 'inherited' => true],
			],
			$grants
		);
	}//end testListingNamesEachShareUnderItsFullIdBeforeTheInheritedGrants()

	/**
	 * A folder that cannot be looked up refuses the revoke and leaves a warning naming why.
	 *
	 * @return void
	 */
	public function testARevokeWhenTheFolderCannotBeResolvedIsRefusedAndLogged(): void {
		$this->folders->method('getObjectFolder')->willThrowException(new RuntimeException('storage offline'));
		$this->shareManager->expects($this->never())->method('deleteShare');

		try {
			$this->sharing()->revoke(object: $this->record, shareId: 'ocinternal:7');
			$this->fail('A revoke without a folder went through');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('Could not resolve the object folder', $e->getMessage());
		}

		$this->assertCount(1, $this->warnings);
		$this->assertStringContainsString('Could not resolve an object folder', $this->warnings[0][0]);
		$this->assertSame('storage offline', $this->warnings[0][1]['error']);
	}//end testARevokeWhenTheFolderCannotBeResolvedIsRefusedAndLogged()

	/**
	 * An object without a folder has none to revoke from, and that is no warning.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutAFolderHasNoneToRevokeFrom(): void {
		$this->folders->method('getObjectFolder')->willReturn(null);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Could not resolve the object folder');

		try {
			$this->sharing()->revoke(object: $this->record, shareId: 'ocinternal:7');
		} finally {
			$this->assertSame([], $this->warnings);
		}
	}//end testAnObjectWithoutAFolderHasNoneToRevokeFrom()

	/**
	 * A share id core does not know is refused as no such grant.
	 *
	 * @return void
	 */
	public function testAnUnknownShareIdIsNoSuchGrant(): void {
		$this->folders->method('getObjectFolder')->willReturn($this->folder(id: 31));
		$this->shareManager->method('getShareById')->willThrowException(new RuntimeException('Share not found'));
		$this->shareManager->expects($this->never())->method('deleteShare');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('No such grant');

		$this->sharing()->revoke(object: $this->record, shareId: 'ocinternal:404');
	}//end testAnUnknownShareIdIsNoSuchGrant()

	/**
	 * A share hanging on another object's folder is refused, so a guessed id revokes nothing.
	 *
	 * @return void
	 */
	public function testAShareOnAnotherObjectsFolderIsRefused(): void {
		$this->folders->method('getObjectFolder')->willReturn($this->folder(id: 31));
		$this->shareManager->method('getShareById')->willReturn($this->share(['getNodeId' => 99]));
		$this->shareManager->expects($this->never())->method('deleteShare');
		$this->auditor->expects($this->never())->method('recordRevoke');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('That grant does not belong to this object');

		$this->sharing()->revoke(object: $this->record, shareId: 'ocinternal:12');
	}//end testAShareOnAnotherObjectsFolderIsRefused()

	/**
	 * A revoked share of a type without a label is audited under its number, after it is deleted and the cache forgotten.
	 *
	 * @return void
	 */
	public function testARevokedShareOfAnUnlabelledTypeIsAuditedUnderItsNumber(): void {
		$this->folders->method('getObjectFolder')->willReturn($this->folder(id: 31));
		$share = $this->share(['getNodeId' => 31, 'getFullId' => 'deck:5', 'getShareType' => 12, 'getSharedWith' => 'board-4', 'getPermissions' => 1]);
		$this->shareManager->method('getShareById')->with('deck:5')->willReturn($share);
		$this->shareManager->expects($this->once())->method('deleteShare')->with($share);
		$this->resolver->expects($this->once())->method('forget');
		$this->auditor->expects($this->once())->method('recordRevoke')->with(
			$this->record,
			['id' => 'deck:5', 'type' => '12', 'sharedWith' => 'board-4', 'permissions' => 1],
			GrantManageGuard::AS_OWNER
		);

		$this->sharing()->revoke(object: $this->record, shareId: 'deck:5');
	}//end testARevokedShareOfAnUnlabelledTypeIsAuditedUnderItsNumber()

	/**
	 * A grant on an object whose folder cannot be resolved is refused before core is asked for a share.
	 *
	 * @return void
	 */
	public function testAGrantWithoutAFolderIsRefusedBeforeAShareIsMade(): void {
		$this->folders->method('getObjectFolder')->willReturn(null);
		$this->shareManager->expects($this->never())->method('newShare');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Could not resolve the object folder to share');

		$this->sharing()->grantWithTerms(
			object: $this->record,
			request: new GrantRequest(type: 'user', shareWith: 'tvisser', terms: new GrantTerms(permissions: 1))
		);
	}//end testAGrantWithoutAFolderIsRefusedBeforeAShareIsMade()
}//end class
