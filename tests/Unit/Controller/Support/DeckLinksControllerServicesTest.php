<?php

/**
 * Unit tests for DeckLinksControllerServices: reading a Deck placement and card draft from a request.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DeckLinksControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\DeckPlacement;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\DeckLinkServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The Deck links controller reads board, stack and card fields from the request and remembers placements per schema.
 */
final class DeckLinksControllerServicesTest extends TestCase {

	private AppSettingsInterface&MockObject $settings;

	private DeckLinksControllerServices $services;

	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(AppSettingsInterface::class);
		$this->services = new DeckLinksControllerServices(
			deckLinkService: $this->createMock(DeckLinkServiceInterface::class),
			objectService: $this->createMock(ObjectOperationsInterface::class),
			settingsService: $this->settings,
		);
	}

	/**
	 * A request answering getParam() from the given map, with the caller's default for absent keys.
	 *
	 * @param array<string,mixed> $params The request parameters.
	 */
	private function request(array $params): IRequest&MockObject {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => array_key_exists($key, $params) === true ? $params[$key] : $default
		);

		return $request;
	}

	public function testPlacementCastsBoardAndStackToIntegers(): void {
		$placement = $this->services->placementFrom(request: $this->request(params: ['boardId' => '7', 'stackId' => '12']));

		$this->assertSame([7, 12], [$placement->boardId, $placement->stackId]);
	}

	public function testPlacementDefaultsToZeroWhenAbsent(): void {
		$placement = $this->services->placementFrom(request: $this->request(params: []));

		$this->assertSame([0, 0], [$placement->boardId, $placement->stackId]);
	}

	public function testCardDraftCarriesTitlePlacementAndDetails(): void {
		$placement = new DeckPlacement(boardId: 3, stackId: 4);
		$draft     = $this->services->cardDraftFrom(
			request: $this->request(params: ['title' => 'Review', 'description' => 'Check it', 'duedate' => '2027-01-15']),
			placement: $placement
		);

		$this->assertSame(
			['Review', 4, 3, '2027-01-15', "Check it\n\n[Object: u1](/apps/openregister/objects/u1)"],
			[$draft->title, $draft->stackId, $draft->boardId(), $draft->duedate(), $draft->descriptionFor(objectUuid: 'u1')]
		);
	}

	public function testCardDraftLeavesAbsentDetailsEmpty(): void {
		$draft = $this->services->cardDraftFrom(request: $this->request(params: []), placement: new DeckPlacement(boardId: 1, stackId: 2));

		$this->assertSame(
			['', null, '[Object: u2](/apps/openregister/objects/u2)'],
			[$draft->title, $draft->duedate(), $draft->descriptionFor(objectUuid: 'u2')]
		);
	}

	public function testRememberPlacementStoresItForEverySchema(): void {
		$placement = new DeckPlacement(boardId: 5, stackId: 6);
		$stored    = [];
		$this->settings->expects($this->exactly(2))
			->method('setDeckDefault')
			->willReturnCallback(static function (string $schemaSlug, DeckPlacement $placement) use (&$stored): void {
				$stored[] = [$schemaSlug, $placement->boardId, $placement->stackId];
			});

		$this->services->rememberPlacement(schemaKeys: ['cases', 'tasks'], placement: $placement);

		$this->assertSame([['cases', 5, 6], ['tasks', 5, 6]], $stored);
	}
}//end class
