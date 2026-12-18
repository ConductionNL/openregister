<?php

/**
 * OpenRegister ObjectSlugBackfillService
 *
 * Fills object slugs for the existing objects of one register and schema
 * that have none yet (#4037). Behind `occ openregister:backfill-slugs`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\MagicSlugStoreInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugDecision;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugWant;
use Psr\Log\LoggerInterface;

/**
 * Plans and applies a slug backfill for one register+schema table.
 *
 * The run only touches objects without a slug, oldest first; a stored slug
 * and every existing duplicate stay as they are (BC2). A set slug never
 * changes, also not after `objectSlugField` was switched: the backfill has no
 * rewrite mode (Robert Zondervan, 2026-10-23). Writes go straight to the slug
 * column: no per-object version bump, audit-trail entry or object event
 * (design D11); instead a run that changes at least one slug writes one
 * audit-trail entry with the old to new slugs. A second run changes nothing.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
 */
class ObjectSlugBackfillService implements ObjectSlugBackfillServiceInterface {

	/**
	 * Rows per page when reading the table.
	 */
	private const PAGE_SIZE = 500;

	/**
	 * Constructor.
	 *
	 * @param MagicSlugStoreInterface              $magicMapper Reads the magic table.
	 * @param ObjectSlugHandler        $slugHandler Candidate, suffix and collision rules.
	 * @param ObjectSlugBackfillWriter $writer      Writes a plan, evicts the cache and records the audit entry.
	 * @param LoggerInterface          $logger      Receives the duplicate warnings.
	 */
	public function __construct(
		private readonly MagicSlugStoreInterface $magicMapper,
		private readonly ObjectSlugHandler $slugHandler,
		private readonly ObjectSlugBackfillWriter $writer,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Check the schema, report the duplicates, plan the fill and write it unless dry.
	 *
	 * @param ObjectSlugBackfillRequest $request The run's register, schema (which must set `objectSlugField`) and
	 *                                           whether to plan only and write nothing.
	 *
	 * @return array{
	 *     duplicates: array<string, list<string>>,
	 *     plan: list<array{uuid: string, old: ?string, new: ?string}>,
	 *     summary: array{scanned: int, assigned: int, collisions: int, unchanged: int, duplicates: int, skipped: int}
	 * }
	 *         What was found and what was (or would be) written.
	 *
	 * @throws InvalidArgumentException When the schema has no `objectSlugField`.
	 * @throws \OCA\OpenRegister\Exception\SlugBackfillWriteException When a write chunk fails (earlier chunks stay written).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 */
	#[\Override]
	public function run(ObjectSlugBackfillRequest $request): array {
		$this->assertManaged(schema: $request->schema);

		$duplicates = $this->magicMapper->findDuplicateSlugs(register: $request->register, schema: $request->schema);
		$this->logDuplicates(request: $request, duplicates: $duplicates);

		$rows = $this->loadRows(register: $request->register, schema: $request->schema);
		$fill = $this->planFill(rows: $rows, request: $request);
		$plan = $fill['plan'];
		$summary = self::summaryOf(fill: $fill, counts: ['scanned' => count($rows), 'duplicates' => count($duplicates)]);
		$summary['skipped'] = $this->skippedOnWrite(
			request: $request,
			planned: new ObjectSlugChangeSet(register: $request->register, schema: $request->schema, changes: $plan, summary: $summary)
		);

		return ['duplicates' => $duplicates, 'plan' => $plan, 'summary' => $summary];
	}//end run()

	/**
	 * Write the planned slugs, unless the run is a dry run.
	 *
	 * @param ObjectSlugBackfillRequest $request The run's mode.
	 * @param ObjectSlugChangeSet       $planned The planned changes and the summary so far.
	 *
	 * @return int The rows the writer skipped; 0 on a dry run.
	 */
	private function skippedOnWrite(ObjectSlugBackfillRequest $request, ObjectSlugChangeSet $planned): int {
		if ($request->dryRun === true) {
			return 0;
		}

		return $this->writer->write(planned: $planned);
	}//end skippedOnWrite()

	/**
	 * Refuse a schema that does not set `objectSlugField`.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the schema has no `objectSlugField`.
	 */
	private function assertManaged(Schema $schema): void {
		if ($this->slugHandler->isManaged(schema: $schema) === false) {
			throw new InvalidArgumentException(
				sprintf('Schema %s has no objectSlugField; there is nothing to backfill', (string)($schema->getSlug() ?? $schema->getId()))
			);
		}
	}//end assertManaged()

	/**
	 * The run's summary: rows scanned, the fill's tallies, duplicates found, and none skipped yet.
	 *
	 * @param array{assigned: int, collisions: int, unchanged: int} $fill   The fill's tallies.
	 * @param array{scanned: int, duplicates: int}                  $counts The rows scanned and the duplicate slugs.
	 *
	 * @return array<string, int>
	 */
	private static function summaryOf(array $fill, array $counts): array {
		return [
			'scanned' => $counts['scanned'],
			'assigned' => $fill['assigned'],
			'collisions' => $fill['collisions'],
			'unchanged' => $fill['unchanged'],
			'duplicates' => $counts['duplicates'],
			'skipped' => 0,
		];
	}//end summaryOf()

	/**
	 * Warn about every slug more than one object holds already; they stay as they are.
	 *
	 * @param ObjectSlugBackfillRequest   $request    The run's register and schema.
	 * @param array<string, list<string>> $duplicates Slug => holder uuids.
	 *
	 * @return void
	 */
	private function logDuplicates(ObjectSlugBackfillRequest $request, array $duplicates): void {
		$where = self::scopeLabel(request: $request);
		$context = self::scopeContext(request: $request);
		foreach ($duplicates as $slug => $uuids) {
			$this->logger->warning(
				message: sprintf('[ObjectSlug] Duplicate slug "%s" in %s held by objects %s', $slug, $where, implode(', ', $uuids)),
				context: $context + ['slug' => $slug, 'uuids' => $uuids]
			);
		}
	}//end logDuplicates()

	/**
	 * The run's register and schema as a log message names them.
	 *
	 * @param ObjectSlugBackfillRequest $request The run's register and schema.
	 *
	 * @return string `register <slug> (<id>) / schema <slug> (<id>)`.
	 */
	private static function scopeLabel(ObjectSlugBackfillRequest $request): string {
		return sprintf(
			'register %s (%s) / schema %s (%s)',
			(string)$request->register->getSlug(),
			(string)$request->register->getId(),
			(string)$request->schema->getSlug(),
			(string)$request->schema->getId()
		);
	}//end scopeLabel()

	/**
	 * The log context every duplicate warning of the run shares.
	 *
	 * @param ObjectSlugBackfillRequest $request The run's register and schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function scopeContext(ObjectSlugBackfillRequest $request): array {
		return [
			'app' => 'openregister',
			'path' => 'backfill',
			'registerId' => $request->register->getId(),
			'schemaId' => $request->schema->getId(),
		];
	}//end scopeContext()

	/**
	 * Read every live row without a slug, oldest first (`_created`, then `_id`).
	 *
	 * The candidate is computed while each page is read and only the small
	 * {id, uuid, slug, created, candidate} tuple is kept, so a large table does
	 * not hold every object body in memory.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return list<array{id: int, uuid: string, slug: string|null, created: string|null, candidate: string|null}>
	 */
	private function loadRows(Register $register, Schema $schema): array {
		$rows = [];
		$afterId = 0;
		do {
			$result = $this->magicMapper->findSlugBackfillPage(
				register: $register,
				schema: $schema,
				afterId: $afterId,
				pageSize: self::PAGE_SIZE
			);
			array_push($rows, ...$this->candidateRows(pageRows: $result['rows'], schema: $schema));

			// Page on the rows the database returned, not on the convertible ones: a
			// row that could not be converted must not end the scan early. The cursor
			// moves past it too.
			$afterId = $result['lastId'];
		} while ($result['fetched'] === self::PAGE_SIZE);

		return self::oldestFirst(rows: $rows);
	}//end loadRows()

	/**
	 * The small {id, uuid, slug, created, candidate} tuple of each row of a page.
	 *
	 * @param array<int, array<string, mixed>> $pageRows The page's rows, with their object bodies.
	 * @param Schema                           $schema   The schema.
	 *
	 * @return list<array{id: int, uuid: string, slug: string|null, created: string|null, candidate: string|null}>
	 */
	private function candidateRows(array $pageRows, Schema $schema): array {
		$rows = [];
		foreach ($pageRows as $row) {
			$rows[] = [
				'id' => $row['id'],
				'uuid' => $row['uuid'],
				'slug' => $row['slug'],
				'created' => $row['created'] ?? null,
				'candidate' => $this->slugHandler->candidate(objectData: $row['object'], schema: $schema),
			];
		}

		return $rows;
	}//end candidateRows()

	/**
	 * Oldest first as the spec says: `_created`, then `_id`. A row without
	 * `_created` sorts after the dated ones, by `_id`.
	 *
	 * @param list<array{id: int, uuid: string, slug: string|null, created: string|null, candidate: string|null}> $rows The rows.
	 *
	 * @return list<array{id: int, uuid: string, slug: string|null, created: string|null, candidate: string|null}>
	 */
	private static function oldestFirst(array $rows): array {
		usort(
			$rows,
			static fn (array $a, array $b): int => [(int)($a['created'] === null), (string)$a['created'], $a['id']]
				<=> [(int)($b['created'] === null), (string)$b['created'], $b['id']]
		);

		return $rows;
	}//end oldestFirst()

	/**
	 * The slugs the table holds now, with their holders.
	 *
	 * Keyed case-folded, as bulk save does: on a case-insensitive collation
	 * `Hello-World` and `hello-world` are one slug (ObjectSlugHandler::foldKey()).
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return array<string, list<string>> Folded slug => holder uuids.
	 */
	private function takenSlugs(Register $register, Schema $schema): array {
		$taken = [];
		foreach ($this->magicMapper->findAllSlugs(register: $register, schema: $schema) as $held => $holders) {
			$key = $this->slugHandler->foldKey(slug: (string)$held);
			$taken[$key] = array_merge($taken[$key] ?? [], $holders);
		}

		return $taken;
	}//end takenSlugs()

	/**
	 * Give objects without a slug their candidate when it is free.
	 *
	 * Collisions are logged unless the run is a dry run.
	 *
	 * @param list<array{id: int, uuid: string, slug: string|null, created: string|null, candidate: string|null}> $rows Rows without a slug.
	 * @param ObjectSlugBackfillRequest $request The run's register, schema and mode.
	 *
	 * @return array{plan: list<array{uuid: string, old: ?string, new: ?string}>, assigned: int, collisions: int, unchanged: int}
	 */
	private function planFill(array $rows, ObjectSlugBackfillRequest $request): array {
		$scope = $request->scope();
		$taken = $this->takenSlugs(register: $request->register, schema: $request->schema);
		$fill = ['plan' => [], 'assigned' => 0, 'collisions' => 0, 'unchanged' => 0];
		foreach ($rows as $row) {
			$candidate = $row['candidate'];
			if ($candidate === null) {
				$fill['unchanged']++;
				continue;
			}

			$uuid = $row['uuid'];
			$slug = $this->slugHandler->decide(
				decision: new ObjectSlugDecision(
					want: new ObjectSlugWant(slug: $candidate, scope: $scope, objectUuid: $uuid, path: 'backfill'),
					holderOf: $this->holderOf(taken: $taken, uuid: $uuid),
					log: ($request->dryRun === false)
				)
			);
			if ($slug === null) {
				$fill['collisions']++;
				continue;
			}

			$taken[$this->slugHandler->foldKey(slug: $slug)][] = $uuid;
			$fill['plan'][] = ['uuid' => $uuid, 'old' => null, 'new' => $slug];
			$fill['assigned']++;
		}//end foreach

		return $fill;
	}//end planFill()

	/**
	 * The holder lookup for one object: the first other object holding a folded slug.
	 *
	 * Reads the run's taken map by reference, so slugs planned earlier in the run count.
	 *
	 * @param array  $taken Holder uuids per folded slug (by reference).
	 * @param mixed  $uuid  The object the slug is decided for.
	 *
	 * @return \Closure(string): ?string The lookup
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 */
	private function holderOf(array &$taken, mixed $uuid): \Closure {
		return function (string $wanted) use (&$taken, $uuid): ?string {
			foreach ($taken[$this->slugHandler->foldKey(slug: $wanted)] ?? [] as $holder) {
				if ($holder !== $uuid) {
					return $holder;
				}
			}

			return null;
		};
	}//end holderOf()
}//end class
