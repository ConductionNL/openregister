<?php

/**
 * The slugs one backfill run gives the objects that have none.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use Closure;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugDecision;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugScope;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugWant;

/**
 * For {@see ObjectSlugBackfillService}: gives each row its candidate when it is free, oldest
 * first, counting slugs planned earlier in the run as taken. Collisions are logged unless
 * the run is a dry run.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
 */
final class ObjectSlugFillPlan {

	/**
	 * Holder uuids per case-folded slug, including the slugs planned so far.
	 *
	 * @var array<string, list<string>>
	 */
	private array $taken = [];

	/**
	 * The plan and its counts.
	 *
	 * @var array{plan: list<array{uuid: string, old: ?string, new: ?string}>, assigned: int, collisions: int, unchanged: int}
	 */
	private array $fill = ['plan' => [], 'assigned' => 0, 'collisions' => 0, 'unchanged' => 0];

	/**
	 * The run's slug scope, read once.
	 *
	 * @var ObjectSlugScope
	 */
	private readonly ObjectSlugScope $scope;

	/**
	 * Constructor.
	 *
	 * @param ObjectSlugHandler         $slugHandler Decides and folds slugs.
	 * @param ObjectSlugBackfillRequest $request     The run's register, schema and mode.
	 */
	public function __construct(
		private readonly ObjectSlugHandler $slugHandler,
		private readonly ObjectSlugBackfillRequest $request,
	) {
		$this->scope = $request->scope();
	}//end __construct()

	/**
	 * Give objects without a slug their candidate when it is free.
	 *
	 * @param list<array<string, mixed>>  $rows  Rows without a slug: id, uuid, slug, created, candidate.
	 * @param array<string, list<string>> $taken Folded slug => holder uuids, as the table holds them now.
	 *
	 * @return array{plan: list<array{uuid: string, old: ?string, new: ?string}>, assigned: int, collisions: int, unchanged: int}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 */
	public function over(array $rows, array $taken): array {
		$this->taken = $taken;
		foreach ($rows as $row) {
			$this->place(row: $row);
		}

		return $this->fill;
	}//end over()

	/**
	 * Plan one row: unchanged without a candidate, a collision when it is held, assigned otherwise.
	 *
	 * @param array<string, mixed> $row The row: id, uuid, slug, created, candidate.
	 *
	 * @return void
	 */
	private function place(array $row): void {
		if ($row['candidate'] === null) {
			$this->fill['unchanged']++;
			return;
		}

		$slug = $this->decide(candidate: $row['candidate'], uuid: $row['uuid']);
		if ($slug === null) {
			$this->fill['collisions']++;
			return;
		}

		$this->taken[$this->slugHandler->foldKey(slug: $slug)][] = $row['uuid'];
		$this->fill['plan'][] = ['uuid' => $row['uuid'], 'old' => null, 'new' => $slug];
		$this->fill['assigned']++;
	}//end place()

	/**
	 * The slug the handler gives one object, or null on a collision.
	 *
	 * @param string $candidate The object's candidate slug.
	 * @param mixed  $uuid      The object.
	 *
	 * @return string|null The slug.
	 */
	private function decide(string $candidate, mixed $uuid): ?string {
		return $this->slugHandler->decide(
			decision: new ObjectSlugDecision(
				want: new ObjectSlugWant(slug: $candidate, scope: $this->scope, objectUuid: $uuid, path: 'backfill'),
				holderOf: $this->holderOf(uuid: $uuid),
				log: ($this->request->dryRun === false)
			)
		);
	}//end decide()

	/**
	 * The holder lookup for one object: the first other object holding a folded slug.
	 *
	 * Reads the run's taken map, so slugs planned earlier in the run count.
	 *
	 * @param mixed $uuid The object the slug is decided for.
	 *
	 * @return Closure(string): ?string The lookup
	 */
	private function holderOf(mixed $uuid): Closure {
		return function (string $wanted) use ($uuid): ?string {
			foreach ($this->taken[$this->slugHandler->foldKey(slug: $wanted)] ?? [] as $holder) {
				if ($holder !== $uuid) {
					return $holder;
				}
			}

			return null;
		};
	}//end holderOf()
}//end class
