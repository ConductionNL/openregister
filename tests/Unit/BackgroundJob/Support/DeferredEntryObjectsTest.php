<?php

/**
 * DeferredEntryObjects tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob\Support;

use OCA\OpenRegister\BackgroundJob\Support\DeferredEntryObjects;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DeferredEntryObjectResolverInterface;
use PHPUnit\Framework\TestCase;

/**
 * The entries of a deferred job, each with its current object.
 */
final class DeferredEntryObjectsTest extends TestCase {

	/**
	 * The work runs forwarded, once per entry whose object still exists, and skips a gone one.
	 *
	 * @return void
	 */
	public function testTheWorkRunsForwardedForEachLiveEntry(): void {
		$live = new ObjectEntity();
		$entries = [['uuid' => 'a'], ['uuid' => 'gone'], ['uuid' => 'b']];

		$forwarded = $this->createMock(ActorForwardedRunInterface::class);
		$forwarded->expects($this->once())->method('runForwarded')
			->with('the-argument', 'SomeJob', $this->anything())
			->willReturnCallback(static function (mixed $argument, string $job, callable $work) use ($entries): void {
				$work($entries);
			});
		$resolver = $this->createMock(DeferredEntryObjectResolverInterface::class);
		$resolver->method('resolve')->willReturnCallback(
			static function (array $entry) use ($live): ?ObjectEntity {
				return ($entry['uuid'] === 'gone' ? null : $live);
			}
		);

		$seen = [];
		(new DeferredEntryObjects(forwarded: $forwarded, resolver: $resolver))->each(
			argument: 'the-argument',
			job: 'SomeJob',
			work: static function (array $entry, ObjectEntity $object) use (&$seen, $live): void {
				$seen[] = [$entry['uuid'], $object === $live];
			}
		);

		$this->assertSame([['a', true], ['b', true]], $seen);
	}//end testTheWorkRunsForwardedForEachLiveEntry()
}//end class
