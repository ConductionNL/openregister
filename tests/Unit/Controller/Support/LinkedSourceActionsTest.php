<?php

/**
 * Unit test for LinkedSourceActions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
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

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use JsonSerializable;
use OCA\OpenRegister\Controller\Support\LinkedSourceActions;
use OCA\OpenRegister\Controller\Support\LinkedSourceActionsInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The request-reading closures behind the link and unlink endpoints.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\LinkedSourceActions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedSourceResponses::class)]
#[UsesClass(\OCA\OpenRegister\Db\LockTerms::class)]
#[UsesClass(\OCA\OpenRegister\Db\SoftDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class LinkedSourceActionsTest extends TestCase {
	private function request(array $params): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use ($params): mixed {
				if (array_key_exists($key, $params) === true) {
					return $params[$key];
				}

				return $default;
			}
		);
		return $request;
	}

	private function link(array $data): JsonSerializable {
		return new class ($data) implements JsonSerializable {
			public function __construct(private array $data) {
			}

			public function jsonSerialize(): array {
				return $this->data;
			}
		};
	}

	public function testOptionalStringIsNullWhenAbsentAndTextOtherwise(): void {
		$request = $this->request(['n' => 12, 'search' => 'case']);

		$actions = new LinkedSourceActions(request: $request);

		$this->assertNull($actions->optionalString('missing'));
		$this->assertSame('12', $actions->optionalString('n'));
		$this->assertSame('case', $actions->search());
		$this->assertNull((new LinkedSourceActions(request: $this->request([])))->search());
	}

	public function testSearchPageReadsQThenSearchAndTheLimitAndOffset(): void {
		$page = (new LinkedSourceActions(request: $this->request(['q' => 'beleid', 'search' => 'other', 'limit' => '10', 'offset' => '20'])))->searchPage();

		$this->assertSame('beleid', $page->search);
		$this->assertSame(10, $page->limit);
		$this->assertSame(20, $page->offset);

		$fallback = (new LinkedSourceActions(request: $this->request(['search' => 'case'])))->searchPage();

		$this->assertSame('case', $fallback->search);
		$this->assertSame(25, $fallback->limit);
		$this->assertSame(0, $fallback->offset);
		$this->assertNull((new LinkedSourceActions(request: $this->request([])))->searchPage()->search);
	}

	public function testLinkByIdPassesTheObjectAndTheIntegerId(): void {
		$object = new ObjectEntity();
		$seen   = [];
		$action = (new LinkedSourceActions($this->request(['cardId' => '42'])))->linkById(
			'cardId',
			function (ObjectEntity $o, int $id) use (&$seen): JsonSerializable {
				$seen = [$o, $id];
				return $this->link(['linked' => $id]);
			}
		);

		$response = $action($object);

		$this->assertSame($object, $seen[0]);
		$this->assertSame(42, $seen[1]);
		$this->assertSame(201, $response->getStatus());
		$this->assertSame(['linked' => 42], $response->getData());
	}

	public function testLinkByIdRefusesAMissingOrZeroIdWithoutLinking(): void {
		$called = false;
		$link   = static function () use (&$called): JsonSerializable {
			$called = true;
			throw new \LogicException('must not link');
		};

		foreach ([[], ['cardId' => '0'], ['cardId' => 'abc']] as $params) {
			$response = (new LinkedSourceActions($this->request($params)))->linkById('cardId', $link)(new ObjectEntity());
			$this->assertSame(400, $response->getStatus());
			$this->assertSame(['error' => 'cardId is required'], $response->getData());
		}

		$this->assertFalse($called);
	}

	public function testLinkByTextsPassesEveryTextInOrder(): void {
		$seen   = [];
		$action = (new LinkedSourceActions($this->request(['url' => 'https://x', 'title' => 'X'])))->linkByTexts(
			['url', 'title'],
			function (ObjectEntity $o, string ...$texts) use (&$seen): JsonSerializable {
				$seen = $texts;
				return $this->link(['ok' => true]);
			}
		);

		$this->assertSame(201, $action(new ObjectEntity())->getStatus());
		$this->assertSame(['https://x', 'X'], $seen);
	}

	public function testLinkByTextsRefusesTheFirstBlankParameter(): void {
		$action = (new LinkedSourceActions($this->request(['url' => '  ', 'title' => ''])))->linkByTexts(
			['url', 'title'],
			static fn (): JsonSerializable => throw new \LogicException('must not link')
		);

		$response = $action(new ObjectEntity());

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'url is required'], $response->getData());

		$second = (new LinkedSourceActions($this->request(['url' => 'u'])))->linkByTexts(
			['url', 'title'],
			static fn (): JsonSerializable => throw new \LogicException('must not link')
		);
		$this->assertSame(['error' => 'title is required'], $second(new ObjectEntity())->getData());
	}

	public function testUnlinkPassesTheObjectUuid(): void {
		$object = new ObjectEntity();
		$object->setUuid('uuid-1');
		$seen = null;

		$response = (new LinkedSourceActions(request: $this->request([])))->unlink(static function (string $uuid) use (&$seen): void {
			$seen = $uuid;
		})($object);

		$this->assertSame('uuid-1', $seen);
		$this->assertSame(['success' => true], $response->getData());
	}

	public function testTheLinkControllersAndTimeTrackerReachTheActionsThroughTheInterface(): void {
		$builder = new \ReflectionMethod(\OCA\OpenRegister\Controller\Trait\ObjectLinkActionsTrait::class, 'linkActions');
		$this->assertSame(LinkedSourceActionsInterface::class, (string) $builder->getReturnType());

		$holder = new \ReflectionProperty(\OCA\OpenRegister\Controller\Support\TimeTrackerLinkActions::class, 'sourceActions');
		$this->assertSame(LinkedSourceActionsInterface::class, (string) $holder->getType());

		$actions = new LinkedSourceActions(request: $this->request(['search' => 'plan']));
		$this->assertInstanceOf(LinkedSourceActionsInterface::class, $actions);
		$this->assertSame('plan', $actions->search());
	}
}
