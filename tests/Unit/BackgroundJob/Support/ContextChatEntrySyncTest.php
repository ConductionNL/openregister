<?php

/**
 * ContextChatEntrySync tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-deferred-entries-must-carry-every-value-that-cannot-be-re-fetched-at-job-time
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob\Support;

use OCA\OpenRegister\BackgroundJob\Support\ContextChatEntrySync;
use OCA\OpenRegister\ContextChat\Listener\ContextChatSubmissionListenerInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Deferral\DeferredEntryObjectResolverInterface;
use PHPUnit\Framework\TestCase;

/**
 * One deferred entry brought in line with Context Chat.
 */
final class ContextChatEntrySyncTest extends TestCase {

	/**
	 * A live object is submitted as it is now, and nothing is removed.
	 *
	 * @return void
	 */
	public function testALiveObjectIsSubmitted(): void {
		$live = new ObjectEntity();
		$resolver = $this->createMock(DeferredEntryObjectResolverInterface::class);
		$resolver->expects($this->once())->method('resolve')->with(['uuid' => 'a'])->willReturn($live);
		$submission = $this->createMock(ContextChatSubmissionListenerInterface::class);
		$submission->expects($this->once())->method('submitIfEligible')->with($live)->willReturn(true);
		$submission->expects($this->never())->method('remove');

		(new ContextChatEntrySync(resolver: $resolver, submission: $submission))->sync(entry: ['uuid' => 'a', 'schemaId' => '5'], uuid: 'a');
	}//end testALiveObjectIsSubmitted()

	/**
	 * A gone object is removed by its uuid and the schema the entry carried.
	 *
	 * @return void
	 */
	public function testAGoneObjectIsRemovedByUuidAndSchema(): void {
		$resolver = $this->createMock(DeferredEntryObjectResolverInterface::class);
		$resolver->method('resolve')->willReturn(null);
		$submission = $this->createMock(ContextChatSubmissionListenerInterface::class);
		$submission->expects($this->never())->method('submitIfEligible');
		$submission->expects($this->once())->method('remove')->with(
			$this->callback(static fn (ObjectEntity $gone): bool => $gone->getUuid() === 'b' && (string)$gone->getSchema() === '7')
		);

		(new ContextChatEntrySync(resolver: $resolver, submission: $submission))->sync(entry: ['uuid' => 'b', 'schemaId' => '7'], uuid: 'b');
	}//end testAGoneObjectIsRemovedByUuidAndSchema()
}//end class
