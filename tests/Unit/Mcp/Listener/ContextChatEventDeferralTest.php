<?php

/**
 * Tests for deferring Context Chat work to its job.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Listener;

use OCA\OpenRegister\BackgroundJob\IntegrationsJobHandlesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DeferredEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface;
use OCA\OpenRegister\Mcp\Listener\ContextChatEventDeferral;
use OCA\OpenRegister\Service\Deferral\DeferralOptions;
use PHPUnit\Framework\TestCase;

/**
 * No deferral wired means inline; a wired one gets the uuid and schema id, coalesced on the uuid.
 */
final class ContextChatEventDeferralTest extends TestCase {

	/**
	 * Without a deferral the work runs inline.
	 *
	 * @return void
	 */
	public function testNoDeferralIsInline(): void {
		$this->assertFalse((new ContextChatEventDeferral(deferral: null))->enabled());
	}//end testNoDeferralIsInline()

	/**
	 * A wired deferral reports its own switch and receives the entry.
	 *
	 * @return void
	 */
	public function testDefersTheEntryCoalescedOnUuid(): void {
		$deferral = $this->createMock(ListenerDeferralInterface::class);
		$deferral->method('isDeferralEnabled')->willReturn(true);
		$deferral->expects($this->once())->method('deferEntry')->with(
			$this->callback(
				fn (DeferredEntry $entry): bool => $entry->jobClass === IntegrationsJobHandlesInterface::CONTEXT_CHAT_SUBMISSION
					&& $entry->entry === ['uuid' => 'u-1', 'schemaId' => '7']
			),
			$this->callback(fn (DeferralOptions $options): bool => $options->dedupeKey === 'u-1')
		);
		$subject = new ContextChatEventDeferral(deferral: $deferral);

		$this->assertTrue($subject->enabled());
		$subject->defer(uuid: 'u-1', schemaId: '7');
	}//end testDefersTheEntryCoalescedOnUuid()
}//end class
