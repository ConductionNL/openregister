<?php

/**
 * Tail tests for ExampleSetTimelineEntries::lost().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\ExampleSet;

use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Db\TimelineEntryMapper;
use OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineKindService;
use OCA\OpenRegister\Notifications\Service\TimelineSeeds;
use OCA\OpenRegister\Kernel\Contracts\Notifications\TimelineSeedInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * A written entry is lost when it cannot be found, or cannot be looked for.
 */
#[CoversClass(ExampleSetTimelineEntries::class)]
#[UsesClass(TimelineEntry::class)]
#[UsesClass(TimelineSeeds::class)]
final class ExampleSetTimelineEntriesTailTest extends TestCase {

	/**
	 * An entry the mapper still finds is not lost; one it does not find is.
	 *
	 * @return void
	 */
	public function testAnEntryIsLostOnlyWhenTheMapperCannotFindIt(): void {
		$mapper = $this->createMock(TimelineEntryMapper::class);
		$mapper->method('findByUuid')->willReturnCallback(
			static fn (string $uuid): ?TimelineEntry => ($uuid === 'kept' ? new TimelineEntry() : null)
		);
		$container = $this->createMock(ContainerInterface::class);
		$kinds = $this->createMock(TimelineKindService::class);
		$container->method('get')->with(TimelineSeedInterface::class)->willReturn(new TimelineSeeds(entries: $mapper, kinds: $kinds));
		$entries = new ExampleSetTimelineEntries($container);

		$this->assertFalse($entries->lost(['uuid' => 'kept']));
		$this->assertTrue($entries->lost(['uuid' => 'gone']));
	}//end testAnEntryIsLostOnlyWhenTheMapperCannotFindIt()

	/**
	 * A lookup that throws counts the entry as lost.
	 *
	 * @return void
	 */
	public function testAFailedLookupCountsAsLost(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no mapper'));

		$this->assertTrue((new ExampleSetTimelineEntries($container))->lost(['uuid' => 'any']));
	}//end testAFailedLookupCountsAsLost()
}//end class
