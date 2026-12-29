<?php

/**
 * OpenRegister ViewsControllerRouteIdTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Search\Controller\Support\ViewsControllerServices;
use OCA\OpenRegister\Search\Controller\Support\ViewStoreServices;
use OCA\OpenRegister\Search\Controller\ViewsController;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Service\ViewEdit;
use OCA\OpenRegister\Search\Service\ViewPresentationService;
use OCA\OpenRegister\Search\Service\ViewService;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach;
use OCA\OpenRegister\Service\Rbac\ViewerReachResolver;
use OCA\OpenRegister\Tests\Unit\Support\MergingRequestFake;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A view read written back as its own PUT or PATCH body.
 *
 * Nextcloud merges a JSON body over the route parameters and hands the action
 * the merged `id`: the stored integer of the read, or whatever id the body
 * names. The request double merges in Nextcloud's order, and each action is
 * called with the merged value, as the dispatcher calls it.
 *
#[CoversClass(\OCA\OpenRegister\Search\Controller\ViewsController::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewPatch::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewEdits::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewPaging::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewResponses::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewWriteChecks::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewStoreServices::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\ViewFormatting::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewAudience::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewEdit::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ReachedView::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach::class)]
#[UsesClass(\OCA\OpenRegister\Service\View\ViewAlert::class)]
#[UsesClass(\OCA\OpenRegister\Tests\Unit\Support\MergingRequestFake::class)]
 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-read-can-be-written-back-unchanged
 */
#[CoversClass(\OCA\OpenRegister\Search\Controller\ViewsController::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewPatch::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewEdits::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewPaging::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewResponses::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewWriteChecks::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\ViewFormatting::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewAudience::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewEdit::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ReachedView::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach::class)]
#[UsesClass(\OCA\OpenRegister\Service\View\ViewAlert::class)]
#[UsesClass(\OCA\OpenRegister\Tests\Unit\Support\MergingRequestFake::class)]
#[UsesClass(\OCA\OpenRegister\Service\View\ViewAlertDeclarations::class)]
class ViewsControllerRouteIdTest extends TestCase {

	/**
	 * The view ids the service was asked to read.
	 *
	 * @var list<string>
	 */
	private array $read = [];

	/**
	 * The view ids the service was asked to save.
	 *
	 * @var list<string>
	 */
	private array $saved = [];

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function actions(): array {
		return [
			'PUT'   => ['update'],
			'PATCH' => ['patch'],
		];
	}//end actions()

	/**
	 * A view written back with its own integer id in the body is saved: 200, the routed view read and written.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-the-owner-writes-back-the-read-unchanged
	 * @e2e saved-search-views::the-owner-writes-back-the-read-unchanged
	 */
	#[DataProvider('actions')]
	public function testABodyIdOfTheStoredIntegerStillWritesTheRoutedView(string $action): void {
		$controller = $this->controller(urlParams: ['id' => '7'], body: ['id' => 7, 'name' => 'N', 'query' => ['registers' => [5]]]);

		$response = $controller->$action(7);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['7'], $this->read);
		$this->assertSame(['7'], $this->saved);
	}//end testABodyIdOfTheStoredIntegerStillWritesTheRoutedView()

	/**
	 * A body naming view 9 on PUT or PATCH of view 7: only view 7 is read and written.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-a-body-naming-another-view-does-not-move-the-write
	 * @e2e saved-search-views::a-body-naming-another-view-does-not-move-the-write
	 */
	#[DataProvider('actions')]
	public function testABodyNamingAnotherViewStillWritesTheRoutedView(string $action): void {
		$controller = $this->controller(urlParams: ['id' => '7'], body: ['id' => '9', 'name' => 'N', 'query' => ['registers' => [5]]]);

		$response = $controller->$action('9');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['7'], $this->read);
		$this->assertSame(['7'], $this->saved);
	}//end testABodyNamingAnotherViewStillWritesTheRoutedView()

	#[DataProvider('actions')]
	public function testWithoutRouteParametersTheGivenIdStands(string $action): void {
		$controller = $this->controller(urlParams: [], body: ['name' => 'N', 'query' => ['registers' => [5]]]);

		$response = $controller->$action(7);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['7'], $this->read);
		$this->assertSame(['7'], $this->saved);
	}//end testWithoutRouteParametersTheGivenIdStands()

	/**
	 * A controller whose collaborators let alice, the owner, write.
	 *
	 * @param array<string, mixed> $urlParams The route parameters.
	 * @param array<string, mixed> $body      The decoded JSON body.
	 *
	 * @return ViewsController
	 */
	private function controller(array $urlParams, array $body): ViewsController {
		$this->read  = [];
		$this->saved = [];

		$service = $this->createMock(ViewService::class);
		$service->method('findById')->willReturnCallback(function ($id): View {
			$this->read[] = $id;
			return $this->storedView();
		});
		$service->method('revise')->willReturnCallback(function (string $id, ViewEdit $edit): View {
			$this->saved[] = $id;
			return $this->storedView();
		});

		$viewers = $this->createMock(ViewerReachResolver::class);
		$viewers->method('currentUid')->willReturn('alice');
		$viewers->method('reachOf')->willReturnCallback(
			static fn (string $userId): ViewerReach => new ViewerReach(userId: $userId, groups: [], isAdmin: false)
		);
		$viewers->method('reaches')->willReturn(true);
		$viewers->method('refusedFields')->willReturn([]);
		$viewers->method('shareFindings')->willReturn([]);

		return new ViewsController(
			new MergingRequestFake(urlParams: $urlParams, body: $body),
			new ViewsControllerServices(
				new ViewStoreServices($service, $this->createMock(ViewPresentationService::class)),
				$this->createMock(LoggerInterface::class),
				$viewers,
				new \OCA\OpenRegister\Service\View\ViewAlertDeclarations()
			)
		);
	}//end controller()

	private function storedView(): View {
		$view = new View();
		$view->setOwner('alice');
		$view->setName('Stored');
		$view->setQuery(['registers' => [5]]);
		return $view;
	}//end storedView()
}//end class
