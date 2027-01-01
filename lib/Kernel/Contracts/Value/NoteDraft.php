<?php

/**
 * OpenRegister NoteDraft.
 *
 * A note about to be written on an object: the object, the text and the requested visibility.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

use DateTimeImmutable;

/**
 * A note about to be written on an object: the object, the text and the requested visibility.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class NoteDraft {
	/**
	 * The visibility that lets a note reach a citizen on the public timeline.
	 *
	 * @var string
	 */
	public const PUBLIC_VISIBILITY = 'public';

	/**
	 * The id the note has in the system it was copied from; null for a note written here.
	 *
	 * @var string|null
	 */
	private ?string $externalId = null;

	/**
	 * Where the note was copied from; null for a note written here.
	 *
	 * @var NoteSource|null
	 */
	private ?NoteSource $source = null;

	/**
	 * When the source created the note; null for now.
	 *
	 * @var DateTimeImmutable|null
	 */
	private ?DateTimeImmutable $createdAt = null;

	/**
	 * The name shown for an author without an account; null for an account author.
	 *
	 * @var string|null
	 */
	private ?string $authorName = null;

	/**
	 * Constructor.
	 *
	 * @param string      $objectUuid The object the note is written on.
	 * @param string      $message    The note text.
	 * @param string|null $visibility Requested visibility; null for the default.
	 * @param int|null    $parentId   The note this one replies to; null for a top-level note.
	 * @param string|null $readable   The visibility the writer may read (`public` for a caller
	 *                                who may not manage the object); null when they may read every note.
	 * @param array<int, string> $audienceGroups The groups the note is restricted to, checked by the caller; empty for none.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly string $objectUuid,
		public readonly string $message,
		public readonly ?string $visibility = null,
		public readonly ?int $parentId = null,
		public readonly ?string $readable = null,
		public readonly array $audienceGroups = [],
	) {
	}//end __construct()

	/**
	 * The same note, copied from another system where it has this id.
	 *
	 * @param string $externalId The id in the source system.
	 *
	 * @return self The note with its source id.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function withExternalId(string $externalId): self {
		$copy = clone $this;
		$copy->externalId = $externalId;

		return $copy;
	}//end withExternalId()

	/**
	 * The id the note has in the system it was copied from, or null for a note written here.
	 *
	 * @return string|null The source id.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function externalId(): ?string {
		return $this->externalId;
	}//end externalId()

	/**
	 * The same note, copied from the source this link names; the link's id becomes the note's source id.
	 *
	 * @param NoteSource $source The source link.
	 *
	 * @return self The note with its source link.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function withSource(NoteSource $source): self {
		$copy         = clone $this;
		$copy->source = $source;
		if ($source->externalId() !== null) {
			$copy->externalId = $source->externalId();
		}

		return $copy;
	}//end withSource()

	/**
	 * Where the note was copied from, or null for a note written here.
	 *
	 * @return NoteSource|null The source link.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function source(): ?NoteSource {
		return $this->source;
	}//end source()

	/**
	 * The same note, created at the source's time instead of now.
	 *
	 * @param DateTimeImmutable $createdAt When the source created it.
	 *
	 * @return self The note with its creation time.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function withCreatedAt(DateTimeImmutable $createdAt): self {
		$copy            = clone $this;
		$copy->createdAt = $createdAt;

		return $copy;
	}//end withCreatedAt()

	/**
	 * When the source created the note, or null for now.
	 *
	 * @return DateTimeImmutable|null The creation time.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function createdAt(): ?DateTimeImmutable {
		return $this->createdAt;
	}//end createdAt()

	/**
	 * The same note, with the name shown for an author that has no account.
	 *
	 * @param string $authorName The display name, e.g. "Jane Doe (tracker)".
	 *
	 * @return self The note with the author's name.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function withAuthorName(string $authorName): self {
		$copy             = clone $this;
		$copy->authorName = $authorName;

		return $copy;
	}//end withAuthorName()

	/**
	 * The name shown for an author without an account, or null.
	 *
	 * @return string|null The display name.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function authorName(): ?string {
		return $this->authorName;
	}//end authorName()
}//end class
