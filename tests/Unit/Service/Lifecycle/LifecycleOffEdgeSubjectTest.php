<?php

/**
 * LifecycleOffEdgeSubject: reads the object, its schema's lifecycle and the states it declares for an off-edge move.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\LifecycleOffEdgeRefusedException;
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeSubject;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubjects;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeSubject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSubjects::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\LifecycleOffEdgeRefusedException::class)]
class LifecycleOffEdgeSubjectTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private SchemaMapperInterface&MockObject $schemas;

	private LifecycleOffEdgeSubject $subject;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$catalog       = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($this->schemas);
		$this->subject = new LifecycleOffEdgeSubject(new TransitionSubjects($this->objects, $catalog));
	}

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('uuid-1');
		$object->setSchema('6');
		return $object;
	}

	private function schemaWith(array $configuration, array $properties = []): Schema {
		$schema = new Schema();
		$schema->setConfiguration($configuration);
		$schema->setProperties($properties);
		return $schema;
	}

	public function testReadReturnsTheObjectItsAnnotationAndItsProperties(): void {
		$object     = $this->object();
		$annotation = ['initial' => 'open', 'states' => ['open' => [], 'done' => []]];
		$this->objects->method('find')->willReturn($object);
		$this->schemas->method('find')->willReturn($this->schemaWith(['x-openregister-lifecycle' => $annotation], ['status' => ['type' => 'string']]));

		$read = $this->subject->read('uuid-1');

		$this->assertSame($object, $read['object']);
		$this->assertSame($annotation, $read['annotation']);
		$this->assertSame(['status' => ['type' => 'string']], $read['properties']);
	}

	public function testAMissingObjectIsNotFound(): void {
		$this->objects->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(LifecycleSubjectNotFoundException::class);
		$this->expectExceptionMessage('Object "nope" not found.');

		$this->subject->read('nope');
	}

	public function testAnAnswerThatIsNotAnObjectIsNotFound(): void {
		$this->objects->method('find')->willReturn(null);

		$this->expectException(LifecycleSubjectNotFoundException::class);

		$this->subject->read('uuid-1');
	}

	public function testASchemaThatCannotBeResolvedIsRefused(): void {
		$this->objects->method('find')->willReturn($this->object());
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('no schema'));

		try {
			$this->subject->read('uuid-1');
			$this->fail('The move should be refused.');
		} catch (LifecycleOffEdgeRefusedException $refused) {
			$this->assertSame("the object's schema could not be resolved.", $refused->reason());
		}
	}

	public function testASchemaWithoutALifecycleIsRefused(): void {
		$this->objects->method('find')->willReturn($this->object());
		$this->schemas->method('find')->willReturn($this->schemaWith(['other' => true]));

		try {
			$this->subject->read('uuid-1');
			$this->fail('The move should be refused.');
		} catch (LifecycleOffEdgeRefusedException $refused) {
			$this->assertSame("the object's schema declares no lifecycle.", $refused->reason());
		}
	}

	public function testKnownStatesCollectsInitialDeclaredAndTransitionStates(): void {
		$annotation = [
			'initial'     => 'open',
			'states'      => ['review' => []],
			'transitions' => [
				['from' => ['open', 'review'], 'to' => 'done'],
				['from' => 'done', 'to' => ''],
				'not a transition',
			],
		];

		$known = $this->subject->knownStates($annotation, $this->object());

		$this->assertEqualsCanonicalizing(['open', 'review', 'done'], array_keys($known));
	}

	public function testKnownStatesOfAnEmptyAnnotationIsEmpty(): void {
		$this->assertSame([], $this->subject->knownStates([], $this->object()));
	}
}
