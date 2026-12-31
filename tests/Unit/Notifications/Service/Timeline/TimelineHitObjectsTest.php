<?php

/**
 * TimelineHitObjects: a hit's object read as the caller, once per request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineHitObjects;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(TimelineHitObjects::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(ObjectFindOptions::class)]
final class TimelineHitObjectsTest extends TestCase {

	/**
	 * A readable object is read once with RBAC and multitenancy on, and the second ask
	 * answers from memory.
	 *
	 * @return void
	 */
	public function testAReadableObjectIsReadOnceAsTheCaller(): void {
		$object = new ObjectEntity();
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())
			->method('find')
			->with(
				$this->identicalTo('obj-1'),
				$this->callback(static fn (ObjectFindOptions $options): bool => ($options->render === false && $options->audit === false)),
				$this->identicalTo(true),
				$this->identicalTo(true)
			)
			->willReturn($object);

		$hits = new TimelineHitObjects($objects, $this->createMock(LoggerInterface::class));

		$this->assertSame($object, $hits->objectFor('obj-1'));
		$this->assertSame($object, $hits->objectFor('obj-1'));
	}//end testAReadableObjectIsReadOnceAsTheCaller()

	/**
	 * A read that throws is a refusal: it is logged once, answered with null, and
	 * remembered so the object is not read again.
	 *
	 * @return void
	 */
	public function testARefusedReadIsRememberedAndLogged(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('find')->willThrowException(new RuntimeException('forbidden'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('debug')
			->with('[TimelineEntrySearchService] Entry hit on object obj-2 dropped; the searcher may not read it');

		$hits = new TimelineHitObjects($objects, $logger);

		$this->assertNull($hits->objectFor('obj-2'));
		$this->assertNull($hits->objectFor('obj-2'));
	}//end testARefusedReadIsRememberedAndLogged()

	/**
	 * A hit that names no object resolves to nothing without a read.
	 *
	 * @return void
	 */
	public function testAnEmptyUuidIsNotRead(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('find');

		$this->assertNull((new TimelineHitObjects($objects, $this->createMock(LoggerInterface::class)))->objectFor(''));
	}//end testAnEmptyUuidIsNotRead()
}//end class
