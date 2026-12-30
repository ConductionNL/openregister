<?php

/**
 * GeneratedIdentifierListener: reserved values are skipped, and a second identifier draws its own sequence.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Listener\GeneratedIdentifierListener;
use OCA\OpenRegister\Service\Object\ObjectEventGate;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclarationInterface;
use OCA\OpenRegister\Service\SequenceScope;
use OCA\OpenRegister\Service\RunningNumbers;
use OCA\OpenRegister\Service\SequenceService;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * REQ-GID-006: a reserved value or a value matching a reserved pattern is
 * never issued; the counter moves past it. A schema with two identifiers
 * draws each from its own sequence.
 */
#[CoversClass(\OCA\OpenRegister\Listener\GeneratedIdentifierListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\GeneratedIdentifierDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Listener\GeneratedIdentifierFreeze::class)]
#[UsesClass(\OCA\OpenRegister\Service\RunningNumbers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclarationReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectEventGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\SequenceScope::class)]
#[UsesClass(\OCA\OpenRegister\Listener\GeneratedIdentifierIssueRun::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectCreatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\WriteVetoState::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\GeneratedIdentifierIssuer::class)]
final class GeneratedIdentifierReservedTest extends TestCase {

	/**
	 * @var SequenceService&MockObject
	 */
	private $sequences;

	/**
	 * @var SchemaMapper&MockObject
	 */
	private $schemaMapper;

	/**
	 * The listener under test.
	 *
	 * @var GeneratedIdentifierListener
	 */
	private GeneratedIdentifierListener $listener;

	/**
	 * Build the listener over doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->sequences    = $this->createMock(SequenceService::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->listener     = new GeneratedIdentifierListener(new \OCA\OpenRegister\Listener\GeneratedIdentifierIssuer(new \OCA\OpenRegister\Listener\GeneratedIdentifierDeclarations($this->schemaMapper, $this->createMock(LoggerInterface::class)), new RunningNumbers($this->sequences), $this->createMock(LoggerInterface::class)), new ObjectEventGate($this->createMock(IEventDispatcher::class)));
	}//end setUp()

	/**
	 * Answer a schema with these properties.
	 *
	 * @param array<string, mixed> $properties The properties.
	 *
	 * @return void
	 */
	private function schemaWith(array $properties): void {
		$schema = new Schema();
		$schema->setProperties($properties);

		$this->schemaMapper->method('find')->willReturn($schema);
	}//end schemaWith()

	/**
	 * Create an object and return its data after the listener ran.
	 *
	 * @return array{0: array<string, mixed>, 1: ObjectCreatingEvent}
	 */
	private function create(): array {
		$object = new ObjectEntity();
		$object->setSchema('777');
		$object->setObject(['title' => 'A case']);
		$event = new ObjectCreatingEvent($object);
		$this->listener->handle($event);

		return [$object->getObject(), $event];
	}//end create()

	/**
	 * A reserved value and a reserved pattern are skipped; the next value is issued.
	 *
	 * @return void
	 */
	public function testReservedValuesAreSkipped(): void {
		$this->schemaWith(properties: 
			[
				'identifier' => [
					'type' => 'string',
					'x-openregister-generated' => ['sequence' => 'case', 'format' => 'Z-{seq:4}', 'reserved' => ['Z-0002', '/0003$/']],
				],
			]
		);
		$this->sequences->expects($this->exactly(3))->method('reserveNext')->willReturnOnConsecutiveCalls(2, 3, 4);

		[$data] = $this->create();

		$this->assertSame('Z-0004', $data['identifier']);
		$this->assertSame('A case', $data['title']);
	}//end testReservedValuesAreSkipped()

	/**
	 * A pattern that reserves everything refuses the create after the skip limit, naming the sequence.
	 *
	 * @return void
	 */
	public function testAPatternReservingEverythingRefusesTheCreate(): void {
		$this->schemaWith(properties: 
			['identifier' => ['type' => 'string', 'x-openregister-generated' => ['sequence' => 'case', 'format' => 'Z-{seq}', 'reserved' => ['/^Z-/']]]]
		);
		$taken = 0;
		$this->sequences->method('reserveNext')->willReturnCallback(
			static function () use (&$taken): int {
				return ++$taken;
			}
		);

		[$data, $event] = $this->create();

		$this->assertSame(GeneratedIdentifierDeclarationInterface::MAX_RESERVED_SKIPS + 1, $taken);
		$this->assertArrayNotHasKey('identifier', $data);
		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame('generated-identifier-unavailable', $event->getErrors()['code'] ?? null);
		$this->assertSame('case', $event->getErrors()['sequence'] ?? null);
	}//end testAPatternReservingEverythingRefusesTheCreate()

	/**
	 * Two identifiers on one schema each draw from their own named sequence.
	 *
	 * @return void
	 */
	public function testASecondIdentifierDrawsItsOwnSequence(): void {
		$this->schemaWith(properties: 
			[
				'identifier' => ['type' => 'string', 'x-openregister-generated' => ['sequence' => 'case', 'format' => 'Z-{seq:3}']],
				'letterNumber' => ['type' => 'string', 'x-openregister-generated' => ['sequence' => 'letter', 'format' => 'B/{seq}']],
			]
		);
		$keys = [];
		$this->sequences->method('reserveNext')->willReturnCallback(
			static function (SequenceScope $scope) use (&$keys): int {
				$keys[] = $scope->toArray()['scopeKey'];
				return count($keys) * 10;
			}
		);

		[$data] = $this->create();

		$this->assertSame(['gen:case|', 'gen:letter|'], $keys);
		$this->assertSame('Z-010', $data['identifier']);
		$this->assertSame('B/20', $data['letterNumber']);
	}//end testASecondIdentifierDrawsItsOwnSequence()
}//end class
