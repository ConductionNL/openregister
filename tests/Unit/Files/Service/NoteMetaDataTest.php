<?php

/**
 * A note's visibility and audience groups live in the comment metadata.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Files\Service\NoteMetaData;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCP\Comments\IComment;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Files\Service\NoteMetaData
 */
final class NoteMetaDataTest extends TestCase {

	/**
	 * The metadata reader over a visibility normaliser that keeps 'public' and makes the rest internal.
	 *
	 * @return NoteMetaData
	 */
	private function metaData(): NoteMetaData {
		$visibility = $this->createMock(ObjectTimelineInterface::class);
		$visibility->method('normalise')->willReturnCallback(
			static fn (?string $value): string => ($value === 'public' ? 'public' : 'internal')
		);

		return new NoteMetaData(visibility: $visibility);
	}//end metaData()

	/**
	 * A comment whose metadata is kept between set and get.
	 *
	 * @param mixed $metaData The starting metadata.
	 *
	 * @return IComment
	 */
	private function comment(mixed $metaData): IComment {
		$comment = $this->createMock(IComment::class);
		$state   = $metaData;
		$comment->method('getMetaData')->willReturnCallback(static function () use (&$state) {
			return $state;
		});
		$comment->method('setMetaData')->willReturnCallback(static function ($value) use (&$state, $comment) {
			$state = $value;
			return $comment;
		});

		return $comment;
	}//end comment()

	/**
	 * Written visibility and audience read back, other keys kept.
	 *
	 * @return void
	 */
	public function testWrittenValuesReadBackAndOtherKeysAreKept(): void {
		$meta    = $this->metaData();
		$comment = $this->comment(['other' => 1]);

		$meta->applyVisibility(comment: $comment, visibility: 'public');
		$meta->applyAudience(comment: $comment, groups: ['a' => 'staff', 'b' => 'board']);

		$this->assertSame(['visibility' => 'public', 'audienceGroups' => ['staff', 'board']], $meta->fields(comment: $comment));
		$this->assertSame(1, $comment->getMetaData()['other']);
	}//end testWrittenValuesReadBackAndOtherKeysAreKept()

	/**
	 * No groups writes nothing; unreadable metadata reads as internal and for everyone.
	 *
	 * @return void
	 */
	public function testEmptyOrUnreadableMetadataReadsAsDefaults(): void {
		$meta    = $this->metaData();
		$comment = $this->comment(null);

		$meta->applyAudience(comment: $comment, groups: []);

		$this->assertNull($comment->getMetaData());
		$this->assertSame('internal', $meta->readVisibility(comment: $comment));
		$this->assertSame([], $meta->readAudience(comment: $comment));
		$this->assertSame(['x'], $meta->readAudience(comment: $this->comment(['audienceGroups' => ['x', '']])));
	}//end testEmptyOrUnreadableMetadataReadsAsDefaults()
}//end class
