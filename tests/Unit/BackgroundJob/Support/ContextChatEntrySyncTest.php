<?php

/**
 * ContextChatEntrySync submits a live object and removes the content of a gone one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob\Support;

use OCA\OpenRegister\BackgroundJob\Support\ContextChatEntrySync;
use OCA\OpenRegister\ContextChat\Listener\ContextChatSubmissionListenerInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\DeferredEntryObjectResolverInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContextChatEntrySync::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class ContextChatEntrySyncTest extends TestCase {

	/**
	 * A live object is submitted, and nothing is removed.
	 *
	 * @return void
	 */
	public function testALiveObjectIsSubmitted(): void {
		$object   = new ObjectEntity();
		$resolver = $this->createMock(DeferredEntryObjectResolverInterface::class);
		$resolver->expects($this->once())->method('resolve')->with(['uuid' => 'obj-1'])->willReturn($object);
		$submission = $this->createMock(ContextChatSubmissionListenerInterface::class);
		$submission->expects($this->once())->method('submitIfEligible')->with($object);
		$submission->expects($this->never())->method('remove');

		(new ContextChatEntrySync(resolver: $resolver, submission: $submission))->sync(entry: ['uuid' => 'obj-1'], uuid: 'obj-1');
	}//end testALiveObjectIsSubmitted()

	/**
	 * A gone object's content is removed by its uuid and the schema it was on.
	 *
	 * @return void
	 */
	public function testAGoneObjectsContentIsRemovedByUuidAndSchema(): void {
		$resolver = $this->createStub(DeferredEntryObjectResolverInterface::class);
		$resolver->method('resolve')->willReturn(null);
		$removed    = [];
		$submission = $this->createMock(ContextChatSubmissionListenerInterface::class);
		$submission->expects($this->never())->method('submitIfEligible');
		$submission->expects($this->once())->method('remove')->willReturnCallback(
			static function (ObjectEntity $object) use (&$removed): void {
				$removed = [$object->getUuid(), $object->getSchema()];
			}
		);

		(new ContextChatEntrySync(resolver: $resolver, submission: $submission))->sync(entry: ['uuid' => 'obj-2', 'schemaId' => '12'], uuid: 'obj-2');

		$this->assertSame(['obj-2', '12'], $removed);
	}//end testAGoneObjectsContentIsRemovedByUuidAndSchema()
}//end class
