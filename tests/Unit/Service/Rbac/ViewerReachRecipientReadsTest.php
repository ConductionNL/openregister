<?php

/**
 * Direct tests for ViewerReachResolver::recipientReads: may an alert recipient read the view.
 *
 * A recipient is `user:<uid>` or a group id. A group reads a view shared with
 * it or a public one. A user reads a view they own, one shared with them by
 * name or through a group they belong to, or a public one; an administrator
 * reads every view; a membership that cannot be read refuses the user; and
 * `user:` with no uid names nobody.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\CallerContext;
use OCA\OpenRegister\Service\Rbac\ViewerReachResolver;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\ViewerReachResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ViewShareResolver::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\CallerContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ViewerReachResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AlertRecipientReach::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ViewerReachRecipientReadsTest extends TestCase {

	/**
	 * A resolver over a group manager with the given admins and memberships.
	 *
	 * @param array<int, string>                $admins      The administrators.
	 * @param array<string, array<int, string>> $memberships Uid => group ids.
	 *
	 * @return ViewerReachResolver
	 */
	private function resolver(array $admins=[], array $memberships=[]): ViewerReachResolver {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => in_array($uid, $admins, true));
		$groups->method('isInGroup')->willReturnCallback(static fn (string $uid, string $gid): bool => in_array($gid, ($memberships[$uid] ?? []), true));

		return new ViewerReachResolver(caller: new CallerContext($this->createMock(IUserSession::class), $groups), logger: new NullLogger());
	}//end resolver()

	/**
	 * A view owned by sanne, shared read with group zaakbehandelaars and by name with user ahmed.
	 *
	 * @return array<string, mixed>
	 */
	private function view(bool $isPublic=false): array {
		return [
			'owner'      => 'sanne',
			'isPublic'   => $isPublic,
			'sharedWith' => [
				['group' => 'zaakbehandelaars', 'mode' => 'read'],
				['user' => 'ahmed', 'mode' => 'write'],
			],
		];
	}//end view()

	/**
	 * A group reads a view shared with it, not one it is not named on.
	 *
	 * @return void
	 */
	public function testAGroupReadsAViewSharedWithIt(): void {
		$resolver = $this->resolver();

		$this->assertTrue($resolver->recipientReads($this->view(), 'zaakbehandelaars'));
		$this->assertFalse($resolver->recipientReads($this->view(), 'financien'));
		$this->assertTrue($resolver->recipientReads($this->view(isPublic: true), 'financien'));
	}//end testAGroupReadsAViewSharedWithIt()

	/**
	 * A group never reads as the owner, even when its id equals the owner's uid.
	 *
	 * @return void
	 */
	public function testAGroupNamedLikeTheOwnerIsNotTheOwner(): void {
		$this->assertFalse($this->resolver()->recipientReads($this->view(), 'sanne'));
	}//end testAGroupNamedLikeTheOwnerIsNotTheOwner()

	/**
	 * Only the full `user:` prefix makes a recipient a user; a group id starting with "u" stays a group.
	 *
	 * @return void
	 */
	public function testOnlyTheFullUserPrefixNamesAUser(): void {
		$view = ['owner' => 'sanne', 'sharedWith' => [['group' => 'uitvoering', 'mode' => 'read']]];

		$this->assertTrue($this->resolver()->recipientReads($view, 'uitvoering'));
	}//end testOnlyTheFullUserPrefixNamesAUser()

	/**
	 * A user reads as owner, by name, or through a group they belong to.
	 *
	 * @return void
	 */
	public function testAUserReadsAsOwnerByNameOrThroughAGroup(): void {
		$resolver = $this->resolver(memberships: ['joost' => ['zaakbehandelaars'], 'eva' => ['financien']]);

		$this->assertTrue($resolver->recipientReads($this->view(), 'user:sanne'));
		$this->assertTrue($resolver->recipientReads($this->view(), 'user:ahmed'));
		$this->assertTrue($resolver->recipientReads($this->view(), 'user:joost'));
		$this->assertFalse($resolver->recipientReads($this->view(), 'user:eva'));
		$this->assertTrue($resolver->recipientReads($this->view(isPublic: true), 'user:eva'));
	}//end testAUserReadsAsOwnerByNameOrThroughAGroup()

	/**
	 * An administrator reads every view.
	 *
	 * @return void
	 */
	public function testAnAdministratorReadsEveryView(): void {
		$this->assertTrue($this->resolver(admins: ['noor'])->recipientReads($this->view(), 'user:noor'));
	}//end testAnAdministratorReadsEveryView()

	/**
	 * `user:` with no uid names nobody, even on a public view.
	 *
	 * @return void
	 */
	public function testAUserPrefixWithoutAUidNamesNobody(): void {
		$this->assertFalse($this->resolver()->recipientReads($this->view(isPublic: true), 'user:'));
	}//end testAUserPrefixWithoutAUidNamesNobody()

	/**
	 * A membership that cannot be read refuses the user, even on a public view.
	 *
	 * @return void
	 */
	public function testAnUnreadableMembershipRefusesTheUser(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('isInGroup')->willThrowException(new RuntimeException('LDAP is down'));
		$resolver = new ViewerReachResolver(caller: new CallerContext($this->createMock(IUserSession::class), $groups), logger: new NullLogger());

		$this->assertFalse($resolver->recipientReads($this->view(isPublic: true), 'user:joost'));
	}//end testAnUnreadableMembershipRefusesTheUser()
}//end class
