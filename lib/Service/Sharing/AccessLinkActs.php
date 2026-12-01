<?php

/**
 * Performs the two writes a link holder may make, attributed to the link.
 *
 * A holder with no account can leave a comment and add a file, when the link
 * declares it. Both of those are writes by somebody who is not a user, so
 * neither can go through a path that reaches for a session.
 *
 * A comment is written with a distinct comment ACTOR TYPE, never `users`, so a
 * note left through a link can never be mistaken for one left by an account
 * that happens to share the id. It is always written as a PUBLIC timeline
 * entry: a holder with no account cannot write into the internal half of a
 * record, because the internal half is the half the organisation talks to
 * itself in.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/access-by-link-not-by-account/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Service\ObjectFilesInterface;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadScanUnavailable;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;

/**
 * The comment and the upload a link may make.
 *
 * @spec openspec/changes/access-by-link-not-by-account/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
 */
class AccessLinkActs implements AccessLinkActsInterface {

	/**
	 * The comment actor type a link writes under.
	 *
	 * @var string
	 */
	public const LINK_ACTOR_TYPE = 'openregister_links';

	/**
	 * Constructor.
	 *
	 * @param NoteServiceInterface $notes Writes the comment.
	 * @param ObjectFilesInterface    $files        Stores the file.
	 * @param UploadMalwareCheckInterface|null $malwareCheck Scans a file before it is stored; without it a file is refused.
	 */
	public function __construct(
		private readonly NoteServiceInterface $notes,
		private readonly ObjectFilesInterface $files,
		private readonly ?UploadMalwareCheckInterface $malwareCheck = null,
	) {

	}//end __construct()

	/**
	 * Leave a comment on the object, as the link.
	 *
	 * @param LinkAct $act     The link acting and the object commented on.
	 * @param string  $message The comment.
	 *
	 * @return array<string, mixed> The created note.
	 *
	 * @throws \Exception When the comment cannot be written.
	 *
	 * @spec openspec/changes/access-by-link-not-by-account/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 */
	public function comment(LinkAct $act, string $message): array {
		return $this->notes->postNote(
			draft: new NoteDraft(
				objectUuid: (string)$act->object->getUuid(),
				message: $message,
				visibility: NoteDraft::PUBLIC_VISIBILITY
			),
			author: new NoteAuthor(type: self::LINK_ACTOR_TYPE, id: $act->link->principalId())
		);
	}//end comment()

	/**
	 * Add a file to the object, as the link.
	 *
	 * The file is never shared on the way in: a holder adding a document must
	 * not be able to publish it further than the link they were given.
	 *
	 * @param LinkAct  $act  The link acting and the object the file is added to.
	 * @param LinkFile $file The file name and content.
	 *
	 * @return array<string, mixed> The stored file, formatted.
	 *
	 * @throws \Exception When the file cannot be stored.
	 *
	 * @spec openspec/changes/access-by-link-not-by-account/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 */
	public function upload(LinkAct $act, LinkFile $file): array {
		// REQ-UMS-001: the file is scanned before anything is written.
		$check = ($this->malwareCheck ?? throw new UploadScanUnavailable());
		$verdict = $check->scanPosted(fileName: $file->fileName, content: $file->content);
		$stored = $this->files->addFile(
			target: new FileTarget(object: $act->object),
			upload: new FileUpload(fileName: $file->fileName, content: $file->content, share: false)
		);
		$check->record(fileId: (int)$stored->getId(), verdict: $verdict);

		return $check->withVerdict(formatted: $this->files->formatFile($stored), verdict: $verdict);
	}//end upload()
}//end class
