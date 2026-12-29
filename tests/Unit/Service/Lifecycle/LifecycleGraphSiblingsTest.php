<?php

/**
 * Unit tests for LifecycleGraphSiblings.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphSiblings;
use PHPUnit\Framework\TestCase;

/**
 * The sibling objects that are a graph-mode lifecycle's states.
 */
class LifecycleGraphSiblingsTest extends TestCase {

	/**
	 * A complete graph: sibling schema, parent field, order field and the field the parent is read from.
	 *
	 * @var array<string, string>
	 */
	private const GRAPH = ['schema' => 'step', 'parentField' => 'case', 'orderField' => 'pos', 'parentFrom' => 'case'];

	/**
	 * Every findAll config asked for.
	 *
	 * @var array<int, array>
	 */
	private array $reads = [];

	/**
	 * Siblings read from an object store that answers $rows.
	 *
	 * @param array $rows What findAll answers.
	 *
	 * @return LifecycleGraphSiblings The reader.
	 */
	private function siblings(array $rows): LifecycleGraphSiblings {
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($rows): array {
				$this->reads[] = $config;
				return $rows;
			}
		);

		return new LifecycleGraphSiblings(objectService: $objects);
	}//end siblings()

	/**
	 * An object with a uuid and data.
	 *
	 * @param string|null $uuid The uuid.
	 * @param array       $data The data.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function object(?string $uuid, array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($data);

		return $object;
	}//end object()

	/**
	 * The siblings are read under the object's parent and come back in order, uuid breaking a tie.
	 *
	 * @return void
	 */
	public function testSiblingsComeInOrderUnderTheParent(): void {
		$reader = $this->siblings(
			rows: [
				self::object(uuid: 'c', data: ['pos' => 2]),
				'text-row',
				self::object(uuid: 'b', data: ['pos' => 1]),
				self::object(uuid: 'a', data: ['pos' => 2]),
			]
		);

		$siblings = $reader->graphSiblings(object: self::object(uuid: 'x', data: ['case' => 'p-1']), graph: self::GRAPH);

		$this->assertSame(expected: ['b', 'a', 'c'], actual: array_map(static fn (ObjectEntity $o): ?string => $o->getUuid(), $siblings));
		$this->assertSame(expected: [['filters' => ['schema' => 'step', 'case' => 'p-1'], 'sort' => ['pos' => 'ASC']]], actual: $this->reads);
	}//end testSiblingsComeInOrderUnderTheParent()

	/**
	 * Without a parent value, or with an incomplete graph, nothing is read.
	 *
	 * @return void
	 */
	public function testNoParentOrIncompleteGraphReadsNothing(): void {
		$reader = $this->siblings(rows: [self::object(uuid: 'b', data: ['pos' => 1])]);

		$this->assertSame(expected: [], actual: $reader->graphSiblings(object: self::object(uuid: 'x', data: []), graph: self::GRAPH));
		$noParentField = ['schema' => 'step', 'orderField' => 'pos', 'parentFrom' => 'case'];
		$child         = self::object(uuid: 'x', data: ['case' => 'p-1']);
		$this->assertSame(expected: [], actual: $reader->fetchOrderedSiblings(graph: $noParentField, object: $child));
		$this->assertSame(expected: [], actual: $this->reads);
	}//end testNoParentOrIncompleteGraphReadsNothing()
}//end class
