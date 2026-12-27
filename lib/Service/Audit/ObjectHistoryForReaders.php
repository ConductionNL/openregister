<?php

/**
 * ObjectHistoryForReaders - one object's history, for whoever may read that object
 *
 * `GET /api/objects/{register}/{schema}/{id}/audit-trails` was admin-only, so
 * a case handler opening the history tab of a case they work on got a 403.
 * The rule (decision 14 Oct 2026) is that a user may see the history of an
 * object if and only if they may read that object. This class is that rule.
 *
 * It does not decide readability itself. It asks `ObjectReadAccess::readable()`,
 * which runs the same `ObjectService::find()` the object GET runs, with RBAC and
 * multitenancy on, so a grant, a schema rule, a register rule, a draft, an
 * archived or a deleted object mean here exactly what they mean on the object.
 * A caller who may not read the object gets null, which the controller answers
 * with the 404 the object GET gives, so the history route does not confirm that
 * an object exists to somebody who may not see it.
 *
 * Reading the object is not the same as reading every value it ever held. A
 * property hidden from this caller by a read rule, a `writeOnly` flag or the
 * object's lifecycle state is hidden on the object, and its old and new values
 * in the history would show it all the same. So every entry goes through
 * `HistoryEntryRedactor`, which applies the render path's property rules.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-history-of-one-object-is-readable-by-whoever-may-read-that-object
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-read-entries-are-shown-only-to-the-groups-named-for-them
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReadAccessInterface;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;

/**
 * Reads one object's audit trail on behalf of a non-admin reader of that object.
 */
class ObjectHistoryForReaders implements ObjectHistoryForReadersInterface {

	/**
	 * Filter and sort columns a reader may not use.
	 *
	 * `changed` holds the unfiltered payload, so filtering or sorting on it
	 * answers questions about values the reader may not see. `session`,
	 * `request` and `ip_address` are the fields the reader is not given.
	 *
	 * @var string[]
	 */
	private const READER_BLOCKED_COLUMNS = ['changed', 'session', 'request', 'ip_address'];

	/**
	 * The doelbinding verdicts of this request, by register and schema id.
	 *
	 * The scoped audit list reads many objects of one schema in one request,
	 * and the guard writes a refusal entry each time it refuses. One verdict
	 * per register and schema keeps that to one entry per request, and a
	 * refusal is thrown again for every further object of that schema.
	 *
	 * @var array<string, Throwable|null>
	 */
	private array $purposeVerdicts = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectReadAccessInterface $access       Decides readability exactly as the object GET does.
	 * @param ObjectHistoryServices     $services     Reads, redacts, resolves the register of the entries and runs the doelbinding guard.
	 * @param ReadEventVisibility       $readEvents   Whether this reader may see who read the object.
	 */
	public function __construct(
		private readonly ObjectReadAccessInterface $access,
		private readonly ObjectHistoryServices $services,
		private readonly ReadEventVisibility $readEvents,
	) {
	}//end __construct()

	/**
	 * One page of an object's history, or null when the caller may not read the object.
	 *
	 * The whole history of the object is read and filtered before it is paged,
	 * because a free-text search has to match what the reader is shown, not
	 * the stored payload: matched in SQL, `?_search=<value>` would tell a
	 * reader whether a hidden property ever held that value.
	 *
	 * @param ObjectRef $ref    The register and schema slug or id and the object id from the path.
	 * @param array     $params limit, offset, page, filters, sort and search, as the controller extracts them.
	 *
	 * @return array{results: array<int, array>, total: int, page: int|null, pages: float, limit: int, offset: int|null, readEventsVisible: bool}|null
	 *     The page, with whether read entries are shown to this caller, or null when the object is not readable for this caller.
	 *
	 * @throws PurposeRefusedException When the schema asks for a purpose and none usable was named.
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException When the identifier is a slug two objects of the register and schema hold.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-history-of-one-object-is-readable-by-whoever-may-read-that-object
	 */
	#[\Override]
	public function page(ObjectRef $ref, array $params): ?array {
		$object = $this->access->readableOrAmbiguous(register: (string)$ref->register, schema: (string)$ref->schema, id: $ref->id);
		if ($object === null) {
			return null;
		}

		$readable = $this->readerObject(object: $object);
		if ($readable === null) {
			return null;
		}

		$entries = $this->redactedTrail(query: $this->trailQuery(params: $params, objectUuid: $object->getUuid()), readable: $readable);

		return array_merge(
			$this->paged(entries: $entries, params: $params),
			['readEventsVisible' => $this->readEvents->maySeeReadEvents()]
		);
	}//end page()

	/**
	 * The trail query for one object: the reader's filters and sort, newest first by default.
	 *
	 * @param array  $params     The request's filters and sort.
	 * @param string $objectUuid The object whose history is read.
	 *
	 * @return ListQuery The unbounded query; paging happens after redaction.
	 */
	private function trailQuery(array $params, string $objectUuid): ListQuery {
		// The route's register and schema are the object's address now, not the history's:
		// entries from before a move carry the address they were written at.
		$filters = $this->readerColumns(columns: ($params['filters'] ?? []));
		unset($filters['register'], $filters['schema']);
		$filters['object_uuid'] = $objectUuid;

		$sort = $this->readerColumns(columns: ($params['sort'] ?? []));
		if ($sort === []) {
			$sort = ['created' => 'DESC'];
		}

		return ListQuery::unbounded(filters: $filters, sort: $sort);
	}//end trailQuery()

	/**
	 * The trail entries the query finds, redacted for the reader.
	 *
	 * @param ListQuery      $query    The trail query.
	 * @param ReadableObject $readable The object as its reader may see it.
	 *
	 * @return array<int, array> The entries the reader is given.
	 */
	private function redactedTrail(ListQuery $query, ReadableObject $readable): array {
		$rows    = $this->services->auditTrailMapper->findTrail(query: $query);
		$entries = $this->services->redactor->redact(rows: $rows, readable: $readable);

		// Who read the object is shown only to the groups named for it, and
		// dropped before paging so the totals count what the reader is given.
		return $this->readEvents->filter(entries: $entries);
	}//end redactedTrail()

	/**
	 * Entries of one object as its reader is given them, or null when the caller may not read it.
	 *
	 * For a caller that found the object some other way, such as the scoped
	 * audit list. The object is read again through the object GET's read path
	 * by its register, schema and uuid, so the organisation boundary, RBAC,
	 * drafts and deleted objects decide here as they do on the object, and the
	 * doelbinding guard and property redaction of page() apply. That read
	 * writes no `read` entry on the audit trail.
	 *
	 * @param ObjectEntity      $located The object the entries point at, as some lookup found it.
	 * @param array<AuditTrail> $rows    Entries of that object.
	 *
	 * @return array<int, array>|null The redacted entries in the order given, or null when not readable.
	 *
	 * @throws PurposeRefusedException When the schema asks for a purpose and none usable was named.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
	 */
	public function readerEntries(ObjectEntity $located, array $rows): ?array {
		$object = $this->readAgain(located: $located);
		if ($object === null) {
			return null;
		}

		$readable = $this->readerObject(object: $object);
		if ($readable === null) {
			return null;
		}

		return $this->services->redactor->redact(rows: $rows, readable: $readable);
	}//end readerEntries()

	/**
	 * The located object read again through the object GET's read path, by its register, schema and uuid.
	 *
	 * The access check writes no `read` audit entry: the caller is shown the
	 * object's history entries, not the object.
	 *
	 * @param ObjectEntity $located The object as some lookup found it.
	 *
	 * @return ObjectEntity|null The object, or null when it has no uuid, is not readable, or the read answers another object.
	 */
	private function readAgain(ObjectEntity $located): ?ObjectEntity {
		$uuid = self::uuidOf(object: $located);
		if ($uuid === null) {
			return null;
		}

		// The list shows history entries, not the object: deciding what it may
		// show writes no `read` entry (coordinator decision 6 Dec 2026, option (a)).
		$object = $this->access->readableUnlogged(
			register: (string)$located->getRegister(),
			schema: (string)$located->getSchema(),
			id: $uuid
		);
		if ($object === null || $object->getUuid() !== $uuid) {
			return null;
		}

		return $object;
	}//end readAgain()

	/**
	 * An object's uuid, or null when it has none.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string|null The uuid; null for a missing or empty one.
	 */
	private static function uuidOf(ObjectEntity $object): ?string {
		$uuid = $object->getUuid();
		if ($uuid === null || $uuid === '') {
			return null;
		}

		return $uuid;
	}//end uuidOf()

	/**
	 * A readable object with the schema its entries are redacted with, after the doelbinding guard.
	 *
	 * Every unknown hides: without the schema the property rules cannot be
	 * applied, and an unfiltered history is the leak this prevents. The guard
	 * runs after the read check, so a refusal never confirms an object the
	 * caller may not see.
	 *
	 * @param ObjectEntity $object An object the read check returned.
	 *
	 * @return ReadableObject|null The object and its schema, or null when the object's uuid, schema or register does not resolve.
	 *
	 * @throws PurposeRefusedException When the schema asks for a purpose and none usable was named.
	 */
	private function readerObject(ObjectEntity $object): ?ReadableObject {
		$objectUuid = self::uuidOf(object: $object);
		$schemaEntity = $this->access->schemaOf(object: $object);
		if ($objectUuid === null || $schemaEntity === null) {
			return null;
		}

		$registerEntity = $this->registerOf(object: $object);
		if ($registerEntity === null) {
			return null;
		}

		$this->enforcePurpose(register: $registerEntity, schema: $schemaEntity);

		return new ReadableObject(object: $object, schema: $schemaEntity);
	}//end readerObject()

	/**
	 * Run the doelbinding guard for the register and schema a route names, for an administrator's read.
	 *
	 * @param string $register The register slug, uuid or id from the path.
	 * @param string $schema   The schema slug, uuid or id from the path.
	 *
	 * @return void
	 *
	 * @throws PurposeRefusedException When the schema asks for a purpose and none usable was named.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	#[\Override]
	public function enforcePurposeOnRoute(string $register, string $schema): void {
		try {
			$registerEntity = $this->services->purpose->registerMapper->find($register, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return;
		}

		$schemaEntity = $this->schemaInRegister(register: $registerEntity, schema: $schema);
		if ($schemaEntity === null) {
			return;
		}

		$this->enforcePurpose(register: $registerEntity, schema: $schemaEntity);
	}//end enforcePurposeOnRoute()

	/**
	 * The schema of the register that a path segment names by id, uuid or slug, or null.
	 *
	 * Looked up among the register's own schemas, so a slug another register also uses
	 * never picks that register's schema.
	 *
	 * @param Register $register The register the route names.
	 * @param string   $schema   The schema slug, uuid or id from the path.
	 *
	 * @return Schema|null The schema.
	 */
	private function schemaInRegister(Register $register, string $schema): ?Schema {
		foreach ($register->getSchemas() as $schemaId) {
			$candidate = $this->schemaFor(schemaId: $schemaId);
			if ($candidate !== null && self::isNamed(candidate: $candidate, schema: $schema) === true) {
				return $candidate;
			}
		}

		return null;
	}//end schemaInRegister()

	/**
	 * The schema a register's schema entry points at, or null for an entry that is no id.
	 *
	 * @param mixed $schemaId One entry of the register's schema list.
	 *
	 * @return Schema|null The schema.
	 */
	private function schemaFor(mixed $schemaId): ?Schema {
		if (is_string($schemaId) === false && is_int($schemaId) === false) {
			return null;
		}

		return $this->access->schemaById(schemaId: $schemaId);
	}//end schemaFor()

	/**
	 * Whether the path's schema names this schema, by id, uuid or slug.
	 *
	 * @param Schema $candidate A schema of the register.
	 * @param string $schema    The schema slug, uuid or id from the path.
	 *
	 * @return bool True when it names the candidate.
	 */
	private static function isNamed(Schema $candidate, string $schema): bool {
		$names = [(string)$candidate->getId(), (string)$candidate->getUuid(), (string)$candidate->getSlug()];

		return in_array($schema, $names, true);
	}//end isNamed()

	/**
	 * Run the doelbinding guard once per register and schema in this request.
	 *
	 * @param Register $register The object's register.
	 * @param Schema   $schema   The object's schema.
	 *
	 * @return void
	 *
	 * @throws PurposeRefusedException When the schema asks for a purpose and none usable was named.
	 */
	private function enforcePurpose(Register $register, Schema $schema): void {
		$key = $register->getId() . ':' . $schema->getId();
		if (array_key_exists($key, $this->purposeVerdicts) === false) {
			try {
				$this->services->purpose->purposeGuard->enforce(register: $register, schema: $schema);
				$this->purposeVerdicts[$key] = null;
			} catch (Throwable $refusal) {
				$this->purposeVerdicts[$key] = $refusal;
			}
		}

		if ($this->purposeVerdicts[$key] !== null) {
			throw $this->purposeVerdicts[$key];
		}
	}//end enforcePurpose()

	/**
	 * Search and page the redacted entries.
	 *
	 * @param array<int, array> $entries The redacted entries.
	 * @param array             $params  limit, offset, page and search.
	 *
	 * @return array{results: array<int, array>, total: int, page: int|null, pages: float, limit: int, offset: int|null}
	 *     The page.
	 */
	private function paged(array $entries, array $params): array {
		$entries = $this->searched(entries: $entries, search: trim((string)($params['search'] ?? '')));

		$limit = max(1, (int)($params['limit'] ?? 20));
		$offset = max(0, (int)($params['offset'] ?? 0));
		$total = count($entries);

		return [
			'results' => array_slice($entries, $offset, $limit),
			'total' => $total,
			'page' => $params['page'] ?? null,
			'pages' => ceil($total / $limit),
			'limit' => $limit,
			'offset' => $params['offset'] ?? null,
		];
	}//end paged()

	/**
	 * The entries that match the search; all of them for an empty search.
	 *
	 * @param array<int, array> $entries The redacted entries.
	 * @param string            $search  The trimmed search term.
	 *
	 * @return array<int, array> The matching entries, as a list.
	 */
	private function searched(array $entries, string $search): array {
		if ($search === '') {
			return $entries;
		}

		return array_values(
			array_filter($entries, fn (array $entry): bool => $this->matches(entry: $entry, search: $search))
		);
	}//end searched()

	/**
	 * The register an object lives in, for the doelbinding guard.
	 *
	 * Resolved without RBAC: the read was already decided, and this lookup
	 * only reads the register's doelbinding annotation. A register that will
	 * not resolve answers null, which the caller turns into a refusal: a guard
	 * handed no register would skip a register-level annotation.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Register|null The register.
	 */
	private function registerOf(ObjectEntity $object): ?Register {
		$registerId = $object->getRegister();
		if ($registerId === null || $registerId === '') {
			return null;
		}

		try {
			return $this->services->purpose->registerMapper->find($registerId, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end registerOf()

	/**
	 * The rule on who may see read entries that this history applies.
	 *
	 * A list of many objects' entries applies the same rule as one object's history.
	 *
	 * @return ReadEventVisibility The rule.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-read-entries-are-shown-only-to-the-groups-named-for-them
	 */
	public function readEvents(): ReadEventVisibility {
		return $this->readEvents;
	}//end readEvents()

	/**
	 * Drop the filter or sort columns a reader may not use.
	 *
	 * @param array<string, mixed> $columns Column map from the request.
	 *
	 * @return array<string, mixed> The columns without the blocked ones.
	  *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
	 */
	public function readerColumns(array $columns): array {
		foreach (self::READER_BLOCKED_COLUMNS as $column) {
			unset($columns[$column]);
		}

		return $columns;
	}//end readerColumns()

	/**
	 * Whether a filtered entry matches a free-text search.
	 *
	 * Matched against the change set the reader is given, case-insensitively,
	 * so a search can only find what the reader can see.
	 *
	 * @param array  $entry  The filtered entry.
	 * @param string $search The search term.
	 *
	 * @return bool True when the term occurs in the entry's change set.
	  *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
	 */
	public function matches(array $entry, string $search): bool {
		$encoded = json_encode(($entry['changed'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if ($encoded === false) {
			return false;
		}

		return mb_stripos($encoded, $search) !== false;
	}//end matches()
}//end class
