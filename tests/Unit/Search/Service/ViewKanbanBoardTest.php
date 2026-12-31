<?php

/**
 * ViewKanbanBoard: a kanban view drawn as columns of cards.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Service\ViewKanbanBoard;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/saved-search-views/spec.md
 */
class ViewKanbanBoardTest extends TestCase {

	/**
	 * The object search.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The property access port.
	 *
	 * @var PropertyAccessInterface&MockObject
	 */
	private PropertyAccessInterface&MockObject $access;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->access  = $this->createMock(PropertyAccessInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
	}

	/**
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return ViewKanbanBoard The board under test.
	 */
	private function board(array $properties): ViewKanbanBoard {
		$schema = new Schema();
		$schema->setProperties($properties);
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('find')->willReturn($schema);

		return new ViewKanbanBoard(
			objects: $this->objects,
			schemas: new SchemaRefInRegister(schemas: $mapper),
			propertyRbac: $this->access,
			logger: $this->logger
		);
	}

	/**
	 * @param array<string, mixed> $kanban The kanban block of the presentation.
	 *
	 * @return View The view.
	 */
	private static function view(array $kanban): View {
		$view = new View();
		$view->setPresentation(['viewType' => 'kanban', 'kanban' => $kanban]);
		$view->setQuery(['registers' => ['r'], 'schemas' => ['s'], 'filters' => ['_unreadFor' => 'ann']]);

		return $view;
	}

	public function testOneColumnPerEnumValueWithItsCards(): void {
		$this->access->method('maySummariseValues')->willReturn(true);
		$this->objects->expects(self::once())->method('setRegister')->with('r');
		$this->objects->expects(self::once())->method('setSchema')->with('s');
		$asked = [];
		$this->objects->method('searchObjectsPaginated')->willReturnCallback(
			static function (array $query) use (&$asked): array {
				$asked[] = $query;
				return ['results' => [['id' => $query['status']]], 'total' => 4];
			}
		);

		$board = $this->board(properties: ['status' => ['type' => 'string', 'enum' => ['open', 'done']]])
			->forView(view: self::view(kanban: ['groupByField' => 'status']));

		self::assertSame('kanban', $board['viewType']);
		self::assertSame('status', $board['groupByField']);
		self::assertSame(['open', 'done'], array_column($board['columns'], 'value'));
		self::assertSame([['id' => 'open']], $board['columns'][0]['cards']);
		self::assertSame(4, $board['columns'][1]['total']);
		self::assertArrayNotHasKey('_unreadFor', $asked[0], 'A reader key from the stored query never reaches the search.');
	}

	public function testWithoutAnEnumTheColumnsComeFromTheFacets(): void {
		$this->access->method('maySummariseValues')->willReturn(true);
		$this->objects->method('getFacetsForObjects')->willReturn(
			['facets' => ['status' => ['buckets' => [['key' => 'a'], ['value' => 'b'], ['other' => 'x']]]]]
		);
		$this->objects->method('searchObjectsPaginated')->willReturn(['results' => []]);

		$board = $this->board(properties: ['status' => ['type' => 'string']])->forView(view: self::view(kanban: ['groupByField' => 'status']));

		self::assertSame(['a', 'b'], array_column($board['columns'], 'value'));
	}

	public function testAFailedDiscoveryIsLoggedAndGivesNoColumns(): void {
		$this->access->method('maySummariseValues')->willReturn(true);
		$this->objects->method('getFacetsForObjects')->willThrowException(new RuntimeException('index down'));
		$this->logger->expects(self::once())->method('error')->with(self::stringContains('index down'));

		$board = $this->board(properties: ['status' => ['type' => 'string']])->forView(view: self::view(kanban: ['groupByField' => 'status']));

		self::assertSame([], $board['columns']);
	}

	public function testABoardOnAPropertyTheCallerMayNotReadIsRefused(): void {
		$this->access->method('maySummariseValues')->willReturn(false);
		$this->objects->expects(self::never())->method('searchObjectsPaginated');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("This board groups on 'salary', which you may not read");

		$this->board(properties: ['salary' => ['type' => 'number']])->forView(view: self::view(kanban: ['groupByField' => 'salary']));
	}

	public function testAViewThatIsNoKanbanIsRefused(): void {
		$view = new View();
		$view->setPresentation(['viewType' => 'calendar']);

		$this->expectExceptionMessage('View is not a kanban view (viewType is "calendar")');

		$this->board(properties: [])->forView(view: $view);
	}

	public function testAKanbanWithoutAGroupingFieldIsRefused(): void {
		$this->expectExceptionMessage('Kanban view is missing kanban.groupByField');

		$this->board(properties: [])->forView(view: self::view(kanban: []));
	}
}
