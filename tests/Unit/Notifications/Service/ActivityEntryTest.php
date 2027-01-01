<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Notifications\Service\ActivityEntry;
use OCA\OpenRegister\Notifications\Service\ActivitySubject;
use OCP\Activity\IEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An activity entry names its subject and type and fills a new activity event.
 */
#[CoversClass(ActivityEntry::class)]
#[UsesClass(ActivitySubject::class)]
class ActivityEntryTest extends TestCase {

	private function entry(string $link = ''): ActivityEntry {
		return new ActivityEntry(
			about: new ActivitySubject(kind: 'object', id: '42', title: 'Contract', owner: null),
			action: 'updated',
			parameters: ['title' => 'Contract'],
			link: $link,
		);
	}

	public function testTheSubjectIsTheKindAndTheAction(): void {
		$this->assertSame('object_updated', $this->entry()->subject());
	}

	public function testTheTypeIsThePluralOfTheKindUnderTheApp(): void {
		$this->assertSame('openregister_objects', $this->entry()->type());
	}

	public function testFillDescribesTheEventWithoutALink(): void {
		$event = $this->createMock(IEvent::class);
		$event->expects($this->once())->method('setApp')->with('openregister')->willReturnSelf();
		$event->expects($this->once())->method('setType')->with('openregister_objects')->willReturnSelf();
		$event->expects($this->once())->method('setAuthor')->with('alice')->willReturnSelf();
		$event->expects($this->once())->method('setTimestamp')->with($this->callback(static fn (mixed $timestamp): bool => is_int($timestamp)))->willReturnSelf();
		$event->expects($this->once())->method('setSubject')->with('object_updated', ['title' => 'Contract'])->willReturnSelf();
		$event->expects($this->once())->method('setObject')->with('object', 42, 'Contract')->willReturnSelf();
		$event->expects($this->never())->method('setLink');

		$this->assertSame($event, $this->entry()->fill($event, 'alice'));
	}

	public function testFillAddsTheLinkWhenThereIsOne(): void {
		$event = $this->createMock(IEvent::class);
		$event->method('setApp')->willReturnSelf();
		$event->method('setType')->willReturnSelf();
		$event->method('setAuthor')->willReturnSelf();
		$event->method('setTimestamp')->willReturnSelf();
		$event->method('setSubject')->willReturnSelf();
		$event->method('setObject')->willReturnSelf();
		$event->expects($this->once())->method('setLink')->with('/apps/openregister/objects/42');

		$this->entry('/apps/openregister/objects/42')->fill($event, '');
	}
}
