<?php

/**
 * MapLinksController actions: list, link, create-and-link, unlink and the favourites picker.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use Exception;
use OCA\OpenRegister\Controller\MapLinksController;
use OCA\OpenRegister\Controller\Support\MapLinksControllerServices;
use OCA\OpenRegister\Db\MapLink;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\LinkTarget;
use OCA\OpenRegister\Service\MapLinkServiceInterface;
use OCA\OpenRegister\Service\PoiDraft;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Every action answers 501 without NC Maps, 404 for a missing object, and otherwise does what it says.
 */
#[CoversClass(\OCA\OpenRegister\Controller\MapLinksController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedSourceResponses::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\MapLinksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectLinkRoute::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Trait\ObjectLinkActionsTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\MapLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\XwikiLink::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\PoiDraft::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Trait\ResolvesLinkedObjectTrait::class)]
class MapLinksControllerActionsTest extends TestCase {
	/**
	 * The NC Maps link service double.
	 *
	 * @var MapLinkServiceInterface&MockObject
	 */
	private MapLinkServiceInterface&MockObject $maps;

	/**
	 * The object service double.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The request parameters.
	 *
	 * @var array
	 */
	private array $params = [];

	protected function setUp(): void {
		$this->maps    = $this->createMock(MapLinkServiceInterface::class);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
	}

	private function controller(): MapLinksController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			function (string $key, mixed $default = null): mixed {
				if (array_key_exists($key, $this->params) === false) {
					return $default;
				}
				return $this->params[$key];
			}
		);
		return new MapLinksController($request, new MapLinksControllerServices($this->maps, $this->objects));
	}

	private function withObject(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setRegister('3');
		$object->setSchema('8');
		$this->maps->method('isMapsAvailable')->willReturn(true);
		$this->objects->method('getObject')->willReturn($object);
		return $object;
	}

	private function link(array $data): MapLink {
		$link = new MapLink();
		foreach ($data as $field => $value) {
			$link->{'set' . ucfirst($field)}($value);
		}

		return $link;
	}

	public function testEveryActionAnswers501WithoutNcMaps(): void {
		$this->maps->method('isMapsAvailable')->willReturn(false);
		$this->maps->expects($this->never())->method('getAvailablePois');
		$controller = $this->controller();

		foreach (
			[
				$controller->index('r', 's', 'id'),
				$controller->link('r', 's', 'id'),
				$controller->createAndLink('r', 's', 'id'),
				$controller->destroy('r', 's', 'id', '5'),
				$controller->available(),
			] as $response
		) {
			$this->assertSame(501, $response->getStatus());
			$this->assertSame(['error' => 'NC Maps app is not installed', 'code' => 'APP_NOT_AVAILABLE'], $response->getData());
		}
	}

	public function testTheLinkedPoisOfTheObjectAreListed(): void {
		$this->withObject();
		$this->objects->expects($this->once())->method('setRegister')->with('zaken');
		$this->objects->expects($this->once())->method('setSchema')->with('zaak');
		$this->objects->expects($this->once())->method('setObject')->with('obj-1');
		$this->maps->expects($this->once())->method('getLinkedPois')->with('obj-1')->willReturn([['id' => 1], ['id' => 2]]);

		$response = $this->controller()->index('zaken', 'zaak', 'obj-1');
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [['id' => 1], ['id' => 2]], 'total' => 2], $response->getData());
	}

	public function testListingAMissingObjectIs404AndAFailureIs500(): void {
		$this->maps->method('isMapsAvailable')->willReturn(true);
		$this->objects->method('setObject')->willThrowException(new DoesNotExistException('gone'));
		$response = $this->controller()->index('r', 's', 'x');
		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());

		$this->setUp();
		$this->withObject();
		$this->maps->method('getLinkedPois')->willThrowException(new RuntimeException('maps down', 409));
		$failed = $this->controller()->index('r', 's', 'obj-1');
		$this->assertSame(500, $failed->getStatus());
		$this->assertSame(['error' => 'maps down'], $failed->getData());
	}

	public function testANullObjectIs404(): void {
		$this->maps->method('isMapsAvailable')->willReturn(true);
		$this->objects->method('getObject')->willReturn(null);
		$this->assertSame(404, $this->controller()->link('r', 's', 'x')->getStatus());
	}

	public function testLinkingNeedsAFavoriteId(): void {
		$this->withObject();
		$this->maps->expects($this->never())->method('linkPoi');
		$response = $this->controller()->link('r', 's', 'obj-1');
		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'favoriteId is required'], $response->getData());
	}

	public function testAFavoriteIsLinkedToTheObjectsTarget(): void {
		$this->withObject();
		$this->params = ['favoriteId' => '12'];
		$this->maps->expects($this->once())->method('linkPoi')
			->with(
				$this->callback(
					static fn (LinkTarget $target): bool => $target->objectUuid === 'obj-1' && $target->registerId === 3 && $target->schemaId() === 8
				),
				12
			)
			->willReturn($this->link(['favoriteId' => 12]));

		$response = $this->controller()->link('r', 's', 'obj-1');
		$this->assertSame(201, $response->getStatus());
		$this->assertSame(12, $response->getData()['favoriteId']);
	}

	public function testALinkFailureIsMappedByItsCode(): void {
		$this->withObject();
		$this->params = ['favoriteId' => 4];
		$this->maps->method('linkPoi')->willThrowException(new Exception('already linked', 409));
		$response = $this->controller()->link('r', 's', 'obj-1');
		$this->assertSame(409, $response->getStatus());
		$this->assertSame(['error' => 'already linked'], $response->getData());

		$this->setUp();
		$this->withObject();
		$this->params = ['favoriteId' => 4];
		$this->maps->method('linkPoi')->willThrowException(new Exception('teapot', 418));
		$this->assertSame(400, $this->controller()->link('r', 's', 'obj-1')->getStatus());
	}

	public function testCreatingAPoiNeedsANameAndAPosition(): void {
		$this->withObject();
		$this->maps->expects($this->never())->method('createAndLinkPoi');
		$cases = [
			[['name' => '  ', 'lat' => 1, 'lng' => 2], 'name is required'],
			[['name' => 'Stadhuis', 'lng' => 2], 'lat and lng are required'],
			[['name' => 'Stadhuis', 'lat' => '', 'lng' => 2], 'lat and lng are required'],
			[['name' => 'Stadhuis', 'lat' => 1], 'lat and lng are required'],
			[['name' => 'Stadhuis', 'lat' => 1, 'lng' => ''], 'lat and lng are required'],
		];
		foreach ($cases as [$params, $error]) {
			$this->params = $params;
			$response     = $this->controller()->createAndLink('r', 's', 'obj-1');
			$this->assertSame(400, $response->getStatus());
			$this->assertSame(['error' => $error], $response->getData());
		}
	}

	public function testAPoiIsCreatedWithItsPositionAndNotes(): void {
		$this->withObject();
		$this->params = ['name' => 'Stadhuis', 'lat' => '52.1', 'lng' => '4.3', 'category' => 7, 'comment' => 'Ingang achter'];
		$this->maps->expects($this->once())->method('createAndLinkPoi')
			->with(
				$this->callback(static fn (LinkTarget $target): bool => $target->objectUuid === 'obj-1' && $target->schemaId() === 8),
				$this->callback(
					static fn (PoiDraft $poi): bool => $poi->name === 'Stadhuis' && $poi->lat() === 52.1 && $poi->lng() === 4.3
						&& $poi->category() === '7' && $poi->comment() === 'Ingang achter'
				)
			)
			->willReturn($this->link(['name' => 'Stadhuis']));

		$response = $this->controller()->createAndLink('r', 's', 'obj-1');
		$this->assertSame(201, $response->getStatus());
		$this->assertSame('Stadhuis', $response->getData()['name']);
	}

	public function testAPoiWithoutNotesHasNone(): void {
		$this->withObject();
		$this->params = ['name' => 'Markt', 'lat' => 0, 'lng' => 0];
		$this->maps->expects($this->once())->method('createAndLinkPoi')
			->with($this->anything(), $this->callback(static fn (PoiDraft $poi): bool => $poi->category() === null && $poi->comment() === null))
			->willReturn($this->link([]));
		$this->assertSame(201, $this->controller()->createAndLink('r', 's', 'obj-1')->getStatus());
	}

	public function testAFavoriteIsUnlinked(): void {
		$this->withObject();
		$this->maps->expects($this->once())->method('unlinkPoi')->with('obj-1', 12);
		$response = $this->controller()->destroy('r', 's', 'obj-1', '12');
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['success' => true], $response->getData());
	}

	public function testUnlinkingAnUnknownLinkIs404(): void {
		$this->withObject();
		$this->maps->method('unlinkPoi')->willThrowException(new DoesNotExistException('no link'));
		$this->assertSame(404, $this->controller()->destroy('r', 's', 'obj-1', '12')->getStatus());
	}

	public function testTheFavouritesPickerPassesTheSearch(): void {
		$this->maps->method('isMapsAvailable')->willReturn(true);
		$this->maps->expects($this->exactly(2))->method('getAvailablePois')
			->willReturnCallback(
				static function (?string $search): array {
					if ($search === null) {
						return [['id' => 1]];
					}
					return [['id' => 2], ['id' => 3]];
				}
			);

		$this->assertSame(['results' => [['id' => 1]], 'total' => 1], $this->controller()->available()->getData());

		$this->params = ['search' => 42];
		$this->assertSame(['results' => [['id' => 2], ['id' => 3]], 'total' => 2], $this->controller()->available()->getData());
	}
}
