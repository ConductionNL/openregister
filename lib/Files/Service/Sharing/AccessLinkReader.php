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

use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Sharing\AccessLinkReaderFilters;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkReaderInterface;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkInterface;
use OCA\OpenRegister\Kernel\Contracts\ExplicitRevealMaskerInterface;
use InvalidArgumentException;
use OCP\Files\File;
use OCP\IUser;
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
	 * Schema configuration keys that copy a property into a publishable `@self` key.
	 *
	 * The publishable subset of RenderObject::METADATA_COPIES: a copy of a
	 * property the reader may not see is withheld with it.
	 *
	 * @var array<string, string>
	 */
	private const METADATA_COPIES = [
		'objectNameField'        => 'name',
		'objectDescriptionField' => 'description',
		'objectSummaryField'     => 'summary',
	];

	/**
	 * The `@self` keys a link may publish.
	 *
	 * An allow-list, never a deny-list. A key added to `@self` later is absent
	 * from published output until somebody decides it belongs there, which is
	 * the safe direction for a surface that answers without a session.
	 *
	 * @var array<int, string>
	 */
	private const PUBLISHABLE_SELF_KEYS = [
		'id',
		'uuid',
		'name',
		'description',
		'summary',
		'register',
		'schema',
		'published',
		'depublished',
		'created',
		'updated',
	];

	/**
	 * The most objects a view link serves in one answer.
	 *
	 * @var int
	 */
	private const MAX_VIEW_OBJECTS = 200;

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
		private readonly ExplicitRevealMaskerInterface $masks,
	) {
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
			return $this->readView(link: $link);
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

		$body  = ['subject' => $this->project(object: $object)];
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
				value: $this->fileDescriptor(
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
	 * The objects a view link serves, each filtered.
	 *
	 * @param AccessLinkInterface $link The link.
	 *
	 * @return array<string, mixed>|null The body, or null when the view is gone.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
	 */
	private function readView(AccessLinkInterface $link): ?array {
		$results = $this->viewResultsOf(link: $link);
		if ($results === null) {
			return null;
		}

		$rows = $this->projectLive(candidates: $results);

		return ['results' => $rows, 'total' => count($rows)];
	}//end readView()

	/**
	 * The rows of a view link's view, or null when the view or its minter is gone.
	 *
	 * @param AccessLinkInterface $link The link.
	 *
	 * @return array<int|string, mixed>|null The search results, or null.
	 */
	private function viewResultsOf(AccessLinkInterface $link): ?array {
		$viewId = trim((string)$link->getSubjectId());
		if ($viewId === '') {
			return null;
		}

		$minter = $this->minterOf(link: $link);
		if ($minter === null) {
			return null;
		}

		return $this->viewResults(minter: $minter, viewId: $viewId);
	}//end viewResultsOf()

	/**
	 * The rows of a view, read as the account that minted the link, or null when it no longer resolves.
	 *
	 * @param IUser  $minter The account that minted the link.
	 * @param string $viewId The view.
	 *
	 * @return array<int|string, mixed>|null The search results, or null.
	 */
	private function viewResults(IUser $minter, string $viewId): ?array {
		try {
			$results = $this->searchAsMinter(minter: $minter, viewId: $viewId);
		} catch (Throwable $missing) {
			$this->logger->info(
				'[AccessLinkReader] Access-link view no longer resolves: ' . $missing->getMessage()
			);
			return null;
		}

		if (is_array($results) === false) {
			return null;
		}

		return $results;
	}//end viewResults()

	/**
	 * Search a view as the account that minted the link.
	 *
	 * The rows are resolved as the account that minted the link, with its own
	 * read rules and organisation, so a link never serves more than its minter
	 * may read. `viewScopeRequired: true` keeps the view a hard bound: every
	 * way of failing to apply it throws, which the caller turns into "this
	 * link no longer resolves".
	 *
	 * @param IUser  $minter The account that minted the link.
	 * @param string $viewId The view.
	 *
	 * @return mixed The search results.
	 */
	private function searchAsMinter(IUser $minter, string $viewId): mixed {
		return $this->sources->objects->runAs(
			$minter,
			fn () => $this->sources->objects->searchObjects(
				query: ['_limit' => self::MAX_VIEW_OBJECTS],
				_rbac: true,
				_multitenancy: true,
				options: new SearchOptions(views: [$viewId], viewScopeRequired: true)
			)
		);
	}//end searchAsMinter()

	/**
	 * The published projection of every live object among the candidates.
	 *
	 * @param array<int|string, mixed> $candidates The search results.
	 *
	 * @return array<int, array<string, mixed>> The projections.
	 */
	private function projectLive(array $candidates): array {
		$rows = [];
		foreach ($candidates as $candidate) {
			if ($candidate instanceof ObjectEntity === false || $candidate->isSoftDeleted() === true) {
				continue;
			}

			$rows[] = $this->project(object: $candidate);
		}

		return $rows;
	}//end projectLive()

	/**
	 * The enabled account that minted a link, or null when it no longer resolves.
	 *
	 * @param AccessLinkInterface $link The link.
	 *
	 * @return IUser|null
	 */
	private function minterOf(AccessLinkInterface $link): ?IUser {
		$uid = trim((string)$link->getCreatedBy());

		$minter = null;
		if ($uid !== '') {
			$minter = $this->sources->users?->get($uid);
		}

		if ($minter === null || $minter->isEnabled() === false) {
			$this->logger->info('[AccessLinkReader] The account that minted a view link no longer resolves; serving nothing.');
			return null;
		}

		return $minter;
	}//end minterOf()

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
		return $this->project(object: self::storedRow(object: $object));
	}//end publish()

	/**
	 * One object, reduced to what a link may publish.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, mixed> The published projection.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
	 */
	private function project(ObjectEntity $object): array {
		$data = $this->filteredProperties(object: $object);

		$self = self::publishableSelf(serialised: $object->jsonSerialize());

		foreach ($this->withheldCopies(object: $object, published: $data) as $field) {
			unset($self[$field]);
		}

		$data['@self'] = $self;
		$data['id'] = $object->getUuid();

		return $data;
	}//end project()

	/**
	 * The publishable keys of a serialised object's `@self`.
	 *
	 * @param array<string, mixed> $serialised The serialised object.
	 *
	 * @return array<string, mixed> The publishable `@self` keys.
	 */
	private static function publishableSelf(array $serialised): array {
		$self = $serialised['@self'] ?? null;
		if (is_array($self) === false) {
			return [];
		}

		$publishable = [];
		foreach (self::PUBLISHABLE_SELF_KEYS as $key) {
			if (array_key_exists($key, $self) === true) {
				$publishable[$key] = $self[$key];
			}
		}

		return $publishable;
	}//end publishableSelf()

	/**
	 * The `@self` keys that copy a property the published body left out.
	 *
	 * `objectDescriptionField` and its siblings copy a property into
	 * `@self.description` at save time, so stripping the property alone still
	 * served its value. An object without a schema has no configured copies; a
	 * schema that cannot be resolved withholds every copy.
	 *
	 * @param ObjectEntity         $object    The object.
	 * @param array<string, mixed> $published The filtered properties.
	 *
	 * @return array<int, string> The `@self` keys to leave out.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
	 */
	private function withheldCopies(ObjectEntity $object, array $published): array {
		$schemaId = trim((string)$object->getSchema());
		if ($schemaId === '') {
			return [];
		}

		$schema = $this->resolveSchema(schemaId: $schemaId);
		if ($schema instanceof Throwable) {
			$this->logger->info('[AccessLinkReader] Withholding every @self copy, the schema does not resolve: ' . $schema->getMessage());
			return array_values(self::METADATA_COPIES);
		}

		return self::copiesLeftOut(
			configuration: ($schema->getConfiguration() ?? []),
			unpublished: array_diff_key($object->getObject(), $published)
		);
	}//end withheldCopies()

	/**
	 * The `@self` keys whose configured source property is stored but not published.
	 *
	 * @param array<string, mixed> $configuration The schema configuration.
	 * @param array<string, mixed> $unpublished   The stored properties the filtered body left out.
	 *
	 * @return array<int, string> The `@self` keys to leave out.
	 */
	private static function copiesLeftOut(array $configuration, array $unpublished): array {
		$withheld = [];
		foreach (self::METADATA_COPIES as $configKey => $field) {
			$source = explode('.', trim((string)($configuration[$configKey] ?? '')))[0];
			if ($source !== '' && array_key_exists($source, $unpublished) === true) {
				$withheld[] = $field;
			}
		}

		return $withheld;
	}//end copiesLeftOut()

	/**
	 * An object's own properties, with everything a reader may not see removed.
	 *
	 * Runs as nobody, also when the holder has a session. An anonymous
	 * reader is in no group, so a property-authorised property is dropped and a
	 * write-only one is dropped for everybody. A schema that cannot be resolved
	 * yields nothing rather than everything: failing open here would publish a
	 * record whose rules could not be read.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, mixed> The readable properties.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
	 */
	private function filteredProperties(ObjectEntity $object): array {
		$schemaId = trim((string)$object->getSchema());
		if ($schemaId === '') {
			return [];
		}

		$schema = $this->resolveSchema(schemaId: $schemaId);
		if ($schema instanceof Throwable) {
			$this->logger->warning(
				'[AccessLinkReader] Refusing to publish an object whose schema does not resolve: '
				. $schema->getMessage()
			);
			return [];
		}

		// A link never reveals an explicit-reveal value: it reads masked.
		return $this->masks->masked(schema: $schema, object: $this->readableAsNobody(object: $object, schema: $schema));
	}//end filteredProperties()

	/**
	 * The schema with this id, read without RBAC, or the failure that stopped the read.
	 *
	 * @param string $schemaId The schema id.
	 *
	 * @return Schema|Throwable The schema, or why it does not resolve.
	 */
	private function resolveSchema(string $schemaId): Schema|Throwable {
		try {
			return $this->filters->schemas->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $missing) {
			return $missing;
		}
	}//end resolveSchema()

	/**
	 * An object's properties a reader without a session may read.
	 *
	 * Judged as nobody even when the holder has a session: a signed-in
	 * non-member opening the link must not get the people on a record.
	 *
	 * @param ObjectEntity $object The object.
	 * @param Schema       $schema The object's schema.
	 *
	 * @return array<string, mixed> The readable properties.
	 */
	private function readableAsNobody(ObjectEntity $object, Schema $schema): array {
		return $this->sources->objects->runAsAnonymous(
			fn (): array => $object->filterAsRecord(
				data: $object->getObject(),
				filter: fn (array $probe): array => $this->filters->properties->filterReadableProperties(schema: $schema, object: $probe)
			)
		);
	}//end readableAsNobody()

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
	 * The descriptor of one file the object carries, or null.
	 *
	 * Asked of the object rather than of the filesystem, so a file id that
	 * belongs to some other object cannot be served through this link.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string $fileId The file the link names.
	 *
	 * @return array<string, mixed>|null The file, or null when the object does not carry it.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
	 */
	private function fileDescriptor(ObjectEntity $object, string $fileId): ?array {
		$wanted = $this->linkableFileId(fileId: $fileId);
		if ($wanted === null) {
			return null;
		}

		$recorded = $this->recordedFile(object: $object, wanted: $wanted);
		if ($recorded !== null) {
			return $recorded;
		}

		// An attached file lives in the object's folder and is not recorded on
		// the object itself, so the folder is where most file links find theirs.
		return $this->folderDescriptor(object: $object, fileId: $wanted);
	}//end fileDescriptor()

	/**
	 * The descriptor of the file with this id in the object's own folder, or null.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $fileId The file id.
	 *
	 * @return array<string, mixed>|null The file, or null when the folder does not hold it.
	 */
	private function folderDescriptor(ObjectEntity $object, string $fileId): ?array {
		$node = $this->folderFile(object: $object, fileId: $fileId);
		if ($node === null || $this->sources->files === null) {
			return null;
		}

		return $this->sources->files->formatFile(file: $node);
	}//end folderDescriptor()

	/**
	 * The trimmed file id a link may serve, or null when it is empty or restricted.
	 *
	 * A link admits whoever holds it, and a restricted file admits only the people it names.
	 *
	 * @param string $fileId The file the link names.
	 *
	 * @return string|null The file id, or null.
	 */
	private function linkableFileId(string $fileId): ?string {
		$wanted = trim($fileId);
		if ($wanted === '' || $this->isRestricted(fileId: $wanted) === true) {
			return null;
		}

		return $wanted;
	}//end linkableFileId()

	/**
	 * The file the object itself records under the wanted id, or null.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $wanted The file the link names.
	 *
	 * @return array<string, mixed>|null The recorded file, or null.
	 */
	private function recordedFile(ObjectEntity $object, string $wanted): ?array {
		foreach ($this->filesOf(object: $object) as $file) {
			if (self::fileIs(file: $file, wanted: $wanted) === true) {
				return $file;
			}
		}

		return null;
	}//end recordedFile()

	/**
	 * Whether a recorded file is the wanted one, by its id, fileId or uuid.
	 *
	 * @param mixed  $file   The recorded file.
	 * @param string $wanted The file the link names.
	 *
	 * @return bool
	 */
	private static function fileIs(mixed $file, string $wanted): bool {
		if (is_array($file) === false) {
			return false;
		}

		foreach (['id', 'fileId', 'uuid'] as $key) {
			if (isset($file[$key]) === true && (string)$file[$key] === $wanted) {
				return true;
			}
		}

		return false;
	}//end fileIs()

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

		$wanted = $this->linkableFileId(
			fileId: (string)$this->sources->subjects->fileId(subjectId: (string)$link->getSubjectId())
		);
		if ($wanted === null) {
			return null;
		}

		return $this->folderFile(object: $object, fileId: $wanted);
	}//end subjectFile()

	/**
	 * Whether a file is restricted to named people, which a link never is.
	 *
	 * @param string $fileId The file id.
	 *
	 * @return bool True when the file carries a restriction.
	 */
	private function isRestricted(string $fileId): bool {
		return ctype_digit($fileId) === true && $this->sources->restrictions?->find(fileId: (int)$fileId) !== null;
	}//end isRestricted()

	/**
	 * The file with this id in the object's own folder, or null.
	 *
	 * Listing the object's folder is the membership check: a file id of some
	 * other object, or of no object, is not in it and is never served.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $fileId The file id.
	 *
	 * @return File|null The file, or null.
	 */
	private function folderFile(ObjectEntity $object, string $fileId): ?File {
		foreach ($this->folderNodes(object: $object) as $node) {
			if ($node instanceof File === true && (string)$node->getId() === $fileId) {
				return $node;
			}
		}

		return null;
	}//end folderFile()

	/**
	 * The nodes in the object's own folder; none when there is no file service or it fails.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return iterable<mixed> The nodes.
	 */
	private function folderNodes(ObjectEntity $object): iterable {
		if ($this->sources->files === null) {
			return [];
		}

		try {
			return $this->sources->files->getFiles(object: $object);
		} catch (Throwable $e) {
			$this->logger->info('[AccessLinkReader] The files of a linked object could not be listed: ' . $e->getMessage());
			return [];
		}
	}//end folderNodes()

	/**
	 * The files an object carries, as the object reports them.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<int|string, mixed> The files.
	 */
	private function filesOf(ObjectEntity $object): array {
		$files = $object->getFiles();
		if (is_array($files) === false) {
			return [];
		}

		return $files;
	}//end filesOf()

}//end class
