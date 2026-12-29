<?php

/**
 * Unit tests for ListedObjectLookup: the stored object a listed seed was imported as.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Configuration\ListedObjectLookup;
use OCA\OpenRegister\Service\Configuration\ListedSeed;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Locks the search ListedObjectLookup runs and what it answers.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
#[CoversClass(ListedObjectLookup::class)]
#[UsesClass(ListedSeed::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ListedObjectLookupTest extends TestCase
{

	/** @var ObjectOperationsInterface&MockObject The object service double. */
	private ObjectOperationsInterface&MockObject $objectService;

	/** @var LoggerInterface&MockObject The logger double. */
	private LoggerInterface&MockObject $logger;

	/** @var ListedObjectLookup The class under test. */
	private ListedObjectLookup $lookup;

	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(ObjectOperationsInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->lookup = new ListedObjectLookup(objectService: $this->objectService, logger: $this->logger);
	}//end setUp()

	private static function seed(): ListedSeed {
		$register = new Register();
		$register->setId(4);
		$schema = new Schema();
		$schema->setId(5);
		return new ListedSeed(register: $register, schema: $schema, context: ['slug' => 'home', 'appId' => 'myapp', 'user' => null]);
	}//end seed()

	public function testTheSearchIsScopedToRegisterSchemaAndSlugWithoutAccessChecks(): void {
		$this->objectService->expects($this->once())->method('searchObjects')->with(
			['@self' => ['register' => 4, 'schema' => 5, 'slug' => 'home'], '_limit' => 1],
			$this->isFalse(),
			$this->isFalse()
		)->willReturn([]);

		$this->lookup->existingListedObject(seed: self::seed());
	}//end testTheSearchIsScopedToRegisterSchemaAndSlugWithoutAccessChecks()

	public function testTheFirstResultIsTheStoredObject(): void {
		$this->objectService->method('searchObjects')->willReturn([['id' => 'first'], ['id' => 'second']]);

		$this->assertSame(['id' => 'first'], $this->lookup->existingListedObject(seed: self::seed()));
	}//end testTheFirstResultIsTheStoredObject()

	public function testNoResultsOrNoListGiveNullAndSayANewObjectIsCreated(): void {
		$this->objectService->method('searchObjects')->willReturnOnConsecutiveCalls([], 7);
		$messages = [];
		$this->logger->method('debug')->willReturnCallback(
			function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		$this->assertNull($this->lookup->existingListedObject(seed: self::seed()));
		$this->assertNull($this->lookup->existingListedObject(seed: self::seed()));

		$this->assertContains('[ImportHandler] Searching: register=4, schema=5, slug=home', $messages);
		$this->assertContains('[ImportHandler] Found 0 results', $messages);
		$this->assertSame(2, count(array_keys($messages, '[ImportHandler] No existing object found - will create new object', true)));
	}//end testNoResultsOrNoListGiveNullAndSayANewObjectIsCreated()
}//end class
