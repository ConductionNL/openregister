<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Files\Service\NoteMetadata;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCP\Comments\IComment;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The visibility flag and the audience groups a note keeps in its comment's metadata.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class NoteMetadataTest extends TestCase {

	private NoteMetadata $metadata;

	protected function setUp(): void {
		parent::setUp();
		$visibility = $this->createMock(ObjectTimelineInterface::class);
		$visibility->method('normalise')->willReturnCallback(static fn (?string $value): string => $value === 'public' ? 'public' : 'internal');
		$this->metadata = new NoteMetadata(visibility: $visibility);
	}//end setUp()

	public function testApplyVisibilityStoresTheNormalisedFlagAndKeepsOtherKeys(): void {
		$comment = $this->comment(metaData: ['externalId' => 'ext-1']);
		$comment->expects($this->once())->method('setMetaData')->with(['externalId' => 'ext-1', 'visibility' => 'internal']);

		$this->metadata->applyVisibility(comment: $comment, visibility: 'bogus');
	}//end testApplyVisibilityStoresTheNormalisedFlagAndKeepsOtherKeys()

	public function testApplyAudienceStoresTheGroupsAsAList(): void {
		$comment = $this->comment(metaData: null);
		$comment->expects($this->once())->method('setMetaData')->with(['audienceGroups' => ['board', 'staff']]);

		$this->metadata->applyAudience(comment: $comment, groups: [3 => 'board', 7 => 'staff']);
	}//end testApplyAudienceStoresTheGroupsAsAList()

	public function testApplyAudienceWithoutGroupsWritesNothing(): void {
		$comment = $this->comment(metaData: []);
		$comment->expects($this->never())->method('setMetaData');

		$this->metadata->applyAudience(comment: $comment, groups: []);
	}//end testApplyAudienceWithoutGroupsWritesNothing()

	public function testReadAudienceDropsEmptyGroupsAndToleratesNoMetadata(): void {
		$this->assertSame(['board', '7'], $this->metadata->readAudience(comment: $this->comment(metaData: ['audienceGroups' => ['board', '', 7]])));
		$this->assertSame([], $this->metadata->readAudience(comment: $this->comment(metaData: null)));
		$this->assertSame([], $this->metadata->readAudience(comment: $this->comment(metaData: ['audienceGroups' => 'board'])));
	}//end testReadAudienceDropsEmptyGroupsAndToleratesNoMetadata()

	public function testReadVisibilityNormalisesWhatIsStored(): void {
		$this->assertSame('public', $this->metadata->readVisibility(comment: $this->comment(metaData: ['visibility' => 'public'])));
		$this->assertSame('internal', $this->metadata->readVisibility(comment: $this->comment(metaData: ['visibility' => 42])));
		$this->assertSame('internal', $this->metadata->readVisibility(comment: $this->comment(metaData: null)));
	}//end testReadVisibilityNormalisesWhatIsStored()

	private function comment(?array $metaData): IComment&MockObject {
		$comment = $this->createMock(IComment::class);
		$comment->method('getMetaData')->willReturn($metaData);

		return $comment;
	}//end comment()
}//end class
