<?php

/**
 * Behaviour tests for LocalStoreRegistry's refusal and fallback branches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Service;

use OCA\OpenRegister\AppHost\Service\GenericStoreService;
use OCA\OpenRegister\AppHost\Service\LocalStoreRegistry;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Unusable object service, non-array search answers, failed writes.
 */
class LocalStoreRegistryBehaviourTest extends TestCase {

	/**
	 * A container that answers each get() with the next of the given values.
	 *
	 * @param mixed ...$answers What get() returns, in order.
	 *
	 * @return ContainerInterface
	 */
	private function container(mixed ...$answers): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->exactly(count($answers)))
			->method('get')
			->with(ObjectOperationsInterface::class)
			->willReturnOnConsecutiveCalls(...$answers);
		return $container;
	}//end container()

	/**
	 * A container entry that is not an object service reads as unreachable.
	 *
	 * @return void
	 */
	public function testAReadWithoutAnObjectServiceIsUnreachable(): void {
		$registry = new LocalStoreRegistry($this->container(new stdClass()), $this->createMock(LoggerInterface::class));

		$this->assertSame(
			['outcome' => GenericStoreService::OUTCOME_UNREACHABLE, 'results' => []],
			$registry->read(new RegisterSchemaRef(register: 'store', schema: 'item'), ['_limit' => 10])
		);
	}//end testAReadWithoutAnObjectServiceIsUnreachable()

	/**
	 * A search that throws reads as unreachable and is logged; the container entry that is not
	 * an object service (the test above) is not logged.
	 *
	 * @return void
	 */
	public function testASearchThatThrowsIsUnreachableAndLogged(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('searchObjectsBySlug')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('AppHost store: local registry read failed: down');

		$registry = new LocalStoreRegistry($this->container($objects), $logger);

		$this->assertSame(
			['outcome' => GenericStoreService::OUTCOME_UNREACHABLE, 'results' => []],
			$registry->read(new RegisterSchemaRef(register: 'store', schema: 'item'), ['_limit' => 10])
		);
	}//end testASearchThatThrowsIsUnreachableAndLogged()

	/**
	 * A count (int) answer from the search is not a list of items: ok, but empty.
	 *
	 * @return void
	 */
	public function testANonArraySearchAnswerReadsAsEmpty(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('searchObjectsBySlug')->willReturn(7);

		$registry = new LocalStoreRegistry($this->container($objects), $this->createMock(LoggerInterface::class));

		$this->assertSame(
			['outcome' => GenericStoreService::OUTCOME_OK, 'results' => []],
			$registry->read(new RegisterSchemaRef(register: 'store', schema: 'item'), ['_limit' => 10])
		);
	}//end testANonArraySearchAnswerReadsAsEmpty()

	/**
	 * Paired control: an array answer is returned as rows.
	 *
	 * @return void
	 */
	public function testAnArraySearchAnswerIsReturned(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('searchObjectsBySlug')->willReturn([['slug' => 'a']]);

		$registry = new LocalStoreRegistry($this->container($objects), $this->createMock(LoggerInterface::class));

		$this->assertSame(
			['outcome' => GenericStoreService::OUTCOME_OK, 'results' => [['slug' => 'a']]],
			$registry->read(new RegisterSchemaRef(register: 'store', schema: 'item'), ['_limit' => 10])
		);
	}//end testAnArraySearchAnswerIsReturned()

	/**
	 * A write whose lookup read is unreachable stops there: it answers the
	 * read's outcome and never resolves the service a second time to save.
	 *
	 * @return void
	 */
	/**
	 * Entities are serialised, other items dropped, and only rows with the requested slug are kept.
	 *
	 * @return void
	 */
	public function testAReadSerialisesEntitiesDropsOtherItemsAndKeepsTheRequestedSlug(): void {
		$entity = new class implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['slug' => 'b', 'from' => 'entity'];
			}
		};
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->exactly(2))->method('searchObjectsBySlug')->willReturn([['slug' => 'a'], $entity, 'not a row', ['slug' => 'b']]);

		$registry = new LocalStoreRegistry($this->container($objects, $objects), $this->createMock(LoggerInterface::class));
		$store    = new RegisterSchemaRef(register: 'store', schema: 'item');

		$this->assertSame(
			['outcome' => GenericStoreService::OUTCOME_OK, 'results' => [['slug' => 'a'], ['slug' => 'b', 'from' => 'entity'], ['slug' => 'b']]],
			$registry->read($store, ['_limit' => 10])
		);
		$this->assertSame(
			['outcome' => GenericStoreService::OUTCOME_OK, 'results' => [['slug' => 'b', 'from' => 'entity']]],
			$registry->read($store, ['_limit' => 1, 'slug' => 'b'])
		);
	}//end testAReadSerialisesEntitiesDropsOtherItemsAndKeepsTheRequestedSlug()

	public function testAWriteWhoseLookupFailsAnswersTheLookupOutcome(): void {
		$registry = new LocalStoreRegistry($this->container(new stdClass()), $this->createMock(LoggerInterface::class));

		$this->assertSame(
			['outcome' => GenericStoreService::OUTCOME_UNREACHABLE, 'slug' => ''],
			$registry->write(new RegisterSchemaRef(register: 'store', schema: 'item'), ['slug' => 'demo'])
		);
	}//end testAWriteWhoseLookupFailsAnswersTheLookupOutcome()

	/**
	 * A write whose second container lookup is not an object service is
	 * unreachable, and nothing is saved.
	 *
	 * @return void
	 */
	public function testAWriteWhoseServiceVanishesIsUnreachable(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn([]);
		$objects->expects($this->never())->method('saveObject');

		$registry = new LocalStoreRegistry(
			$this->container($objects, new stdClass()),
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame(
			['outcome' => GenericStoreService::OUTCOME_UNREACHABLE, 'slug' => ''],
			$registry->write(new RegisterSchemaRef(register: 'store', schema: 'item'), ['slug' => 'demo'])
		);
	}//end testAWriteWhoseServiceVanishesIsUnreachable()

	/**
	 * A save that throws is logged and answered unreachable, never ok.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsUnreachable(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn([['slug' => 'demo', 'id' => 'uuid-1']]);
		$objects->expects($this->once())
			->method('saveObject')
			->with(['slug' => 'demo'], $this->callback(static fn (ObjectSaveOptions $options): bool => $options->extend == [] && $options->target->register == 'store' && $options->target->schema == 'item' && $options->uuid == 'uuid-1'))
			->willThrowException(new RuntimeException('disk full'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('disk full'));

		$registry = new LocalStoreRegistry($this->container($objects, $objects), $logger);

		$this->assertSame(
			['outcome' => GenericStoreService::OUTCOME_UNREACHABLE, 'slug' => ''],
			$registry->write(new RegisterSchemaRef(register: 'store', schema: 'item'), ['slug' => 'demo'])
		);
	}//end testAFailedSaveIsUnreachable()

	/**
	 * Paired control: a save that succeeds answers ok with the slug.
	 *
	 * @return void
	 */
	public function testASucceedingSaveIsOk(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn([]);
		$objects->expects($this->once())
			->method('saveObject')
			->with(['slug' => 'demo'], $this->callback(static fn (ObjectSaveOptions $options): bool => $options->extend == [] && $options->target->register == 'store' && $options->target->schema == 'item' && $options->uuid === null));

		$registry = new LocalStoreRegistry($this->container($objects, $objects), $this->createMock(LoggerInterface::class));

		$this->assertSame(
			['outcome' => GenericStoreService::OUTCOME_OK, 'slug' => 'demo'],
			$registry->write(new RegisterSchemaRef(register: 'store', schema: 'item'), ['slug' => 'demo'])
		);
	}//end testASucceedingSaveIsOk()

	/**
	 * The object that already carries the slug is updated by its id; a stored row that is not an object is no match and a new one is created.
	 *
	 * @return void
	 */
	public function testAWriteUpdatesTheObjectCarryingTheSlugAndIgnoresARowThatIsNotAnObject(): void {
		$uuids = [];
		foreach ([[['id' => 'item-7', 'slug' => 'demo']], ['not-an-object']] as $found) {
			$objects = $this->createMock(ObjectServiceInterface::class);
			$objects->method('searchObjectsBySlug')->willReturn($found);
			$objects->expects($this->once())->method('saveObject')->with(
				['slug' => 'demo'],
				$this->callback(
					static function (ObjectSaveOptions $options) use (&$uuids): bool {
						$uuids[] = $options->uuid;
						return true;
					}
				)
			);

			$registry = new LocalStoreRegistry($this->container($objects, $objects), $this->createMock(LoggerInterface::class));
			$this->assertSame(
				GenericStoreService::OUTCOME_OK,
				$registry->write(new RegisterSchemaRef(register: 'store', schema: 'item'), ['slug' => 'demo'])['outcome']
			);
		}

		$this->assertSame(['item-7', null], $uuids);
	}//end testAWriteUpdatesTheObjectCarryingTheSlugAndIgnoresARowThatIsNotAnObject()
}//end class
