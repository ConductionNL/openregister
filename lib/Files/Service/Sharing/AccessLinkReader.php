<?php

/**
 * Serves what an access link opens, under the subject's own rules.
 *
 * A link is a reader, not an exemption. It unlocks exactly one named subject
 * for somebody with no account; it does not unlock anything about that subject
 * that a person could not see. So the subject is fetched with the ordinary
 * group rules switched off, because there is no session for them to judge, and
 * then every filter that protects a field is applied here, explicitly:
 *
 *   - write-only and property-authorised properties are stripped, as an
 *     anonymous reader, which qualifies for no group and therefore keeps the
 *     narrowest possible set;
 *   - the timeline is filtered to public entries, so an internal note stays
 *     internal;
 *   - the platform's own bookkeeping (`@self.authorization`, the owner, the
 *     organisation, the folder) never leaves, because publishing a record is
 *     not publishing who administers it;
 *   - only files the object actually carries are listed.
 *
 * Doing this here, in one class, is the point. `_rbac: false` means "trusted
 * internal read" everywhere else in this app, and a link is not trusted: if the
 * filters rode on that flag they would all be off exactly where they matter.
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
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\Sharing;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Sharing\AccessLinkReaderFilters;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkReaderInterface;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkInterface;
use OCA\OpenRegister\Kernel\Contracts\ExplicitRevealMaskerInterface;
use InvalidArgumentException;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves and renders the subject behind an access link.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The dependencies ARE the
 * filters: the object service fetches the subject, the schema mapper and the
 * property handler decide which fields survive, the note service and the
 * visibility service decide which timeline entries do. Splitting them would
 * scatter the rules a link must obey across several classes, which is how one
 * of them gets forgotten.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
 */
class AccessLinkReader implements AccessLinkReaderInterface {


	/**
	 * Reduces an object to what a link may publish.
	 *
	 * @var AccessLinkProjector
	 */
	private readonly AccessLinkProjector $projector;

	/**
	 * Finds the file a link names among the files its object carries.
	 *
	 * @var AccessLinkFileFinder
	 */
	private readonly AccessLinkFileFinder $fileFinder;

	/**
	 * Serves a view link's live objects, as its minter sees them.
	 *
	 * @var AccessLinkViewReader
	 */
	private readonly AccessLinkViewReader $views;

	/**
	 * Constructor.
	 *
	 * @param AccessLinkReaderSources $sources The object read path, the subject parser and the optional file restriction store.
	 * @param AccessLinkReaderFilters $filters Schema mapper, property RBAC handler and public timeline.
	 * @param LoggerInterface         $logger  PSR logger.
	 * @param ExplicitRevealMaskerInterface $masks Masks the explicit-reveal values a link never reveals.
	 */
	public function __construct(
		private readonly AccessLinkReaderSources $sources,
		private readonly AccessLinkReaderFilters $filters,
		private readonly LoggerInterface $logger,
		ExplicitRevealMaskerInterface $masks,
	) {
		$this->projector  = new AccessLinkProjector(sources: $sources, filters: $filters, logger: $logger, masks: $masks);
		$this->fileFinder = new AccessLinkFileFinder(sources: $sources, logger: $logger);
		$this->views      = new AccessLinkViewReader(sources: $sources, projector: $this->projector, logger: $logger);
	}//end __construct()

	/**
	 * The stored object row behind an object, refusing any other implementation.
	 *
	 * @param ObjectEntityInterface|null $object The object, or null.
	 *
	 * @return ObjectEntity|null
	 *
	 * @throws InvalidArgumentException When the object is not a stored row.
	 */
	private static function storedRow(?ObjectEntityInterface $object): ?ObjectEntity {
		if ($object === null || $object instanceof ObjectEntity) {
			return $object;
		}

		throw new InvalidArgumentException('Only a stored object row is accepted here.');
	}//end storedRow()

	/**
	 * The object a link's subject resolves to, or null.
	 *
	 * A file link resolves to the object that carries the file, because a file
	 * has no rules of its own here: it belongs to an object and inherits them.
	 * A view link resolves to no single object, so this answers null for one.
	 *
	 * @param AccessLinkInterface $link The link.
	 *
	 * @return ObjectEntity|null The object, or null.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
	 */
	#[\Override]
	public function subjectObject(AccessLinkInterface $link): ?ObjectEntity {
		if ($link->getSubjectType() === AccessLinkInterface::SUBJECT_VIEW) {
			return null;
		}

		if ($link->getSubjectType() === AccessLinkInterface::SUBJECT_OBJECT_DRAFT) {
			return $this->draftSubject(link: $link);
		}

		$uuid = $this->subjectUuid(link: $link);
		if ($uuid === null) {
			return null;
		}

		return $this->liveObject(uuid: $uuid, gone: 'Access-link subject no longer resolves: ');
	}//end subjectObject()

	/**
	 * The uuid of the object an object or file link names, or null.
	 *
	 * A file link names a file, and the file's object is the one it resolves to.
	 *
	 * @param AccessLinkInterface $link The object or file link.
	 *
	 * @return string|null The object uuid, or null when the link names none.
	 */
	private function subjectUuid(AccessLinkInterface $link): ?string {
		$uuid = trim((string)$link->getSubjectId());
		if ($uuid === '') {
			return null;
		}

		if ($link->getSubjectType() !== AccessLinkInterface::SUBJECT_FILE) {
			return $uuid;
		}

		return $this->sources->subjects->objectUuid(
			subjectType: AccessLinkInterface::SUBJECT_FILE,
			subjectId: (string)$link->getSubjectId()
		);
	}//end subjectUuid()

	/**
	 * The live, not deleted object with this uuid, read without RBAC, or null.
	 *
	 * @param string $uuid The object uuid.
	 * @param string $gone The log line when the object no longer resolves.
	 *
	 * @return ObjectEntity|null The object, or null when it is gone.
	 */
	private function liveObject(string $uuid, string $gone): ?ObjectEntity {
		$object = $this->findUnchecked(uuid: $uuid, gone: $gone);
		if ($object instanceof ObjectEntity === false) {
			return null;
		}

		if ($object->isSoftDeleted() === true) {
			// A deleted object is gone to a link too, which the caller turns
			// into the same 404 as an unknown anchor.
			//
			// `isSoftDeleted()` and never `getDeleted() !== null`: the property
			// defaults to `[]` and the hydrator leaves that default on a live
			// row, so the null comparison is true for EVERY object and would
			// refuse every read. ObjectEntity documents the trap on the
			// accessor; the reader's own tests caught it here.
			return null;
		}

		return $object;
	}//end liveObject()

	/**
	 * The object with this uuid, read without RBAC, rendering or audit; null, logged, when the read fails.
	 *
	 * @param string $uuid The object uuid.
	 * @param string $gone The log line when the object no longer resolves.
	 *
	 * @return mixed The read result, or null.
	 */
	private function findUnchecked(string $uuid, string $gone): mixed {
		try {
			return $this->sources->objects->find(
				id: $uuid,
				options: new ObjectFindOptions(render: false, audit: false),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $missing) {
			$this->logger->info('[AccessLinkReader] ' . $gone . $missing->getMessage());
			return null;
		}
	}//end findUnchecked()

	/**
	 * What the link serves, filtered, or null when the subject is gone.
	 *
	 * @param AccessLinkInterface $link The link.
	 * @param ObjectEntityInterface|null $object The subject, when the caller already resolved it.
	 *
	 * @return array<string, mixed>|null The body, or null when there is nothing to serve.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
	 */
	#[\Override]
	public function read(AccessLinkInterface $link, ?ObjectEntityInterface $object = null): ?array {
		if ($link->getSubjectType() === AccessLinkInterface::SUBJECT_VIEW) {
			return $this->views->read(link: $link);
		}

		return $this->readSubject(link: $link, object: $object);
	}//end read()

	/**
	 * What an object, file or preview link serves, or null when the subject is gone.
	 *
	 * @param AccessLinkInterface        $link   The object, file or preview link.
	 * @param ObjectEntityInterface|null $object The subject, when the caller already resolved it.
	 *
	 * @return array<string, mixed>|null The body, or null when there is nothing to serve.
	 */
	private function readSubject(AccessLinkInterface $link, ?ObjectEntityInterface $object): ?array {
		// The caller usually resolved the object already, because it needs it to
		// attribute the audit entry. Taking it as an argument keeps the public
		// read path to ONE database fetch instead of two.
		$object = $this->resolvedSubject(link: $link, object: $object);
		if ($object === null) {
			return null;
		}

		$body  = ['subject' => $this->projector->project(object: $object)];
		$extra = $this->subjectExtras(link: $link, object: $object);
		if ($extra === null) {
			return null;
		}

		return $body + $extra + ['timeline' => $this->publicTimeline(object: $object)];
	}//end readSubject()

	/**
	 * The stored subject of a link: the one the caller resolved, or the link's own.
	 *
	 * @param AccessLinkInterface        $link   The link.
	 * @param ObjectEntityInterface|null $object The subject, when the caller already resolved it.
	 *
	 * @return ObjectEntity|null The object, or null when it is gone.
	 */
	private function resolvedSubject(AccessLinkInterface $link, ?ObjectEntityInterface $object): ?ObjectEntity {
		if ($object === null) {
			return $this->subjectObject(link: $link);
		}

		return self::storedRow(object: $object);
	}//end resolvedSubject()

	/**
	 * What a file or preview link serves beside the subject, or null when that is gone.
	 *
	 * A file link adds the file and a preview link the draft version; an object
	 * link adds nothing.
	 *
	 * @param AccessLinkInterface $link   The link.
	 * @param ObjectEntity        $object The subject.
	 *
	 * @return array<string, mixed>|null The extra keys, or null when there is nothing to serve.
	 */
	private function subjectExtras(AccessLinkInterface $link, ObjectEntity $object): ?array {
		if ($link->getSubjectType() === AccessLinkInterface::SUBJECT_FILE) {
			// A file the object does not carry is a file that is not there.
			return self::keyedOrNull(
				key: 'file',
				value: $this->fileFinder->fileDescriptor(
					object: $object,
					fileId: (string)$this->sources->subjects->fileId(subjectId: (string)$link->getSubjectId())
				)
			);
		}

		if ($link->getSubjectType() === AccessLinkInterface::SUBJECT_OBJECT_DRAFT) {
			return self::keyedOrNull(key: 'version', value: $this->draftVersionOf(link: $link));
		}

		return [];
	}//end subjectExtras()

	/**
	 * A one-key array holding the value, or null when there is no value.
	 *
	 * @param string     $key   The key.
	 * @param array|null $value The value.
	 *
	 * @return array<string, array>|null
	 */
	private static function keyedOrNull(string $key, ?array $value): ?array {
		if ($value === null) {
			return null;
		}

		return [$key => $value];
	}//end keyedOrNull()

	/**
	 * The object a preview link opens: the live object with its draft merged in, or null.
	 *
	 * A draft that was promoted or discarded is gone, and so is the preview.
	 * The live object is read the way any link reads its subject; the merged
	 * copy is never saved, and it is filtered by the same schema rules.
	 *
	 * @param AccessLinkInterface $link The preview link.
	 *
	 * @return ObjectEntity|null The merged copy.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
	 */
	private function draftSubject(AccessLinkInterface $link): ?ObjectEntity {
		$draftUuid = (string)$link->getSubjectId();
		$draft     = $this->sources->drafts?->previewedDraft(draftUuid: $draftUuid);
		if ($draft === null) {
			return null;
		}

		$object = $this->liveObject(uuid: $draft['objectUuid'], gone: 'Preview-link object no longer resolves: ');
		if ($object === null) {
			return null;
		}

		return $this->previewCopyOf(object: $object, draftUuid: $draftUuid);
	}//end draftSubject()

	/**
	 * The live object with a draft merged in, never saved, or null.
	 *
	 * @param ObjectEntity $object    The live object.
	 * @param string       $draftUuid The draft.
	 *
	 * @return ObjectEntity|null The merged copy.
	 */
	private function previewCopyOf(ObjectEntity $object, string $draftUuid): ?ObjectEntity {
		$copy = $this->sources->drafts?->previewCopy(object: $object, draftUuid: $draftUuid);
		if ($copy instanceof ObjectEntity === false) {
			return null;
		}

		return $copy;
	}//end previewCopyOf()

	/**
	 * The draft a preview link shows, as the site needs to mark it: key and name.
	 *
	 * @param AccessLinkInterface $link The preview link.
	 *
	 * @return array{key: string, name: string}|null The version, or null when the draft is gone.
	 */
	private function draftVersionOf(AccessLinkInterface $link): ?array {
		$draft = $this->sources->drafts?->previewedDraft(draftUuid: (string)$link->getSubjectId());
		if ($draft === null) {
			return null;
		}

		return ['key' => $draft['key'], 'name' => $draft['name']];
	}//end draftVersionOf()

	/**
	 * One object, reduced to what an anonymous caller may read.
	 *
	 * Public because a link is not the only surface that answers without a
	 * session: an object share token does too, and it was serving the object
	 * whole, `@self.authorization` included (openregister#3818). Two surfaces
	 * with the same audience get the same projection, from here, rather than a
	 * second allow-list that drifts.
	 *
	 * @param ObjectEntityInterface $object The object.
	 *
	 * @return array<string, mixed> The published projection.
	 *
	 * @spec openspec/changes/archive/2026-12-05-public-pages-open-without-a-session/specs/apphost-public-pages/spec.md#requirement-an-anonymous-caller-reads-no-more-than-the-access-link-reader-publishes-req-pub-003
	 */
	#[\Override]
	public function publish(ObjectEntityInterface $object): array {
		return $this->projector->project(object: self::storedRow(object: $object));
	}//end publish()

	/**
	 * The public half of an object's timeline.
	 *
	 * Fixed at `public`, never negotiated. `effectiveFilter()` would answer
	 * `public` for an anonymous caller too, but it answers `null` for a caller
	 * who may manage the object, and a link must publish the public half
	 * whatever session happens to be around it.
	 *
	 * PROJECTED, NOT PASSED THROUGH. This used to hand the link holder each
	 * public note exactly as the note service shapes it, which carries the
	 * author's user id and display name: a stranger with a link learned who
	 * at the organisation wrote every line. It also read notes only, so a
	 * kinded entry that exists as a record and not as a comment never
	 * appeared. {@see PublicTimeline} reads both and lets five keys out.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<int, array<string, mixed>> The published timeline entries.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
	 */
	private function publicTimeline(ObjectEntity $object): array {
		return $this->filters->timeline->publicEntries(object: $object);
	}//end publicTimeline()

	/**
	 * The file a file link names, for its holder to download, or null.
	 *
	 * @param AccessLinkInterface $link The link.
	 * @param ObjectEntityInterface|null $object The subject, when the caller already resolved it.
	 *
	 * @return File|null The file, or null for another subject type, a file the object does not carry or a restricted file.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
	 */
	#[\Override]
	public function file(AccessLinkInterface $link, ?ObjectEntityInterface $object = null): ?File {
		if ($link->getSubjectType() !== AccessLinkInterface::SUBJECT_FILE) {
			return null;
		}

		return $this->subjectFile(link: $link, object: $object);
	}//end file()

	/**
	 * The file a file link names, when its object is live and the file is not restricted.
	 *
	 * @param AccessLinkInterface        $link   The file link.
	 * @param ObjectEntityInterface|null $object The subject, when the caller already resolved it.
	 *
	 * @return File|null The file, or null.
	 */
	private function subjectFile(AccessLinkInterface $link, ?ObjectEntityInterface $object): ?File {
		$object = $this->resolvedSubject(link: $link, object: $object);
		if ($object === null) {
			return null;
		}

		return $this->fileFinder->linkedFile(
			object: $object,
			fileId: (string)$this->sources->subjects->fileId(subjectId: (string)$link->getSubjectId())
		);
	}//end subjectFile()

}//end class
