<?php

/**
 * GeneratedIdentifierListener: a random sequence issues codes under the counter's lock.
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
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-sequence-may-be-random-rather-than-counted-req-gid-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Listener\GeneratedIdentifierListener;
use OCA\OpenRegister\Service\Object\ObjectEventGate;
use OCA\OpenRegister\Service\Schemas\RandomSequenceCode;
use OCA\OpenRegister\Service\RunningNumbers;
use OCA\OpenRegister\Service\SequenceService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * REQ-GID-004: a random sequence draws its number from the same counter and
 * shows it as a code keyed by the instance secret and the sequence name.
 */
#[CoversClass(\OCA\OpenRegister\Listener\GeneratedIdentifierListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\GeneratedIdentifierDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Listener\GeneratedIdentifierFreeze::class)]
#[UsesClass(\OCA\OpenRegister\Service\RunningNumbers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclarationReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\RandomSequenceCode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectEventGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\SequenceScope::class)]
#[UsesClass(\OCA\OpenRegister\Listener\GeneratedIdentifierIssueRun::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectCreatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\WriteVetoState::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\GeneratedIdentifierIssuer::class)]
final class GeneratedIdentifierRandomTest extends TestCase {

	/**
	 * @var SequenceService&MockObject
	 */
	private $sequences;

	/**
	 * @var SchemaMapper&MockObject
	 */
	private $schemaMapper;

	/**
	 * Build the listener over doubles, with this instance secret.
	 *
	 * @param string $secret The instance secret.
	 *
	 * @return GeneratedIdentifierListener
	 */
	private function listener(string $secret): GeneratedIdentifierListener {
		$this->sequences    = $this->createMock(SequenceService::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->with('secret', '')->willReturn($secret);

		$schema = new Schema();
		$schema->setProperties(
			[
				'identifier' => [
					'type' => 'string',
					'x-openregister-generated' => ['sequence' => 'case', 'format' => 'Z-{seq}', 'kind' => 'random', 'length' => 8, 'alphabet' => '0123456789'],
				],
			]
		);

		$this->schemaMapper->method('find')->willReturn($schema);

		return new GeneratedIdentifierListener(new \OCA\OpenRegister\Listener\GeneratedIdentifierIssuer(new \OCA\OpenRegister\Listener\GeneratedIdentifierDeclarations($this->schemaMapper, $this->createMock(LoggerInterface::class)), new RunningNumbers($this->sequences), $this->createMock(LoggerInterface::class), $config), new ObjectEventGate($this->createMock(IEventDispatcher::class)));
	}//end listener()

	/**
	 * Create an object.
	 *
	 * @param GeneratedIdentifierListener $listener The listener.
	 *
	 * @return array{0: array<string, mixed>, 1: ObjectCreatingEvent}
	 */
	private function create(GeneratedIdentifierListener $listener): array {
		$object = new ObjectEntity();
		$object->setSchema('777');
		$object->setObject(['title' => 'A case']);
		$event = new ObjectCreatingEvent($object);
		$listener->handle($event);

		return [$object->getObject(), $event];
	}//end create()

	/**
	 * Each create takes the next counter value and shows it as its keyed code.
	 *
	 * @return void
	 */
	public function testEachCreateGetsTheCodeOfTheNextNumber(): void {
		$listener = $this->listener(secret: 'instance-secret');
		$this->sequences->expects($this->exactly(3))->method('reserveNext')->willReturnOnConsecutiveCalls(1, 2, 3);
		$key = hash_hmac('sha256', 'openregister-generated-identifier:case', 'instance-secret');
		$code = new RandomSequenceCode(alphabet: '0123456789', length: 8, key: $key);

		$issued = [];
		for ($i = 0; $i < 3; $i++) {
			[$data] = $this->create(listener: $listener);
			$issued[] = $data['identifier'];
		}

		$this->assertSame(['Z-'.$code->encode(number: 1), 'Z-'.$code->encode(number: 2), 'Z-'.$code->encode(number: 3)], $issued);
		$this->assertCount(3, array_unique($issued));
	}//end testEachCreateGetsTheCodeOfTheNextNumber()

	/**
	 * Two workers creating at once, interleaved on one counter, never share a code.
	 *
	 * The counter hands each reservation out once under its lock; the code is
	 * a permutation of that number, so interleaving the workers cannot repeat
	 * one. The workers here take turns out of order on a shared counter.
	 *
	 * @return void
	 */
	public function testInterleavedWorkersOnOneCounterNeverShareACode(): void {
		$first  = $this->listener(secret: 'instance-secret');
		$firstCounter = $this->sequences;
		$second = $this->listener(secret: 'instance-secret');
		$counter = 0;
		$reserve = static function () use (&$counter): int {
			return ++$counter;
		};
		$firstCounter->method('reserveNext')->willReturnCallback($reserve);
		$this->sequences->method('reserveNext')->willReturnCallback($reserve);

		$issued = [];
		for ($i = 0; $i < 300; $i++) {
			$worker = (($i * 7) % 3 === 0) ? $second : $first;
			[$data] = $this->create(listener: $worker);
			$issued[] = $data['identifier'];
		}

		$this->assertSame(300, $counter);
		$this->assertCount(300, array_unique($issued));
		foreach ($issued as $value) {
			$this->assertMatchesRegularExpression('/^Z-[0-9]{8}$/', $value);
		}
	}//end testInterleavedWorkersOnOneCounterNeverShareACode()

	/**
	 * Without an instance secret no random code is issued and the create is refused.
	 *
	 * @return void
	 */
	public function testWithoutASecretTheCreateIsRefused(): void {
		$listener = $this->listener(secret: '');
		$this->sequences->method('reserveNext')->willReturn(1);

		[$data, $event] = $this->create(listener: $listener);

		$this->assertArrayNotHasKey('identifier', $data);
		$this->assertSame('generated-identifier-unavailable', $event->getErrors()['code'] ?? null);
	}//end testWithoutASecretTheCreateIsRefused()
}//end class
