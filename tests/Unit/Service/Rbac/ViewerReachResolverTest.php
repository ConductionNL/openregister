<?php

/**
 * How far a caller reaches over views, answered in one place.
 *
 * The reach used to be assembled in `ViewsController` and handed on as three
 * loose arguments, the last of them `bool $isAdmin = false`. Dropping that
 * argument anywhere along the chain still compiled and still answered a list,
 * just the narrow one; and an administrator seeing none of the instance's
 * views reads as an empty database rather than as a bug. The reach is now one
 * object built in one place, and this pins what that place answers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Exception\ViewAlertRecipientException;
use OCA\OpenRegister\Service\Rbac\AlertRecipientChange;
use OCA\OpenRegister\Kernel\Contracts\Core\ReachedView;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;
use OCA\OpenRegister\Service\Rbac\ViewerReachResolver;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins who the resolver says is asking, and what it lets them change.
 */
class ViewerReachResolverTest extends TestCase {

	/**
	 * Who is signed in.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Their groups and their admin status.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * The resolver under test.
	 *
	 * @var ViewerReachResolver
	 */
	private ViewerReachResolver $resolver;

	/**
	 * Set up the resolver over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->resolver = new ViewerReachResolver(
			caller: new \OCA\OpenRegister\Service\Rbac\CallerContext($this->userSession, $this->groupManager),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * Put a signed-in caller on the session.
	 *
	 * @param string $uid The caller's uid.
	 *
	 * @return void
	 */
	private function signIn(string $uid): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * Nobody signed in is an empty uid, not a uid of something else.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerHasNoUid(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$this->assertSame('', $this->resolver->currentUid());
	}//end testAnAnonymousCallerHasNoUid()

	/**
	 * A signed-in caller's uid comes back as the session states it.
	 *
	 * @return void
	 */
	public function testASignedInCallerHasTheirOwnUid(): void {
		$this->signIn('annemarie');

		$this->assertSame('annemarie', $this->resolver->currentUid());
	}//end testASignedInCallerHasTheirOwnUid()

	/**
	 * An administrator's reach carries the administration, not just the groups.
	 *
	 * @return void
	 */
	public function testAnAdministratorsReachSaysSo(): void {
		$this->signIn('noor');
		$this->groupManager->method('isAdmin')->with('noor')->willReturn(true);
		$this->groupManager->method('getUserGroupIds')->willReturn(['admin', 'ciso']);

		$reach = $this->resolver->reachOf(userId: 'noor');

		$this->assertInstanceOf(ViewerReach::class, $reach);
		$this->assertSame('noor', $reach->userId);
		$this->assertSame(['admin', 'ciso'], $reach->groups);
		$this->assertTrue($reach->isAdmin);
	}//end testAnAdministratorsReachSaysSo()

	/**
	 * A membership that cannot be read narrows the reach rather than widening it.
	 *
	 * The fail-closed direction, stated as a test rather than as a comment:
	 * an unreadable group backend answers no groups and no administration.
	 *
	 * @return void
	 */
	public function testAnUnreadableMembershipAnswersTheNarrowestReach(): void {
		$this->signIn('priya');
		$this->groupManager->method('isAdmin')->willThrowException(new RuntimeException('LDAP is down'));

		$reach = $this->resolver->reachOf(userId: 'priya');

		$this->assertFalse($reach->isAdmin, 'an unreadable membership is not an authorization');
		$this->assertSame([], $reach->groups);
		$this->assertSame('priya', $reach->userId);
	}//end testAnUnreadableMembershipAnswersTheNarrowestReach()

	/**
	 * A stranger is refused every field of somebody else's public view.
	 *
	 * The least privileged principal that should be refused: not an
	 * administrator, not the owner, not a share member. A public view is
	 * READABLE by them, and the shape worth pinning is that readable does not
	 * become writable.
	 *
	 * @return void
	 */
	public function testAStrangerIsRefusedEveryFieldOfAPublicView(): void {
		$this->signIn('intruder');
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->method('getUserGroupIds')->willReturn([]);

		$refused = $this->resolver->refusedFields(reached: new ReachedView(view: ['owner' => 'someone-else', 'isPublic' => true, 'sharedWith' => []], reach: $this->resolver->reachOf(userId: 'intruder')), update: ['name' => 'Renamed by a stranger', 'isPublic' => false]);

		$this->assertSame(['name', 'isPublic'], $refused);
	}//end testAStrangerIsRefusedEveryFieldOfAPublicView()

	/**
	 * The control: the owner still writes their own view.
	 *
	 * Without it the test above would pass on a resolver that refused
	 * everything to everybody, which is a different bug wearing the same green.
	 *
	 * @return void
	 */
	public function testTheOwnerIsRefusedNothingOnTheirOwnView(): void {
		$this->signIn('annemarie');
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->method('getUserGroupIds')->willReturn([]);

		$refused = $this->resolver->refusedFields(reached: new ReachedView(view: ['owner' => 'annemarie', 'isPublic' => true, 'sharedWith' => []], reach: $this->resolver->reachOf(userId: 'annemarie')), update: ['name' => 'My own view', 'isPublic' => false]);

		$this->assertSame([], $refused);
	}//end testTheOwnerIsRefusedNothingOnTheirOwnView()

	/**
	 * The owner and an administrator may administer a view; a write member and
	 * an anonymous caller may not.
	 *
	 * @return void
	 */
	public function testOnlyTheOwnerOrAnAdministratorMayAdministerAView(): void {
		$view = ['owner' => 'annemarie', 'isPublic' => false, 'sharedWith' => [['group' => 'kcc', 'mode' => 'write']]];

		$this->assertTrue($this->resolver->mayAdministerAs(view: $view, reach: new ViewerReach('annemarie', [], false)));
		$this->assertTrue($this->resolver->mayAdministerAs(view: $view, reach: new ViewerReach('root', [], true)));
		$this->assertFalse($this->resolver->mayAdministerAs(view: $view, reach: new ViewerReach('piet', ['kcc'], false)));
		$this->assertFalse($this->resolver->mayAdministerAs(view: ['owner' => ''], reach: new ViewerReach('', [], false)));
	}//end testOnlyTheOwnerOrAnAdministratorMayAdministerAView()

	/**
	 * The contract names the same access levels the resolver answers.
	 *
	 * @return void
	 */
	public function testTheContractAccessLevelsAreTheResolversAnswers(): void {
		$view = ['owner' => 'annemarie', 'isPublic' => true, 'sharedWith' => [['group' => 'kcc', 'mode' => 'write']]];

		$this->assertSame(ViewerReachInterface::ACCESS_OWNER, $this->resolver->accessOf(view: $view, reach: new ViewerReach('annemarie', [], false)));
		$this->assertSame(ViewerReachInterface::ACCESS_WRITE, $this->resolver->accessOf(view: $view, reach: new ViewerReach('piet', ['kcc'], false)));
		$this->assertSame(ViewerReachInterface::ACCESS_READ, $this->resolver->accessOf(view: $view, reach: new ViewerReach('joost', [], false)));
	}//end testTheContractAccessLevelsAreTheResolversAnswers()

	/**
	 * An administrator is refused nothing on somebody else's view, and a
	 * write member is refused the share list on it.
	 *
	 * @return void
	 */
	public function testAnAdministratorIsRefusedNothingAndAWriteMemberTheShares(): void {
		$view = ['owner' => 'someone-else', 'isPublic' => false, 'sharedWith' => [['group' => 'sales', 'mode' => 'write']]];
		$update = ['query' => ['q' => 'x'], 'sharedWith' => []];

		$admin = $this->resolver->refusedFields(reached: new ReachedView(view: $view, reach: new ViewerReach(userId: 'root', groups: [], isAdmin: true)), update: $update);
		$member = $this->resolver->refusedFields(reached: new ReachedView(view: $view, reach: new ViewerReach(userId: 'pieter', groups: ['sales'], isAdmin: false)), update: $update);

		$this->assertSame([], $admin);
		$this->assertSame(['sharedWith'], $member);
	}//end testAnAdministratorIsRefusedNothingAndAWriteMemberTheShares()

	/**
	 * An unreadable membership refuses the recipient rather than admitting it.
	 *
	 * @return void
	 */
	public function testARecipientWhoseGroupsCannotBeReadIsRefused(): void {
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->method('isInGroup')->willThrowException(new RuntimeException('LDAP is down'));

		$refused = $this->alertRecipients()->refusedRecipients(
			reached: new ReachedView(
				view: ['owner' => 'annemarie', 'isPublic' => false, 'sharedWith' => [['group' => 'sales', 'mode' => 'read']]],
				reach: new ViewerReach(userId: 'annemarie', groups: [], isAdmin: false)
			),
			change: new AlertRecipientChange(alert: ['recipients' => ['user:pieter']], previous: [])
		);

		$this->assertSame(['user:pieter'], $refused);
	}//end testARecipientWhoseGroupsCannotBeReadIsRefused()

	/**
	 * A user share is checked against the users that exist, and refused without a user manager.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-30-saved-view-user-shares/tasks.md#task-2
	 */
	public function testUserSharesAreCheckedAgainstTheUserManager(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturnCallback(static fn (string $uid): bool => $uid === 'fatma');
		$withUsers = new ViewerReachResolver(
			caller: new \OCA\OpenRegister\Service\Rbac\CallerContext($this->userSession, $this->groupManager),
			logger: $this->createMock(LoggerInterface::class),
			userManager: $users
		);

		$this->assertSame([], $withUsers->shareFindings(sharedWith: [['user' => 'fatma', 'mode' => 'read']]));
		$this->assertSame('share.unknown-user', $withUsers->shareFindings(sharedWith: [['user' => 'nobody', 'mode' => 'read']])[0]['code']);
		$this->assertSame('share.unknown-user', $this->resolver->shareFindings(sharedWith: [['user' => 'fatma', 'mode' => 'read']])[0]['code']);
	}//end testUserSharesAreCheckedAgainstTheUserManager()
	/**
	 * 🔴 A SAVE THAT NARROWS REACH REFUSES THE STORED RECIPIENTS IT STOPS REACHING.
	 *
	 * Stored recipients are not judged as additions and an update with no
	 * `alert` key declares none, so un-publishing the view left pieter on an
	 * alert about a view he can no longer open.
	 *
	 * @return void
	 */
	public function testASaveThatUnpublishesTheViewRefusesTheStoredRecipientsItStopsReaching(): void {
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->method('isInGroup')->willReturn(false);

		$stored = ['owner' => 'annemarie', 'isPublic' => true, 'sharedWith' => [], 'alert' => ['recipients' => ['user:pieter']]];

		try {
			$this->resolver->assertMayNameRecipients(reached: new ReachedView(view: $stored, reach: new ViewerReach(userId: 'annemarie', groups: [], isAdmin: false)), data: ['isPublic' => false]);
			$this->fail('Expected the narrowing save to be refused');
		} catch (ViewAlertRecipientException $e) {
			$this->assertSame(['user:pieter'], $e->getRecipients());
		}

		// The control: a save that does not narrow reach is untouched.
		$this->resolver->assertMayNameRecipients(reached: new ReachedView(view: $stored, reach: new ViewerReach(userId: 'annemarie', groups: [], isAdmin: false)), data: ['name' => 'Renamed']);
		$this->addToAssertionCount(1);
	}//end testASaveThatUnpublishesTheViewRefusesTheStoredRecipientsItStopsReaching()

	/**
	 * Removing the share a group recipient reached the view through is refused too.
	 *
	 * @return void
	 */
	public function testRemovingTheShareAStoredGroupRecipientReachesTheViewThroughIsRefused(): void {
		$this->expectException(ViewAlertRecipientException::class);

		$this->resolver->assertMayNameRecipients(reached: new ReachedView(view: [
				'owner' => 'annemarie',
				'isPublic' => false,
				'sharedWith' => [['group' => 'sales', 'mode' => 'read']],
				'alert' => ['recipients' => ['sales']],
			], reach: new ViewerReach(userId: 'annemarie', groups: [], isAdmin: false)), data: ['sharedWith' => []]);
	}//end testRemovingTheShareAStoredGroupRecipientReachesTheViewThroughIsRefused()

	/**
	 * Recipients that are not a list name nobody, so nobody is refused; only strings are judged.
	 *
	 * @return void
	 */
	public function testRecipientsThatAreNotAListNameNobody(): void {
		$this->groupManager->method('isAdmin')->willReturn(false);
		$reached = new ReachedView(
			view: ['owner' => 'annemarie', 'isPublic' => false, 'sharedWith' => []],
			reach: new ViewerReach(userId: 'annemarie', groups: [], isAdmin: false)
		);

		$notAList = new AlertRecipientChange(alert: ['recipients' => 'user:pieter'], previous: []);
		$noAlert = new AlertRecipientChange(alert: null, previous: []);

		$this->assertSame([], $this->alertRecipients()->refusedRecipients(reached: $reached, change: $notAList));
		$this->assertSame([], $this->alertRecipients()->refusedRecipients(reached: $reached, change: $noAlert));
	}//end testRecipientsThatAreNotAListNameNobody()

	/**
	 * The alert recipient rules for the caller this test signs in, as the resolver builds them.
	 *
	 * @return \OCA\OpenRegister\Service\Rbac\AlertRecipientReach
	 */
	private function alertRecipients(): \OCA\OpenRegister\Service\Rbac\AlertRecipientReach {
		return new \OCA\OpenRegister\Service\Rbac\AlertRecipientReach(
			caller: new \OCA\OpenRegister\Service\Rbac\CallerContext($this->userSession, $this->groupManager),
			logger: $this->createMock(\Psr\Log\LoggerInterface::class)
		);
	}//end alertRecipients()
}//end class
