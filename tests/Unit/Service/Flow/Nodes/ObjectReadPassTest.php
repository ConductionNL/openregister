<?php

/**
 * Unit tests for ObjectReadPass: one input item of an object-read step becomes its output items.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\NodeInvocation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeSources;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadPass;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadRun;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\ObjectReadPass
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\Register
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Service\Flow\FlowItems
 * @uses \OCA\OpenRegister\Service\Flow\FlowItemOptions
 * @uses \OCA\OpenRegister\Service\Flow\FlowItemShape
 * @uses \OCA\OpenRegister\Service\Flow\FlowValueTemplate
 * @uses \OCA\OpenRegister\Service\Flow\FlowValueRenderer
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\NodeInvocation
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeSources
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\ObjectReadQuery
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\ObjectReadRun
 */
final class ObjectReadPassTest extends TestCase {

	/**
	 * The object service double.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objects;

	/**
	 * The user each read runs as, as runAs() received it.
	 *
	 * @var list<IUser>
	 */
	private array $actedAs = [];

	/**
	 * The config each findAll() received.
	 *
	 * @var list<array>
	 */
	private array $queries = [];

	/**
	 * Objects findAll() returns.
	 *
	 * @var array
	 */
	private array $found = [];

	/**
	 * The pass under test.
	 *
	 * @var ObjectReadPass
	 */
	private ObjectReadPass $pass;

	/**
	 * Wire the pass over a recording object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('setRegister')->willReturnSelf();
		$this->objects->method('setSchema')->willReturnSelf();
		$this->objects->method('runAs')->willReturnCallback(
			function (IUser $user, callable $operation) {
				$this->actedAs[] = $user;
				return $operation();
			}
		);
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config): array {
				$this->queries[] = $config;
				return $this->found;
			}
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);

		$this->pass = new ObjectReadPass(
			sources: new ObjectNodeSources($this->objects, $this->createMock(RegisterMapper::class), $this->createMock(SchemaMapper::class)),
			presentation: new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);
	}//end setUp()

	/**
	 * A run over one item with this record and step configuration.
	 *
	 * @param array $json   The item's record.
	 * @param array $config The step configuration.
	 * @param IUser|null $owner The run owner.
	 *
	 * @return ObjectReadRun
	 */
	private function readRun(array $json, array $config, ?IUser $owner=null): ObjectReadRun {
		return new ObjectReadRun(
			step: new NodeInvocation(items: [FlowItems::item(json: $json)], config: $config, context: []),
			owner: ($owner ?? $this->createMock(IUser::class)),
			register: new Register(),
			schema: new Schema()
		);
	}//end readRun()

	/**
	 * A stored object.
	 *
	 * @param string $uuid   Its uuid.
	 * @param array  $record Its fields.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $uuid, array $record): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($record);
		return $object;
	}//end entity()

	/**
	 * By default the matches land as a list under `objects`, each with its uuid, as the run owner.
	 *
	 * @return void
	 */
	public function testMatchesLandAsAListUnderTheDefaultKey(): void {
		$owner       = $this->createMock(IUser::class);
		$this->found = [$this->entity('u-1', ['name' => 'a']), 'not an entity', $this->entity('u-2', ['name' => 'b'])];

		$items = $this->pass->itemsFor(run: $this->readRun(json: ['repo' => 'x'], config: [], owner: $owner), index: 0);

		$this->assertCount(1, $items);
		$this->assertSame('x', $items[0][FlowItems::JSON]['repo']);
		$this->assertSame([['id' => 'u-1', 'name' => 'a', 'uuid' => 'u-1'], ['id' => 'u-2', 'name' => 'b', 'uuid' => 'u-2']], $items[0][FlowItems::JSON]['objects']);
		$this->assertSame([$owner], $this->actedAs);
		$this->assertSame(['filters' => [], 'limit' => 100, 'offset' => 0], $this->queries[0]);
	}//end testMatchesLandAsAListUnderTheDefaultKey()

	/**
	 * `output` names the key; `fanOut` makes one item per object, merged over the input record.
	 *
	 * @return void
	 */
	public function testOutputAndFanOut(): void {
		$this->found = [$this->entity('u-1', ['name' => 'a']), $this->entity('u-2', ['name' => 'b'])];

		$listed = $this->pass->itemsFor(run: $this->readRun(json: [], config: ['output' => ' locks ']), index: 0);
		$fanned = $this->pass->itemsFor(run: $this->readRun(json: ['repo' => 'x'], config: ['fanOut' => true]), index: 0);

		$this->assertArrayHasKey('locks', $listed[0][FlowItems::JSON]);
		$this->assertCount(2, $fanned);
		$this->assertSame(['repo' => 'x', 'id' => 'u-2', 'name' => 'b', 'uuid' => 'u-2'], $fanned[1][FlowItems::JSON]);
	}//end testOutputAndFanOut()

	/**
	 * The limit is capped at 1000, falls back to 100 below 1, and a paged read starts at pass times limit.
	 *
	 * @return void
	 */
	public function testLimitAndPaging(): void {
		$this->pass->itemsFor(run: $this->readRun(json: [], config: ['limit' => 5000]), index: 0);
		$this->pass->itemsFor(run: $this->readRun(json: [], config: ['limit' => 0]), index: 0);
		$this->pass->itemsFor(run: $this->readRun(json: ['iteration' => ['index' => 3]], config: ['limit' => 20, 'paged' => true]), index: 0);
		$this->pass->itemsFor(run: $this->readRun(json: ['iteration' => ['index' => 3]], config: ['limit' => 20]), index: 0);

		$this->assertSame([1000, 100, 20, 20], array_column($this->queries, 'limit'));
		$this->assertSame([0, 0, 60, 0], array_column($this->queries, 'offset'));
	}//end testLimitAndPaging()

	/**
	 * Filters render from the item; a placeholder that renders empty is refused before any read.
	 *
	 * @return void
	 */
	public function testFiltersRenderAndAnEmptyPlaceholderIsRefused(): void {
		$this->pass->itemsFor(run: $this->readRun(json: ['repo' => 'x'], config: ['filters' => ['key' => 'lock {{repo}}']]), index: 0);
		$this->assertSame(['key' => 'lock x'], $this->queries[0]['filters']);

		try {
			$this->pass->itemsFor(run: $this->readRun(json: [], config: ['filters' => ['key' => 'lock {{repo}}']]), index: 0);
			$this->fail('An empty filter placeholder was read.');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('could not be rendered: repo resolved to nothing', $e->getMessage());
			$this->assertCount(1, $this->queries);
		}
	}//end testFiltersRenderAndAnEmptyPlaceholderIsRefused()

	/**
	 * A failing read throws instead of returning an empty list.
	 *
	 * @return void
	 */
	public function testAFailedReadThrows(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('runAs')->willThrowException(new \Exception('database gone'));
		$pass = new ObjectReadPass(
			sources: new ObjectNodeSources($objects, $this->createMock(RegisterMapper::class), $this->createMock(SchemaMapper::class)),
			presentation: new FlowNodePresentation($this->createMock(IL10N::class), $this->createMock(IURLGenerator::class))
		);

		$this->expectException(RuntimeException::class);
		$pass->itemsFor(run: $this->readRun(json: [], config: []), index: 0);
	}//end testAFailedReadThrows()
}//end class
