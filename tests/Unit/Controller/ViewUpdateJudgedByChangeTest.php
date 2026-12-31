<?php

/**
 * A view update is judged by what changed, for every caller the view reaches.
 *
 * A `write` member of a shared view could not save it at all: the update path
 * looked the view up as the caller's OWN, so a member got 404. And the field
 * guard judged every field the body carried, so the edit screen, which sends
 * the whole view, would have been refused on four fields nobody touched.
 * These tests run the REAL controller over the REAL ViewService, reach
 * resolver and share resolver; only the mapper and Nextcloud are doubles.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Search\Controller\ViewsController;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Service\Rbac\ViewerReachResolver;
use OCA\OpenRegister\Search\Service\ViewPresentationService;
use OCA\OpenRegister\Search\Service\ViewService;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Search\Controller\ViewsController::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewPatch::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewEdits::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewPaging::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewResponses::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewWriteChecks::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\ViewService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ViewShareResolver::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ViewShareListValidator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ViewerReachResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AlertRecipientReach::class)]
#[UsesClass(\OCA\OpenRegister\Service\View\ViewAlert::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewStoreServices::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\ViewFormatting::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewAudience::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewEdit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AlertRecipientChange::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\CallerContext::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ReachedView::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ShareTargetLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\View\ViewAlertDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewEditApplier::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewPresentationRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewWrites::class)]
class ViewUpdateJudgedByChangeTest extends TestCase {

	private const SHARES = [['group' => 'sales', 'mode' => 'write'], ['group' => 'audit', 'mode' => 'read']];

	private IRequest&MockObject $request;

	private ViewMapper&MockObject $mapper;

	private ?View $written = null;

	private View $view;

	/**
	 * The controller for one caller in the given groups.
	 *
	 * @param string   $uid    The caller.
	 * @param string[] $groups The caller's groups.
	 *
	 * @return ViewsController
	 */
	private function controllerFor(string $uid, array $groups): ViewsController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('groupExists')->willReturn(true);
		$groupManager->method('getUserGroupIds')->willReturn($groups);
		$groupManager->method('isAdmin')->willReturn(false);

		$logger = new NullLogger();
		return new ViewsController(
			$this->request,
			new \OCA\OpenRegister\Search\Controller\Support\ViewsControllerServices(
				new \OCA\OpenRegister\Search\Controller\Support\ViewStoreServices(new ViewService(viewMapper: $this->mapper, logger: $logger, edits: new \OCA\OpenRegister\Search\Service\ViewEditApplier(viewMapper: $this->mapper, viewAlerts: new \OCA\OpenRegister\Service\View\ViewAlertDeclarations(), presentationRules: new \OCA\OpenRegister\Search\Service\ViewPresentationRules(schemaMapper: $this->createMock(SchemaMapper::class), objectAccess: new \OCA\OpenRegister\Tests\Unit\Service\Support\HierarchyOnlyAccess()))), $this->createMock(ViewPresentationService::class)),
				$logger,
				new ViewerReachResolver(caller: new \OCA\OpenRegister\Service\Rbac\CallerContext($session, $groupManager), logger: $logger),
				new \OCA\OpenRegister\Service\View\ViewAlertDeclarations()
			)
		);
	}//end controllerFor()

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->mapper = $this->createMock(ViewMapper::class);
		$this->mapper->method('update')->willReturnCallback(fn (View $view): View => $this->written = $view);

		$view = new View();
		$view->setId(7);
		$view->setName('Pipeline');
		$view->setDescription(null);
		$view->setOwner('owner');
		$view->setIsPublic(false);
		$view->setIsDefault(false);
		$view->setQuery(['registers' => [1], 'schemas' => [2], 'searchTerms' => []]);
		$view->setSharedWith(self::SHARES);
		$this->view = $view;
		$this->mapper->method('find')->willReturn($view);
	}//end setUp()

	/**
	 * The body EditView.vue sends: the whole view, with a changed query.
	 *
	 * @param array $overrides Fields to change on top.
	 *
	 * @return array
	 */
	private function modalBody(array $overrides = []): array {
		return array_merge(
			[
				'name' => 'Pipeline',
				'description' => '',
				'isPublic' => false,
				'isDefault' => false,
				'query' => ['registers' => [1], 'schemas' => [2], 'searchTerms' => ['open']],
			],
			$overrides
		);
	}//end modalBody()

	/**
	 * A write member saves the modal's full body with only the query changed.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-the-edit-modal-s-full-body-does-not-refuse-an-ordinary-edit
	 * @e2e saved-search-views::the-edit-modal-s-full-body-does-not-refuse-an-ordinary-edit
	 */
	public function testAWriteMemberSavesAnOrdinaryEdit(): void {
		$this->request->method('getParams')->willReturn($this->modalBody());

		$response = $this->controllerFor('member', ['sales'])->update('7');

		$this->assertSame(200, $response->getStatus(), json_encode($response->getData()));
		$this->assertSame(['open'], $this->written?->getQuery()['searchTerms']);
		$this->assertSame('owner', $this->written?->getOwner());
	}//end testAWriteMemberSavesAnOrdinaryEdit()

	/**
	 * A write member who also renames the view is refused on the name only.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-one-changed-forbidden-field-among-four-unchanged-ones-is-still-refused
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-a-write-member-cannot-rename-someone-else-s-view
	 * @e2e saved-search-views::one-changed-forbidden-field-among-four-unchanged-ones-is-still-refused
	 * @e2e saved-search-views::a-write-member-cannot-rename-someone-else-s-view
	 */
	public function testAWriteMemberIsRefusedOnTheChangedNameOnly(): void {
		$this->request->method('getParams')->willReturn($this->modalBody(['name' => 'Mine now']));

		$response = $this->controllerFor('member', ['sales'])->update('7');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['name'], $response->getData()['fields']);
		$this->assertNull($this->written);
	}//end testAWriteMemberIsRefusedOnTheChangedNameOnly()

	/**
	 * A write member cannot widen who sees the view, nor change its owner.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-a-writer-cannot-widen-the-share
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-a-write-member-cannot-change-who-sees-the-view
	 * @e2e saved-search-views::a-writer-cannot-widen-the-share
	 * @e2e saved-search-views::a-write-member-cannot-change-who-sees-the-view
	 */
	public function testAWriteMemberCannotChangeTheAudience(): void {
		$this->request->method('getParams')->willReturn(
			$this->modalBody(['isPublic' => true, 'owner' => 'member', 'sharedWith' => [['group' => 'everyone', 'mode' => 'write']]])
		);

		$response = $this->controllerFor('member', ['sales'])->update('7');

		$this->assertSame(403, $response->getStatus());
		$this->assertEqualsCanonicalizing(['isPublic', 'owner', 'sharedWith'], $response->getData()['fields']);
		$this->assertNull($this->written);
	}//end testAWriteMemberCannotChangeTheAudience()

	/**
	 * The same shares in another order, and a pagination key, are not a change.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-a-reordered-share-list-is-not-a-change
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-a-pagination-key-on-the-body-refuses-nothing
	 * @e2e saved-search-views::a-reordered-share-list-is-not-a-change
	 * @e2e saved-search-views::a-pagination-key-on-the-body-refuses-nothing
	 */
	public function testAReorderedShareListAndAPaginationKeyRefuseNothing(): void {
		$this->request->method('getParams')->willReturn(
			$this->modalBody(['sharedWith' => array_reverse(self::SHARES), '_limit' => 20])
		);

		$response = $this->controllerFor('member', ['sales'])->update('7');

		$this->assertSame(200, $response->getStatus(), json_encode($response->getData()));
	}//end testAReorderedShareListAndAPaginationKeyRefuseNothing()

	/**
	 * A read member changes nothing.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-a-read-member-changes-nothing
	 * @e2e saved-search-views::a-read-member-changes-nothing
	 */
	public function testAReadMemberIsRefused(): void {
		$this->request->method('getParams')->willReturn($this->modalBody());

		$response = $this->controllerFor('reader', ['audit'])->update('7');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['query'], $response->getData()['fields']);
		$this->assertNull($this->written);
	}//end testAReadMemberIsRefused()

	/**
	 * A caller the view does not reach gets 404, as for a view that does not exist.
	 */
	public function testAStrangerGetsNotFound(): void {
		$this->request->method('getParams')->willReturn($this->modalBody());

		$response = $this->controllerFor('stranger', ['other'])->update('7');

		$this->assertSame(404, $response->getStatus());
		$this->assertNull($this->written);
	}//end testAStrangerGetsNotFound()

	/**
	 * The owner changes name, audience and shares in one save.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-the-owner-changes-everything
	 * @e2e saved-search-views::the-owner-changes-everything
	 */
	public function testTheOwnerChangesEverything(): void {
		$this->request->method('getParams')->willReturn(
			$this->modalBody(['name' => 'Renamed', 'isPublic' => true, 'sharedWith' => [['group' => 'sales', 'mode' => 'read']]])
		);

		$response = $this->controllerFor('owner', [])->update('7');

		$this->assertSame(200, $response->getStatus(), json_encode($response->getData()));
		$this->assertSame('Renamed', $this->written?->getName());
		$this->assertSame([['group' => 'sales', 'mode' => 'read']], $this->written?->getSharedWith());
	}//end testTheOwnerChangesEverything()

	/**
	 * PATCH lets a write member change the query too.
	 */
	public function testAWriteMemberPatchesTheQuery(): void {
		$this->request->method('getParams')->willReturn(['query' => ['registers' => [1], 'schemas' => [2], 'searchTerms' => ['x']]]);

		$response = $this->controllerFor('member', ['sales'])->patch('7');

		$this->assertSame(200, $response->getStatus(), json_encode($response->getData()));
		$this->assertSame(['x'], $this->written?->getQuery()['searchTerms']);
	}//end testAWriteMemberPatchesTheQuery()

	/**
	 * A reader of a public view gets the 404 of a missing view and nothing is deleted.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-a-reader-of-a-public-view-cannot-delete-it
	 * @e2e saved-search-views::a-reader-of-a-public-view-cannot-delete-it
	 */
	public function testAReaderOfAPublicViewCannotDeleteIt(): void {
		$this->view->setIsPublic(true);
		$this->view->setSharedWith([]);
		$this->mapper->expects($this->never())->method('delete');

		$response = $this->controllerFor('reader', ['audit'])->destroy('7');

		$this->assertSame(404, $response->getStatus());
	}//end testAReaderOfAPublicViewCannotDeleteIt()

	/**
	 * A write member of a share gets the 404 of a missing view and nothing is deleted.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-a-write-member-cannot-delete-a-shared-view
	 * @e2e saved-search-views::a-write-member-cannot-delete-a-shared-view
	 */
	public function testAWriteMemberCannotDeleteASharedView(): void {
		$this->mapper->expects($this->never())->method('delete');

		$response = $this->controllerFor('member', ['sales'])->destroy('7');

		$this->assertSame(404, $response->getStatus());
	}//end testAWriteMemberCannotDeleteASharedView()

	/**
	 * The owner deletes the view: 204 and the mapper deletes it once.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-the-owner-deletes
	 * @e2e saved-search-views::the-owner-deletes
	 */
	public function testTheOwnerDeletes(): void {
		$this->mapper->expects($this->once())->method('delete')->with($this->view);

		$response = $this->controllerFor('owner', [])->destroy('7');

		$this->assertSame(204, $response->getStatus());
	}//end testTheOwnerDeletes()

	/**
	 * A user named in a write share may PATCH the query, and is refused on the audience.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-a-user-share-in-write-mode-may-update-the-query-not-the-audience
	 * @e2e saved-search-views::a-user-share-in-write-mode-may-update-the-query-not-the-audience
	 */
	public function testAUserShareInWriteModeMayUpdateTheQueryNotTheAudience(): void {
		$this->view->setSharedWith([['user' => 'fatma', 'mode' => 'write']]);

		$this->request->method('getParams')->willReturn(['query' => ['registers' => [1], 'schemas' => [2], 'searchTerms' => ['y']]]);
		$first = $this->controllerFor('fatma', [])->patch('7');
		$this->assertSame(200, $first->getStatus(), json_encode($first->getData()));
		$this->assertSame(['y'], $this->written?->getQuery()['searchTerms']);

		$this->written = null;
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParams')->willReturn(['sharedWith' => [['user' => 'fatma', 'mode' => 'write'], ['user' => 'bob', 'mode' => 'read']]]);
		$second = $this->controllerFor('fatma', [])->patch('7');
		$this->assertSame(403, $second->getStatus());
		$this->assertContains('sharedWith', $second->getData()['fields']);
		$this->assertNull($this->written);
	}//end testAUserShareInWriteModeMayUpdateTheQueryNotTheAudience()
}//end class
