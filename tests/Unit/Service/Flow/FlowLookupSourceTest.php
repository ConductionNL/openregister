<?php

/**
 * Unit tests for FlowLookupSource.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\TriggerLookup;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowLookupSource;
use OCA\OpenRegister\Service\Flow\FlowObjectLookup;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

/**
 * The engine reads flows from the table until the setting moves it to the `flow` objects.
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */
class FlowLookupSourceTest extends TestCase {

	/**
	 * The flow table.
	 *
	 * @var FlowMapperInterface&MockObject
	 */
	private FlowMapperInterface&MockObject $table;

	/**
	 * The object store behind the object lookup.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	protected function setUp(): void {
		parent::setUp();
		$this->table   = $this->createMock(FlowMapperInterface::class);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
	}//end setUp()

	private function source(bool $readsObjects): FlowLookupSource {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueBool')
			->with('openregister', 'flows_read_from_objects', false)
			->willReturn($readsObjects);

		return new FlowLookupSource($this->table, $config, $this->container());
	}//end source()

	private function container(): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(FlowObjectLookup::class)->willReturn(new FlowObjectLookup(objects: $this->objects));

		return $container;
	}//end container()

	private static function flowObject(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject(['name' => 'From the object', 'trigger' => 'object.created', 'enabled' => true, 'nodes' => [['id' => 'object-node']]]);

		return $object;
	}//end flowObject()

	public function testTheTableAnswersWhileTheSettingIsOff(): void {
		$row = new Flow();
		$row->setUuid('flow-1');
		$this->table->expects(self::once())->method('findByUuid')->with('flow-1')->willReturn($row);
		$this->objects->expects(self::never())->method('find');

		$this->assertSame($row, $this->source(false)->findByUuid('flow-1'));
	}//end testTheTableAnswersWhileTheSettingIsOff()

	public function testTheRunnerWalksTheObjectOnceTheSettingIsOn(): void {
		$this->table->expects(self::never())->method('findByTrigger');
		$this->objects->method('searchObjects')->willReturn([self::flowObject('flow-1')]);

		$found = $this->source(true)->findByTrigger(new TriggerLookup(trigger: 'object.created'));

		$this->assertCount(1, $found);
		$this->assertSame([['id' => 'object-node']], $found[0]->getNodes());
	}//end testTheRunnerWalksTheObjectOnceTheSettingIsOn()

	public function testADeclaredFlowComesFromTheChosenStore(): void {
		$this->table->expects(self::once())->method('findDeclared')->with('notify', 'case')->willReturn(null);
		$this->objects->expects(self::never())->method('searchObjects');

		$this->assertNull($this->source(false)->findDeclared('notify', 'case'));
	}//end testADeclaredFlowComesFromTheChosenStore()

	public function testAnObjectFlowIsFoundByUuidOnceTheSettingIsOn(): void {
		$this->table->expects(self::never())->method('findByUuid');
		$this->objects->method('find')->willReturn(self::flowObject('flow-2'));

		$this->assertSame('From the object', $this->source(true)->findByUuid('flow-2')->getName());
	}//end testAnObjectFlowIsFoundByUuidOnceTheSettingIsOn()

	public function testTheSettingIsOffByDefault(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueBool')->willReturnArgument(2);

		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::never())->method('get');

		$source = new FlowLookupSource($this->table, $config, $container);

		$this->assertFalse($source->readsObjects());
		$this->table->method('findDeclared')->willReturn(null);
		$this->assertNull($source->findDeclared('notify', 'case'));
	}//end testTheSettingIsOffByDefault()
}//end class
