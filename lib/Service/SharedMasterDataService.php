<?php

/**
 * Shared master data: one code list, several legal entities, no copies.
 *
 * WHY THIS EXISTS. A gemeenschappelijke regeling is several legal entities
 * sharing one back office. Each keeps its own records and its own
 * responsibility, and they share the code lists, the case types and the
 * parties. OpenRegister separated tenants well and shared nothing, so each
 * entity kept its own copy of the same code list, and a copy is wrong within a
 * year. Odoo's answer is cited in the corpus as `res_company.py, company_id on
 * every model`: records separated, master data shared.
 *
 * THE SHARE IS A DECLARED READ, NOT A COPY AND NOT A SECOND TENANCY (design
 * D-1). The holder is the `organisation` column the row already carries. The
 * consumers are the new `shared_with` list. Reading a shared row goes through
 * the SAME tenant-scoped query path as reading your own, widened by exactly the
 * holders you were declared a consumer of. So the organisation UUID is still
 * the only tenant key (ADR-002), and there is no second discriminator to drift.
 *
 * 🔴 THIS CLASS READS THE TWO TABLES DIRECTLY, AND THAT IS DELIBERATE. It is
 * the rule the tenant filter is widened BY, so it cannot itself be subject to
 * that filter: asking RegisterMapper::findAll() which registers are shared with
 * me would apply the org filter first and answer "none", every time, silently.
 * Going through the mappers would also close a dependency cycle
 * (RegisterMapper -> this -> RegisterMapper). Two columns, read raw.
 *
 * 🔑 THE WIDENING IS SCOPED TO THE DECLARED RESOURCE, NEVER TO THE HOLDER. A
 * consumer of one code list does not become able to read everything the holder
 * owns. Each magic table is one register+schema pair, so widening the org set
 * inside a query against that table widens exactly that pair and nothing else;
 * {@see holdersForResource()} is what decides whether it applies at all.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Exception\SharedMasterDataWriteException;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;
use WeakMap;

/**
 * Resolves, and enforces, shared master data declarations across organisations.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 */
class SharedMasterDataService implements SharedMasterDataServiceInterface {

	/**
	 * Every declared share, per table, read once per request and per connection.
	 *
	 * Shared by every resolver on the same connection: each tenancy-aware
	 * mapper builds a resolver of its own, so a per-instance memo read the
	 * same two tables once per mapper, and a declaration written through one
	 * mapper stayed cached in the others. Keyed weakly on the connection, so a
	 * resolver on another connection (a test double) never sees these rows.
	 *
	 * Shape: connection => table => list of ['id' => int, 'holder' => string, 'consumers' => string[], 'title' => ?string].
	 *
	 * @var WeakMap<IDBConnection, array<string, array<int, array{id: int, holder: string, consumers: array<int, string>, title: ?string}>>>|null
	 */
	private static ?WeakMap $declarationMemo = null;

	/**
	 * Build the resolver.
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Forget the cached declarations.
	 *
	 * Called after a declaration is written, so the same request cannot read a
	 * share it just removed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	#[\Override]
	public function clearCache(): void {
		self::$declarationMemo ??= new WeakMap();
		unset(self::$declarationMemo[$this->db]);

	}//end clearCache()

	/**
	 * Read every shared master data declaration, once per request.
	 *
	 * A row with no `shared_with` value, an empty list, or a value that is not
	 * a JSON list of strings, declares nothing. Nothing is not an error: the
	 * overwhelming majority of rows are exactly that, and an instance that has
	 * never heard of this feature must cost nothing to read.
	 *
	 * @return array<string, array<int, array{id: int, holder: string, consumers: array<int, string>, title: ?string}>> Declarations per table.
	 */
	private function declarations(): array {
		self::$declarationMemo ??= new WeakMap();
		$memoised = (self::$declarationMemo[$this->db] ?? null);
		if ($memoised !== null) {
			return $memoised;
		}

		$declarations = [
			self::REGISTERS => $this->readDeclarations(table: self::REGISTERS),
			self::SCHEMAS => $this->readDeclarations(table: self::SCHEMAS),
		];
		self::$declarationMemo[$this->db] = $declarations;

		return $declarations;

	}//end declarations()

	/**
	 * Read one table's declarations.
	 *
	 * Fails SOFT, and that is the correct direction here: this method only ever
	 * WIDENS what a caller may read, so an unreadable declaration table costs a
	 * consumer its shared rows and can never hand anybody a row they were not
	 * declared a consumer of. The refusal path ({@see assertWritable()}) is a
	 * different method for the same reason — it must fail closed, and it does,
	 * because an empty declaration set means "held by you", not "shared".
	 *
	 * @param string $table Either {@see REGISTERS} or {@see SCHEMAS}.
	 *
	 * @return array<int, array{id: int, holder: string, consumers: array<int, string>, title: ?string}> The declarations.
	 */
	private function readDeclarations(string $table): array {
		try {
			$result = $this->declarationsQuery(table: $table)->executeQuery();
			$rows = $this->declarationsOf(result: $result);
			$result->closeCursor();
		} catch (Throwable $e) {
			// An instance that has not run the migration yet has no column, and
			// that is the common case on the first request after an upgrade.
			// Declaring nothing is the right answer, not a 500.
			return [];
		}//end try

		return $rows;

	}//end readDeclarations()

	/**
	 * The query for the rows of a table that declare a share.
	 *
	 * @param string $table The table.
	 *
	 * @return IQueryBuilder
	 */
	private function declarationsQuery(string $table): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'title', 'organisation', 'shared_with')
			->from($table)
			->where($qb->expr()->isNotNull('shared_with'));

		return $qb;
	}//end declarationsQuery()

	/**
	 * The usable declarations among a result's rows, in row order.
	 *
	 * @param IResult $result The query result.
	 *
	 * @return array<int, array{id: int, holder: string, consumers: array<int, string>, title: string}>
	 */
	private function declarationsOf(IResult $result): array {
		$rows = [];
		while (($row = $result->fetch()) !== false) {
			$declaration = $this->parseRow(row: $row);
			if ($declaration !== null) {
				$rows[] = $declaration;
			}
		}

		return $rows;
	}//end declarationsOf()

	/**
	 * Turn one database row into a declaration, or into null when it declares nothing.
	 *
	 * @param array<string, mixed> $row The raw row.
	 *
	 * @return array{id: int, holder: string, consumers: array<int, string>, title: ?string}|null The declaration.
	 */
	private function parseRow(array $row): ?array {
		$holder = self::holderOf(row: $row);
		$consumers = $this->consumersOf(row: $row, holder: $holder);
		if ($consumers === []) {
			return null;
		}

		return [
			'id' => (int)($row['id'] ?? 0),
			'holder' => $holder,
			'consumers' => $consumers,
			'title' => $this->titleOf(row: $row),
		];

	}//end parseRow()

	/**
	 * The organisation a row belongs to.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string|null Null when the row has no holder.
	 */
	private static function holderOf(array $row): ?string {
		$holder = ($row['organisation'] ?? null);
		if (is_string($holder) === false || $holder === '') {
			return null;
		}

		return $holder;
	}//end holderOf()

	/**
	 * The organisations a row is shared with.
	 *
	 * A row with no holder is not shared BY anyone, so it cannot be
	 * shared WITH anyone either. Treating it as shared would make an
	 * org-less legacy row readable across every tenant at once.
	 *
	 * @param array<string, mixed> $row    The row.
	 * @param string|null          $holder The organisation the row belongs to.
	 *
	 * @return array<int, string> The consumers, none for a row without a holder.
	 */
	private function consumersOf(array $row, ?string $holder): array {
		if ($holder === null) {
			return [];
		}

		return $this->parseConsumers(raw: ($row['shared_with'] ?? null), holder: $holder);
	}//end consumersOf()

	/**
	 * The row's title, when it is a string.
	 *
	 * @param array<string, mixed> $row The raw row.
	 *
	 * @return string|null The title.
	 */
	private function titleOf(array $row): ?string {
		$title = ($row['title'] ?? null);
		if (is_string($title) === false) {
			return null;
		}

		return $title;

	}//end titleOf()

	/**
	 * Read the consumer list out of one raw `shared_with` value.
	 *
	 * Everything that is not a non-empty string is dropped rather than
	 * rejected: a declaration is a list of organisation UUIDs, and anything
	 * else in it is noise somebody wrote by hand. The HOLDER is dropped too,
	 * because a row that names its own holder as a consumer declares nothing,
	 * and reading it literally would refuse the holder's own writes. That is
	 * the feature locking out the only organisation entitled to change the
	 * data.
	 *
	 * @param mixed $raw The raw column value.
	 * @param string $holder The holding organisation UUID.
	 *
	 * @return array<int, string> The consumer UUIDs, deduplicated.
	 */
	private function parseConsumers(mixed $raw, string $holder): array {
		if (is_string($raw) === false || trim($raw) === '') {
			return [];
		}

		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_values(array_unique($this->consumerUuids(decoded: $decoded, holder: $holder)));

	}//end parseConsumers()

	/**
	 * The non-empty string entries of a decoded consumer list, other than the holder.
	 *
	 * @param array  $decoded The decoded `shared_with` value.
	 * @param string $holder  The holding organisation UUID.
	 *
	 * @return array<int, string> The consumer UUIDs, in order, duplicates kept.
	 */
	private function consumerUuids(array $decoded, string $holder): array {
		$consumers = [];
		foreach ($decoded as $consumer) {
			if (is_string($consumer) === true && $consumer !== '' && $consumer !== $holder) {
				$consumers[] = $consumer;
			}
		}

		return $consumers;

	}//end consumerUuids()

	/**
	 * The ids in one table that the given organisations may read through a share.
	 *
	 * Only rows they do NOT already hold: a holder reads its own rows through
	 * the ordinary organisation filter, and adding them here would double a
	 * predicate for no gain.
	 *
	 * @param string $table Either {@see REGISTERS} or {@see SCHEMAS}.
	 * @param array<int, string> $consumerOrgUuids The reading organisation and its parents.
	 *
	 * @return array<int, int> The row ids.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	#[\Override]
	public function sharedIds(string $table, array $consumerOrgUuids): array {
		if ($consumerOrgUuids === []) {
			return [];
		}

		$ids = [];
		foreach (($this->declarations()[$table] ?? []) as $declaration) {
			if (in_array($declaration['holder'], $consumerOrgUuids, true) === true) {
				continue;
			}

			if (array_intersect($declaration['consumers'], $consumerOrgUuids) !== []) {
				$ids[] = $declaration['id'];
			}
		}

		return array_values(array_unique($ids));

	}//end sharedIds()

	/**
	 * The holder organisations whose OBJECT rows the reader may see in one register+schema pair.
	 *
	 * This is the object-data half. Each magic table holds exactly one
	 * register+schema pair, so a widening resolved here applies to that pair and
	 * to nothing else the holder owns — which is the whole isolation argument
	 * for doing it this way rather than adding holder UUIDs to the tenant set
	 * globally.
	 *
	 * A share declared on EITHER the register or the schema admits the pair.
	 * Declaring it on the register is how a whole code list is shared;
	 * declaring it on the schema is how one case type or party definition is
	 * shared across the registers that carry it.
	 *
	 * @param DeclaredPair       $pair             The register and schema being read, each when known.
	 * @param array<int, string> $consumerOrgUuids The reading organisation and its parents.
	 *
	 * @return array<int, string> The holder organisation UUIDs to widen by.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	#[\Override]
	public function holdersForResource(DeclaredPair $pair, array $consumerOrgUuids): array {
		// The register first, then the schema; an unknown one asks nothing.
		return $this->holdersAcross(
			idsByTable: [self::REGISTERS => $pair->registerId, self::SCHEMAS => $pair->schemaId],
			consumerOrgUuids: $consumerOrgUuids
		);
	}//end holdersForResource()

	/**
	 * The holders the reader consumes across the given rows, deduplicated in order.
	 *
	 * No reading organisation consumes nothing, and asks nothing.
	 *
	 * @param array<string, integer|null> $idsByTable       The row id per table; null when not known.
	 * @param array<int, string>          $consumerOrgUuids The reading organisation and its parents.
	 *
	 * @return array<int, string> The holder organisation UUIDs.
	 */
	private function holdersAcross(array $idsByTable, array $consumerOrgUuids): array {
		if ($consumerOrgUuids === []) {
			return [];
		}

		$holders = [];
		foreach ($idsByTable as $table => $id) {
			if ($id !== null) {
				$holders = array_merge(
					$holders,
					$this->holdersOf(row: new DeclaredRow(table: $table, id: $id), consumerOrgUuids: $consumerOrgUuids)
				);
			}
		}

		return array_values(array_unique($holders));

	}//end holdersAcross()

	/**
	 * The holder of one row, when the given organisations consume it.
	 *
	 * @param DeclaredRow        $row              The register or schema row.
	 * @param array<int, string> $consumerOrgUuids The reading organisation and its parents.
	 *
	 * @return array<int, string> Zero or one holder UUID.
	 */
	private function holdersOf(DeclaredRow $row, array $consumerOrgUuids): array {
		$declaration = $this->consumedDeclaration(row: $row, orgUuids: $consumerOrgUuids);

		if ($declaration === null) {
			return [];
		}

		return [$declaration['holder']];

	}//end holdersOf()

	/**
	 * The declaration for one row, but only when the given organisations CONSUME it.
	 *
	 * One lookup behind both the read widening and the write refusal, so the two
	 * cannot drift into disagreeing about who is a consumer. They asked the same
	 * three questions in the same order in two places before this existed, which
	 * is exactly the shape that drifts.
	 *
	 * Returns null in all three of the cases that are not a consumed share: the
	 * row carries no declaration, the caller HOLDS it (the ordinary organisation
	 * filter already lets them read it, and it must keep letting them write it),
	 * or the caller was never named a consumer.
	 *
	 * @param DeclaredRow        $row      The register or schema row.
	 * @param array<int, string> $orgUuids The acting organisation and its parents.
	 *
	 * @return array{id: int, holder: string, consumers: array<int, string>, title: ?string}|null The declaration.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	private function consumedDeclaration(DeclaredRow $row, array $orgUuids): ?array {
		foreach (($this->declarations()[$row->table] ?? []) as $declaration) {
			if ($declaration['id'] !== $row->id) {
				continue;
			}

			if ($this->isConsumedBy(declaration: $declaration, orgUuids: $orgUuids) === false) {
				return null;
			}

			return $declaration;
		}//end foreach

		return null;

	}//end consumedDeclaration()

	/**
	 * Whether the organisations consume, rather than hold, a declaration.
	 *
	 * @param array{id: int, holder: string, consumers: array<int, string>, title: ?string} $declaration The declaration.
	 * @param array<int, string>                                                           $orgUuids    The organisations.
	 *
	 * @return bool False when they hold it or were never named a consumer.
	 */
	private function isConsumedBy(array $declaration, array $orgUuids): bool {
		if (in_array($declaration['holder'], $orgUuids, true) === true) {
			return false;
		}

		return array_intersect($declaration['consumers'], $orgUuids) !== [];

	}//end isConsumedBy()

	/**
	 * Refuse a write to shared master data the acting organisation only consumes.
	 *
	 * Design D-2: read-only to the consumer is a property of the resolution, not
	 * of the user interface. This is the write path, so this is where the
	 * refusal belongs, and the message names the holder so the caller knows who
	 * to ask rather than only that they were told no.
	 *
	 * No acting organisation consumes nothing, and a row whose id is not known
	 * asks nothing; neither is refused here.
	 *
	 * @param DeclaredRow        $row            The register or schema row being written.
	 * @param array<int, string> $activeOrgUuids The acting organisation and its parents.
	 *
	 * @return void
	 *
	 * @throws SharedMasterDataWriteException When the acting organisation only consumes the row.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	#[\Override]
	public function assertWritable(DeclaredRow $row, array $activeOrgUuids): void {
		$declaration = null;
		if ($row->id !== null && $activeOrgUuids !== []) {
			$declaration = $this->consumedDeclaration(row: $row, orgUuids: $activeOrgUuids);
		}

		if ($declaration === null) {
			return;
		}

		throw new SharedMasterDataWriteException(
			holderUuid: $declaration['holder'],
			holderName: $this->holderName(uuid: $declaration['holder']),
			resourceType: $this->resourceTypeOf(table: $row->table),
			resourceTitle: $declaration['title']
		);
	}//end assertWritable()

	/**
	 * The resource type a refusal names for a table.
	 *
	 * @param string $table Either {@see REGISTERS} or {@see SCHEMAS}.
	 *
	 * @return string `schema` for the schemas table, `register` otherwise.
	 */
	private function resourceTypeOf(string $table): string {
		if ($table === self::SCHEMAS) {
			return 'schema';
		}

		return 'register';

	}//end resourceTypeOf()

	/**
	 * The name of a holding organisation, for a refusal message only.
	 *
	 * Reads the organisations table directly and tolerates failure: a refusal
	 * whose message falls back to the UUID is still a refusal, and a lookup
	 * failure must never turn a clean 403 into a 500.
	 *
	 * @param string $uuid The organisation UUID.
	 *
	 * @return string|null The name, or null when it could not be read.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	public function holderName(string $uuid): ?string {
		// Not memoised, deliberately. This is reached only when a write is
		// ALREADY being refused, which is a rare path, and a cache that exists
		// to save a query nobody makes twice is a cache that only adds a way to
		// be stale.
		try {
			$result = $this->holderNameQuery(uuid: $uuid)->executeQuery();
			$name = $result->fetchOne();
			$result->closeCursor();
		} catch (Throwable $e) {
			return null;
		}

		if (is_string($name) === false || $name === '') {
			return null;
		}

		return $name;

	}//end holderName()

	/**
	 * The query for the name of an organisation.
	 *
	 * @param string $uuid The organisation uuid.
	 *
	 * @return IQueryBuilder
	 */
	private function holderNameQuery(string $uuid): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('name')
			->from('openregister_organisations')
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid, IQueryBuilder::PARAM_STR)))
			->setMaxResults(1);

		return $qb;
	}//end holderNameQuery()
}//end class
