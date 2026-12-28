<?php

/**
 * LifecycleEdgeResolver: the inputs that never reach the store, and the pin's shapes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeList;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeList::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class LifecycleEdgeResolverCoverageTest extends TestCase {

	/** @var ObjectOperationsInterface&MockObject */
	private ObjectOperationsInterface $store;

	private LifecycleEdgeResolver $resolver;

	protected function setUp(): void {
		$this->store = $this->createMock(ObjectOperationsInterface::class);
		$container   = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->store);
		$this->resolver = new LifecycleEdgeResolver(container: $container, list: new LifecycleEdgeList(), logger: $this->createMock(LoggerInterface::class));
	}//end setUp()

	private function entity(array $data, string $uuid='u'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setRegister('5');
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * Without a definition schema nothing is read, whether matched or pinned.
	 *
	 * @return void
	 */
	public function testWithoutASchemaNothingIsReadAndNoDefinitionIsFound(): void {
		$this->store->expects($this->never())->method('findAll');

		$matched = $this->resolver->transitionsFor(object: $this->entity(['caseType' => 'ct-1']), edges: ['match' => ['caseType' => 'caseType']]);
		$pinned  = $this->resolver->transitionsFor(object: $this->entity(['template' => 'tpl-1']), edges: ['pin' => 'template']);

		$this->assertSame(['transitions' => [], 'refusal' => LifecycleEdgeResolver::NO_DEFINITION], $matched);
		$this->assertSame(['transitions' => [], 'refusal' => LifecycleEdgeResolver::NO_DEFINITION], $pinned);
	}//end testWithoutASchemaNothingIsReadAndNoDefinitionIsFound()

	/**
	 * A match value that is not scalar is matched as empty.
	 *
	 * @return void
	 */
	public function testANonScalarMatchValueIsMatchedAsEmpty(): void {
		$this->store->expects($this->once())->method('findAll')
			->with(['filters' => ['schema' => 'tpl', 'register' => '5']], false, false)
			->willReturn([$this->entity(['caseType' => ['nested'], 'transitions' => [['id' => 'go', 'from' => 'a', 'to' => 'b']]], 'tpl-1')]);

		$result = $this->resolver->transitionsFor(
			object: $this->entity(['caseType' => ['id' => 'ct-1']]),
			edges: ['schema' => 'tpl', 'match' => ['caseType' => 'caseType']]
		);

		$this->assertSame(LifecycleEdgeResolver::NO_DEFINITION, $result['refusal'], 'the empty wanted value does not hold for a definition that sets it');
	}//end testANonScalarMatchValueIsMatchedAsEmpty()

	/**
	 * A pin given as an embedded object is read by its uuid; a pin that is neither text nor a number pins nothing.
	 *
	 * @return void
	 */
	public function testAPinIsReadFromAnEmbeddedObjectAndIgnoredWhenNotAnId(): void {
		$this->store->expects($this->once())->method('findAll')
			->with(['filters' => ['schema' => 'tpl', 'register' => '5'], 'ids' => ['tpl-9']], false, false)
			->willReturn([$this->entity(['transitions' => [['id' => 'go', 'from' => 'a', 'to' => 'b']]], 'tpl-9')]);

		$pinned = $this->resolver->transitionsFor(
			object: $this->entity(['template' => ['uuid' => 'tpl-9']]),
			edges: ['schema' => 'tpl', 'pin' => 'template', 'list' => 'transitions']
		);
		$this->assertNull($pinned['refusal']);
		$this->assertSame(['go'], array_keys($pinned['transitions']));

		$notAnId = $this->resolver->transitionsFor(
			object: $this->entity(['template' => 1.5]),
			edges: ['schema' => 'tpl', 'pin' => 'template', 'list' => 'transitions']
		);
		$this->assertSame(LifecycleEdgeResolver::NO_DEFINITION, $notAnId['refusal'], 'no pin and no match reads nothing');
	}//end testAPinIsReadFromAnEmbeddedObjectAndIgnoredWhenNotAnId()
}//end class
