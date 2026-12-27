<?php

/**
 * Unit tests for NoteAudienceCheck.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Notifications\Controller\Support\NoteAudienceCheck;
use OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use PHPUnit\Framework\TestCase;

/**
 * A note that names no groups needs no audience; one that names groups is
 * refused on an instance that cannot restrict.
 */
class NoteAudienceCheckTest extends TestCase {
	private function check(?TimelineAudience $audience): NoteAudienceCheck {
		$services = new NotesControllerServices(
			noteService: $this->createMock(NoteServiceInterface::class),
			objectService: $this->createMock(ObjectOperationsInterface::class),
			visibility: $this->createMock(TimelineVisibilityService::class),
			timeline: $this->createMock(TimelineWriteService::class),
			audience: $audience,
		);

		return new NoteAudienceCheck(services: $services, visibility: null);
	}

	public function testNoNamedGroupsNeedsNoAudience(): void {
		$audience = $this->createMock(TimelineAudience::class);
		$audience->expects($this->never())->method('canRestrict');

		foreach ([[], ['audienceGroups' => null], ['audienceGroups' => []], ['audienceGroups' => '']] as $data) {
			$this->assertSame(['groups' => [], 'refusal' => null], $this->check(audience: $audience)->of(data: $data), json_encode($data));
		}
	}

	public function testNamedGroupsAreRefusedWithoutAnAudience(): void {
		$result = $this->check(audience: null)->of(data: ['audienceGroups' => ['team']]);

		$this->assertSame([], $result['groups']);
		$this->assertSame(400, $result['refusal']->getStatus());
		$this->assertSame(['error' => 'This instance cannot restrict a note to groups'], $result['refusal']->getData());
	}

	public function testNamedGroupsAreRefusedWhenTheInstanceCannotRestrict(): void {
		$audience = $this->createMock(TimelineAudience::class);
		$audience->method('canRestrict')->willReturn(false);

		$result = $this->check(audience: $audience)->of(data: ['audienceGroups' => '0']);

		$this->assertSame(400, $result['refusal']->getStatus());
	}
}
