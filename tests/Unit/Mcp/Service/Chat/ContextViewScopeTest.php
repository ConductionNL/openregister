<?php

/**
 * Unit tests for ContextViewScope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat;

use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Mcp\Service\Chat\ContextViewScope;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The view scope keeps files and the objects inside the views, and fails closed.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(ContextViewScope::class)]
class ContextViewScopeTest extends TestCase {

	/**
	 * The object search.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private $objects;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * The search options each call received.
	 *
	 * @var list<array{query: array, options: SearchOptions}>
	 */
	private array $calls = [];

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The scope under test.
	 *
	 * @return ContextViewScope
	 */
	private function scope(): ContextViewScope {
		return new ContextViewScope(objectService: $this->objects, logger: $this->logger);
	}//end scope()

	/**
	 * Let the object search find the given uuids, recording each call.
	 *
	 * @param string[] $inside The uuids that lie inside the views.
	 *
	 * @return void
	 */
	private function searchFinds(array $inside): void {
		$this->objects->method('searchObjects')->willReturnCallback(
			function (array $query=[], bool $_rbac=true, bool $_multitenancy=true, SearchOptions $options=new SearchOptions()) use ($inside): array {
				$this->calls[] = ['query' => $query, 'options' => $options];
				$found         = [];
				foreach (array_intersect(($options->selection->ids ?? []), $inside) as $uuid) {
					$entity = new ObjectEntity();
					$entity->setUuid($uuid);
					$found[] = $entity;
				}

				return $found;
			}
		);
	}//end searchFinds()

	/**
	 * The search results used throughout: two objects (one with JSON metadata) and a file.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function results(): array {
		return [
			['entity_type' => 'object', 'entity_id' => '1', 'metadata' => ['uuid' => 'in-view']],
			['entity_type' => 'object', 'entity_id' => '2', 'metadata' => '{"uuid":"outside"}'],
			['entity_type' => 'file', 'entity_id' => '77', 'metadata' => ['file_id' => 77]],
		];
	}//end results()

	/**
	 * Only the objects the view-scoped search finds stay; files always stay.
	 *
	 * @return void
	 */
	public function testKeepsFilesAndTheObjectsInsideTheViews(): void {
		$this->searchFinds(inside: ['in-view']);

		$kept = $this->scope()->limit(results: self::results(), views: ['open-cases']);

		$this->assertSame(['1', '77'], array_column($kept, 'entity_id'));
	}//end testKeepsFilesAndTheObjectsInsideTheViews()

	/**
	 * The search is asked once, for the distinct object uuids, bounded by the views as required.
	 *
	 * @return void
	 */
	public function testAsksTheViewScopedSearchForTheDistinctObjectUuids(): void {
		$this->searchFinds(inside: []);
		$results   = self::results();
		$results[] = ['entity_type' => 'object', 'entity_id' => '1', 'metadata' => ['uuid' => 'in-view']];

		$this->scope()->limit(results: $results, views: ['b' => 'open-cases']);

		$this->assertCount(1, $this->calls);
		$this->assertSame(['_limit' => 2], $this->calls[0]['query']);
		$this->assertSame(['in-view', 'outside'], $this->calls[0]['options']->selection->ids);
		$this->assertSame(['open-cases'], $this->calls[0]['options']->views);
		$this->assertTrue($this->calls[0]['options']->viewScopeRequired);
	}//end testAsksTheViewScopedSearchForTheDistinctObjectUuids()

	/**
	 * With no view left, every object is withheld without asking the search.
	 *
	 * @return void
	 */
	public function testNoViewsWithholdsEveryObject(): void {
		$this->objects->expects($this->never())->method('searchObjects');

		$kept = $this->scope()->limit(results: self::results(), views: []);

		$this->assertSame(['77'], array_column($kept, 'entity_id'));
	}//end testNoViewsWithholdsEveryObject()

	/**
	 * A failing search withholds every object and logs a warning (fail closed).
	 *
	 * @return void
	 */
	public function testAFailingSearchWithholdsEveryObject(): void {
		$this->objects->method('searchObjects')->willThrowException(new RuntimeException('view gone'));
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				$this->stringContains('Agent views could not be applied'),
				$this->callback(static fn (array $context): bool => $context['error'] === 'view gone')
			);

		$kept = $this->scope()->limit(results: self::results(), views: ['open-cases']);

		$this->assertSame(['77'], array_column($kept, 'entity_id'));
	}//end testAFailingSearchWithholdsEveryObject()

	/**
	 * An object hit without a uuid in its metadata falls back to its entity id.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutAMetadataUuidUsesItsEntityId(): void {
		$this->searchFinds(inside: ['abc']);
		$results = [
			['entity_type' => 'object', 'entity_id' => 'abc'],
			['entity_type' => 'object', 'entity_id' => 'xyz', 'metadata' => 'not json'],
		];

		$kept = $this->scope()->limit(results: $results, views: ['open-cases']);

		$this->assertSame(['abc'], array_column($kept, 'entity_id'));
	}//end testAnObjectWithoutAMetadataUuidUsesItsEntityId()
}//end class
