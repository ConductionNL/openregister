<?php

/**
 * The context an example set writes and deletes a saved view in, called directly.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-the-views-a-set-wrote
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViewOwner;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetActingAs;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Runs a view call as its owner only where the set may act as an account, and deletes a stored view as its
 * owner only where the view sits in the owner's active organisation.
 */
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetActingAs::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetBackgroundRun::class)]
class ExampleSetViewOwnerDirectTest extends TestCase {

	/**
	 * The account the session holds while a call runs, in order.
	 *
	 * @var list<string|null>
	 */
	private array $seen = [];

	/**
	 * The account signed in when the call starts.
	 *
	 * @var IUser|null
	 */
	private ?IUser $current = null;

	/**
	 * An owner with a real acting-as scope: from occ (cli) or a web request, with or without someone signed in.
	 *
	 * @param bool $cli Whether the process is occ.
	 * @param string|null $signedIn Who is signed in when the call starts.
	 * @param string|null $organisation The owner's active organisation, as the reader sees it while acting as the owner.
	 *
	 * @return ExampleSetViewOwner
	 */
	private function owner(bool $cli, ?string $signedIn = null, ?string $organisation = null): ExampleSetViewOwner {
		$this->current = ($signedIn === null) ? null : $this->user(uid: $signedIn);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->current);
		$session->method('setVolatileActiveUser')->willReturnCallback(
			function (?IUser $user): void {
				$this->current = $user;
			}
		);

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => ($uid === 'ghost') ? null : $this->user(uid: $uid));

		$reader = $this->createMock(ActiveOrganisationReaderInterface::class);
		$reader->method('activeOrganisationUuid')->willReturnCallback(
			function () use ($organisation): ?string {
				$this->seen[] = $this->current?->getUID();
				return $organisation;
			}
		);

		$actingAs = new ExampleSetActingAs(userSession: $session, userManager: $users, cli: $cli);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[ExampleSetActingAs::class, $actingAs],
				[ActiveOrganisationReaderInterface::class, $reader],
			]
		);

		return new ExampleSetViewOwner(container: $container);
	}//end owner()

	/**
	 * An account.
	 *
	 * @param string $uid Its id.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}//end user()

	/**
	 * A stored view.
	 *
	 * @param string|null $owner Its owner.
	 * @param string|null $organisation The organisation it sits in.
	 *
	 * @return View
	 */
	private function view(?string $owner, ?string $organisation): View {
		$view = new View();
		$view->setOwner($owner);
		$view->setOrganisation($organisation);
		return $view;
	}//end view()

	/**
	 * From occ, the call runs as the owner and the session is handed back afterwards.
	 *
	 * @return void
	 */
	public function testRunActsAsTheOwnerFromOccAndRestoresTheSession(): void {
		$owner = $this->owner(cli: true);

		$result = $owner->run(owner: 'marleen', operation: fn (): ?string => $this->current?->getUID());

		$this->assertSame('marleen', $result);
		$this->assertNull($this->current);
	}//end testRunActsAsTheOwnerFromOccAndRestoresTheSession()

	/**
	 * No owner: the call runs in the current context.
	 *
	 * @return void
	 */
	public function testRunWithoutOwnerRunsInTheCurrentContext(): void {
		$owner = $this->owner(cli: true, signedIn: null);

		$result = $owner->run(owner: '', operation: fn (): string => 'ran:' . ($this->current?->getUID() ?? 'nobody'));

		$this->assertSame('ran:nobody', $result);
	}//end testRunWithoutOwnerRunsInTheCurrentContext()

	/**
	 * In a web request the set may not act as an account, so the call runs as whoever is there.
	 *
	 * @return void
	 */
	public function testRunInAWebRequestStaysInTheCurrentContext(): void {
		$owner = $this->owner(cli: false, signedIn: 'admin');

		$result = $owner->run(owner: 'marleen', operation: fn (): ?string => $this->current?->getUID());

		$this->assertSame('admin', $result);
	}//end testRunInAWebRequestStaysInTheCurrentContext()

	/**
	 * From occ with someone signed in, the set still refuses to act as the owner and runs in the current context.
	 *
	 * @return void
	 */
	public function testRunWithSomeoneSignedInStaysInTheCurrentContext(): void {
		$owner = $this->owner(cli: true, signedIn: 'admin');

		$result = $owner->run(owner: 'marleen', operation: fn (): ?string => $this->current?->getUID());

		$this->assertSame('admin', $result);
	}//end testRunWithSomeoneSignedInStaysInTheCurrentContext()

	/**
	 * A view in its owner's organisation is deleted as the owner, whose organisation is read while acting as them.
	 *
	 * @return void
	 */
	public function testDeleterIsTheOwnerWhenTheViewSitsInTheOwnersOrganisation(): void {
		$owner = $this->owner(cli: true, organisation: 'org-zuiddrecht');

		$this->assertSame('marleen', $owner->deleter(view: $this->view(owner: 'marleen', organisation: 'org-zuiddrecht')));
		$this->assertSame(['marleen'], $this->seen);
	}//end testDeleterIsTheOwnerWhenTheViewSitsInTheOwnersOrganisation()

	/**
	 * A view an earlier install wrote in another organisation is deleted in the current context.
	 *
	 * @return void
	 */
	public function testDeleterIsTheCurrentContextWhenTheViewSitsElsewhere(): void {
		$owner = $this->owner(cli: true, organisation: 'org-zuiddrecht');

		$this->assertSame('', $owner->deleter(view: $this->view(owner: 'marleen', organisation: 'org-elsewhere')));
	}//end testDeleterIsTheCurrentContextWhenTheViewSitsElsewhere()

	/**
	 * A view with no owner holds and its deleter is the empty owner; nothing is read.
	 *
	 * @return void
	 */
	public function testAViewWithoutOwnerHoldsAndIsDeletedInTheCurrentContext(): void {
		$owner = $this->owner(cli: true, organisation: 'org-zuiddrecht');
		$view = $this->view(owner: null, organisation: 'org-elsewhere');

		$this->assertTrue($owner->holds(view: $view, owner: ''));
		$this->assertSame('', $owner->deleter(view: $view));
		$this->assertSame([], $this->seen);
	}//end testAViewWithoutOwnerHoldsAndIsDeletedInTheCurrentContext()

	/**
	 * Where the set cannot act as the owner, a view holds whatever organisation it sits in, and nothing is read.
	 *
	 * @return void
	 */
	public function testHoldsWhereTheSetCannotActAsTheOwner(): void {
		$owner = $this->owner(cli: false, organisation: 'org-zuiddrecht');

		$this->assertTrue($owner->holds(view: $this->view(owner: 'marleen', organisation: 'org-elsewhere'), owner: 'marleen'));
		$this->assertSame('marleen', $owner->deleter(view: $this->view(owner: 'marleen', organisation: 'org-elsewhere')));
		$this->assertSame([], $this->seen);
	}//end testHoldsWhereTheSetCannotActAsTheOwner()

	/**
	 * An owner without an active organisation holds every view of theirs.
	 *
	 * @return void
	 */
	public function testHoldsWhenTheOwnerHasNoActiveOrganisation(): void {
		$owner = $this->owner(cli: true, organisation: null);

		$this->assertTrue($owner->holds(view: $this->view(owner: 'marleen', organisation: 'org-elsewhere'), owner: 'marleen'));
		$this->assertSame(['marleen'], $this->seen);
	}//end testHoldsWhenTheOwnerHasNoActiveOrganisation()
}//end class
