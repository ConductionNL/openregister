<?php

/**
 * A system-owned property is written by the backend only; an API client, admin included, cannot set or change it (#2644, #3596).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-system-owned-property-is-written-only-by-the-backend
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\WriteRuleRefusedException;
use OCA\OpenRegister\Service\Object\ClientWrite;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;

/**
 * The client's own save is checked; a save outside the frame, or a nested one inside it, is a backend write.
 */
final class ObjectServiceSystemOwnedTest extends TestCase {

	/**
	 * An object service over a stored decision with a system-owned `isPublished`.
	 *
	 * @return ObjectService
	 */
	private function service(): ObjectService {
		$schema = new Schema();
		$schema->setProperties(
			[
				'title' => ['type' => 'string'],
				'isPublished' => ['type' => 'boolean', 'x-openregister-system-owned' => true],
				'publishedAt' => ['type' => 'string', 'x-openregister-system-owned' => true],
			]
		);
		$stored = new ObjectEntity();
		$stored->setObject(['title' => 'Besluit', 'isPublished' => false, 'publishedAt' => null]);
		$mapper = $this->createMock(MagicMapper::class);
		$mapper->method('find')->willReturn($stored);

		$reflection = new ReflectionClass(ObjectService::class);
		$service = $reflection->newInstanceWithoutConstructor();
		foreach (['objectMapper' => $mapper, 'logger' => new NullLogger(), 'currentSchema' => $schema] as $name => $value) {
			$reflection->getProperty(name: $name)->setValue(objectOrValue: $service, value: $value);
		}

		return $service;
	}//end service()

	/**
	 * Run the check the way saveObject() does.
	 *
	 * @param ObjectService        $service The service.
	 * @param array<string, mixed> $object  The payload.
	 * @param bool                 $create  Whether it is a create.
	 *
	 * @return void
	 */
	private function enforce(ObjectService $service, array $object, bool $create): void {
		(new ReflectionClass(ObjectService::class))->getMethod(name: 'enforceSystemOwned')
			->invoke($service, $object, ['uuid' => ($create === true) ? null : 'd-1', 'isCreate' => $create]);
	}//end enforce()

	public function testAClientCannotPublishByUpdatingTheField(): void {
		$service = $this->service();

		try {
			(new ClientWrite())->run(save: fn () => $this->enforce(service: $service, object: ['title' => 'Besluit', 'isPublished' => true], create: false));
			$this->fail('The client write was not refused');
		} catch (WriteRuleRefusedException $e) {
			self::assertSame('isPublished', $e->getViolations()[0]['property']);
			self::assertSame(WriteRuleRefusedException::RULE_SYSTEM_OWNED, $e->getViolations()[0]['rule']);
		}
	}//end testAClientCannotPublishByUpdatingTheField()

	public function testAClientCannotSetTheFieldOnCreate(): void {
		$this->expectException(WriteRuleRefusedException::class);
		$this->expectExceptionMessage("'publishedAt' is system-owned");

		$service = $this->service();
		(new ClientWrite())->run(save: fn () => $this->enforce(service: $service, object: ['title' => 'Nieuw', 'publishedAt' => '2026-12-08'], create: true));
	}//end testAClientCannotSetTheFieldOnCreate()

	public function testSendingBackTheStoredValueIsNotAChange(): void {
		$service = $this->service();

		(new ClientWrite())->run(save: fn () => $this->enforce(service: $service, object: ['title' => 'Nieuwe titel', 'isPublished' => false, 'publishedAt' => null], create: false));
		$this->addToAssertionCount(1);
	}//end testSendingBackTheStoredValueIsNotAChange()

	public function testABackendWriteOutsideTheFrameMayWriteIt(): void {
		$this->enforce(service: $this->service(), object: ['isPublished' => true, 'publishedAt' => '2026-12-08'], create: false);
		$this->addToAssertionCount(1);
	}//end testABackendWriteOutsideTheFrameMayWriteIt()

	public function testASaveCausedByTheClientsSaveIsABackendWrite(): void {
		$service = $this->service();

		(new ClientWrite())->run(
			save: function () use ($service): void {
				$this->enforce(service: $service, object: ['title' => 'Besluit'], create: false);
				// A flow fired by that save publishes the decision.
				$this->enforce(service: $service, object: ['title' => 'Besluit', 'isPublished' => true], create: false);
			}
		);
		$this->addToAssertionCount(1);
	}//end testASaveCausedByTheClientsSaveIsABackendWrite()

	public function testTheFrameIsGoneAfterTheSave(): void {
		(new ClientWrite())->run(save: static fn () => null);

		self::assertFalse((new ClientWrite())->claim());
	}//end testTheFrameIsGoneAfterTheSave()
}//end class
