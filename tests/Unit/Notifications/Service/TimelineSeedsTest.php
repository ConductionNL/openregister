<?php

/**
 * TimelineSeeds: a seeded timeline entry is written once per source, proved and removed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Db\TimelineEntryMapper;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineKindService;
use OCA\OpenRegister\Notifications\Service\TimelineSeeds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimelineSeeds::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class TimelineSeedsTest extends TestCase {

	/** @var array<string, TimelineEntry> */
	private array $rows = [];

	private function seeds(): TimelineSeeds {
		$mapper = $this->createMock(TimelineEntryMapper::class);
		$mapper->method('insert')->willReturnCallback(function (TimelineEntry $entry): TimelineEntry {
			$this->rows[(string) $entry->getUuid()] = $entry;
			return $entry;
		});
		$mapper->method('findForObject')->willReturnCallback(
			fn (string $objectUuid): array => array_values(array_filter($this->rows, static fn (TimelineEntry $row): bool => $row->getObjectUuid() === $objectUuid))
		);
		$mapper->method('findByUuid')->willReturnCallback(fn (string $uuid): ?TimelineEntry => ($this->rows[$uuid] ?? null));
		$mapper->method('delete')->willReturnCallback(function (TimelineEntry $entry): TimelineEntry {
			unset($this->rows[(string) $entry->getUuid()]);
			return $entry;
		});

		$kinds = $this->createMock(TimelineKindService::class);
		$kinds->method('validateFields')->willReturnCallback(static fn (?string $kindSlug, array $fields): array => $fields);

		return new TimelineSeeds(entries: $mapper, kinds: $kinds);
	}

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setRegister('3');
		$object->setSchema('7');
		return $object;
	}

	private function data(): array {
		return ['object' => 'obj-1', 'kind' => 'note', 'message' => 'Called back', 'at' => '2026-12-01T10:00:00+00:00', 'author' => 'alice', 'source' => 'example-set:demo/k1'];
	}

	public function testASeedIsWrittenOnTheObjectWithItsSourceAndMoment(): void {
		$uuid  = $this->seeds()->seed(data: $this->data(), object: $this->object());
		$entry = $this->rows[$uuid];

		$this->assertSame('obj-1', $entry->getObjectUuid());
		$this->assertSame('3', $entry->getRegister());
		$this->assertSame('7', $entry->getSchema());
		$this->assertSame('note', $entry->getKind());
		$this->assertSame('alice', $entry->getAuthor());
		$this->assertSame('internal', $entry->getVisibility());
		$this->assertSame('example-set:demo/k1', $entry->getRawSource());
		$this->assertSame('2026-12-01T10:00:00+00:00', $entry->getCreated()->format(DATE_ATOM));
	}

	public function testASecondSeedWithTheSameSourceFindsTheFirst(): void {
		$seeds = $this->seeds();
		$first = $seeds->seed(data: $this->data(), object: $this->object());

		$this->assertSame($first, $seeds->seed(data: $this->data(), object: $this->object()));
		$this->assertCount(1, $this->rows);
	}

	public function testAnUnseededEntryIsGoneAndUnseedingTwiceIsFine(): void {
		$seeds = $this->seeds();
		$uuid  = $seeds->seed(data: $this->data(), object: $this->object());

		$this->assertTrue($seeds->isSeeded(uuid: $uuid));
		$this->assertTrue($seeds->unseed(uuid: $uuid));
		$this->assertFalse($seeds->isSeeded(uuid: $uuid));
		$this->assertTrue($seeds->unseed(uuid: $uuid));
	}
}
