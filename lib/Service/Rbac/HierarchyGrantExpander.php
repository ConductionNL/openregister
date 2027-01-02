<?php

/**
 * A grant on a parent reaches its children (ledger row Q13.23).
 *
 * Somebody is invited to an object and cannot open the objects hanging under
 * it, so those get invited separately and the two invitations drift: the child
 * stays open to a person taken off the parent a year earlier. The register's
 * note on the consuming app says it plainly: `deelzaak|parentCase|subCase` over
 * dossiq's own guard returned 0, so nothing anywhere read the parent.
 *
 * WHY THE EXPANSION LIVES HERE, ON THE GRANT SET, AND NOT AT EACH DECISION.
 * {@see ObjectGrantResolver} is the ONE funnel every path takes: the per-object
 * check calls `isGranted()`, the two list emitters call `quotedGrantedUuids()`,
 * and both read the same map. Expanding the map itself is therefore the only
 * placement where a list and an object read CANNOT disagree — which is design
 * D-3's whole worry, and a worry worth having: the two are compiled by
 * different code into different languages, and a rule added to one of them has
 * gone missing from the other before.
 *
 * WHY IT IS A BOUNDED DESCENT AND NOT ONE RECURSIVE CTE. The spec's wording is
 * "a single recursive query", and this is `maxDepth` queries per hierarchical
 * schema per request rather than one. The intent behind that wording is
 * openregister ADR-009: NOT A WALK PER OBJECT IN A LIST. A descent by LEVEL
 * satisfies that exactly, because its cost is the depth of the tree and not the
 * size of the list, and a grant set is the handful of objects one person was
 * invited to. What it buys is portability: `WITH RECURSIVE` differs across the
 * four backends this app supports and cannot be exercised on all of them from
 * here, and an authorization resolver that is subtly wrong on one backend is a
 * disclosure on that backend. The honest trade is written down rather than
 * hidden behind the word "recursive".
 *
 * WHAT IT REFUSES TO DO. It never widens a verb (D-2): a descendant inherits
 * the ancestor's bitmask and nothing more, narrowed further when the schema
 * declares `inheritedVerbs`. It never overwrites a DIRECT grant: a grant
 * written on the object itself wins, because the existing most-specific-wins
 * resolution is what the spec keeps. A cycle and an over-deep chain both stop
 * with no grant added and a logged refusal (D-4), which is fail-closed: the
 * direction that hides an object is recoverable by asking, and the other one is
 * not.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Expands a grant set down every declared object hierarchy.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class HierarchyGrantExpander {

	/**
	 * The schema annotation that declares the parent edge.
	 *
	 * @var string
	 */
	public const ANNOTATION = Schema::HIERARCHY_ANNOTATION;

	/**
	 * The depth used when a declaration names none.
	 *
	 * @var integer
	 */
	public const DEFAULT_MAX_DEPTH = 5;

	/**
	 * The deepest a declaration may ask to go.
	 *
	 * A cap on the cap. `maxDepth` is authored per schema and the descent runs
	 * on every request that holds a grant, so an author who types 500 would
	 * otherwise buy five hundred queries per request for a tree nobody has.
	 *
	 * @var integer
	 */
	public const DEPTH_CEILING = 20;

	/**
	 * How many descendants one expansion may collect before it stops.
	 *
	 * Reached only by a tree far larger than the grant model is for. Stopping
	 * is fail-closed in the same direction as everything else here: the
	 * descendants past the bound are NOT granted, and the refusal is logged
	 * with the count so it can be read rather than guessed at.
	 *
	 * @var integer
	 */
	public const MAX_DESCENDANTS = 10000;

	/**
	 * Constructor.
	 *
	 * @param HierarchyDescender $descender Reads one level of children.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly HierarchyDescender $descender,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The hierarchy a schema declares, normalised, or null when it declares none.
	 *
	 * TWO SPELLINGS OF THE PARENT KEY ARE ACCEPTED, and that is deliberate
	 * rather than sloppy. This spec writes `parent`; dossiq shipped
	 * `parentField` in its own change before this one existed, and an
	 * annotation whose key is not the one the reader looks for is DROPPED IN
	 * SILENCE: dossiq would declare an edge, this resolver would report no
	 * inheritance, and nothing anywhere would say the declaration was never
	 * read. `parent` is canonical and wins where both are present.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array{parent: string, maxDepth: int, verbs: string[]}|null The declaration.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function declarationFor(Schema $schema): ?array {
		$parent = self::parentPropertyOf(schema: $schema);
		if ($parent === null) {
			return null;
		}

		$block = ($schema->getConfiguration() ?? [])[self::ANNOTATION];

		return [
			'parent' => $parent,
			'maxDepth' => $this->maxDepthOf(block: $block),
			'verbs' => $this->inheritedVerbsOf(block: $block),
		];
	}//end declarationFor()

	/**
	 * The parent property a schema's hierarchy names, or null when it declares none.
	 *
	 * Delegates to the stateless AccessDeclarationValidators::hierarchyParentOf(),
	 * the one reader of the annotation's parent key (see declarationFor() for
	 * why both `parent` and `parentField` exist).
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string|null The parent property, or null without a hierarchy.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-saved-view-can-present-hierarchical-records-as-a-tree
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function parentPropertyOf(Schema $schema): ?string {
		return AccessDeclarationValidators::hierarchyParentOf(schema: $schema);
	}//end parentPropertyOf()

	/**
	 * The authored depth bound: the default below one, never above the ceiling.
	 *
	 * @param array $block The hierarchy annotation.
	 *
	 * @return integer The depth bound.
	 */
	private function maxDepthOf(array $block): int {
		$declared = (int)($block['maxDepth'] ?? self::DEFAULT_MAX_DEPTH);
		if ($declared < 1) {
			$declared = self::DEFAULT_MAX_DEPTH;
		}

		return min($declared, self::DEPTH_CEILING);
	}//end maxDepthOf()

	/**
	 * The verbs an inherited grant is narrowed to, trimmed, blanks dropped.
	 *
	 * @param array $block The hierarchy annotation.
	 *
	 * @return string[] The verbs; empty means no narrowing.
	 */
	private function inheritedVerbsOf(array $block): array {
		$declaredVerbs = ($block['inheritedVerbs'] ?? null);
		if (is_array($declaredVerbs) === false) {
			return [];
		}

		$verbs = [];
		foreach ($declaredVerbs as $verb) {
			$verb = trim((string)$verb);
			if ($verb !== '') {
				$verbs[] = $verb;
			}
		}

		return $verbs;
	}//end inheritedVerbsOf()

	/**
	 * Expand a grant set with every descendant it reaches.
	 *
	 * @param array<string, int> $granted Object UUID => core permission bitmask.
	 * @param array<string, int>|null $seeds The grants that TRAVEL; null means all of them.
	 *
	 * @return array{granted: array<string, int>, sources: array<string, string>}
	 *         The expanded map, and where each inherited entry came from.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function expand(array $granted, ?array $seeds = null): array {
		// A grant marked as not inheritable still admits the object it was
		// written on, and simply does not seed the descent (ledger row 13.41).
		// `null` means every grant travels, which is what every caller written
		// before the flag existed meant.
		$seeds = ($seeds ?? $granted);

		$frontier = $this->frontierOf(seeds: $seeds);
		$descent = new HierarchyDescent(seen: [], granted: $granted, sources: []);

		foreach ($this->hierarchiesToDescend(granted: $granted, seeds: $seeds) as $hierarchy) {
			$descent = $this->freshDescent(frontier: $frontier, previous: $descent);
			$this->descend(run: new HierarchyInheritanceRun(hierarchy: $hierarchy, descent: $descent), frontier: $frontier);
		}

		return ['granted' => $descent->granted, 'sources' => $descent->sources];
	}//end expand()

	/**
	 * A fresh descent for the next hierarchy: its seen set and its descendant
	 * count start over, and it sees what the previous one granted.
	 *
	 * @param array<string, array{mask: int, root: string}> $frontier The seeded frontier.
	 * @param HierarchyDescent                              $previous The previous hierarchy's descent (or the direct grants).
	 *
	 * @return HierarchyDescent
	 */
	private function freshDescent(array $frontier, HierarchyDescent $previous): HierarchyDescent {
		return new HierarchyDescent(
			seen: $this->seenFrom(frontier: $frontier, granted: $previous->granted),
			granted: $previous->granted,
			sources: $previous->sources
		);
	}//end freshDescent()

	/**
	 * The hierarchies to descend, or none when nothing is granted, nothing travels, or they cannot be read.
	 *
	 * @param array<string, int> $granted The direct grants.
	 * @param array<string, int> $seeds   The grants that travel.
	 *
	 * @return array<int, array> The hierarchies.
	 */
	private function hierarchiesToDescend(array $granted, array $seeds): array {
		if (empty($granted) === true || empty($seeds) === true) {
			return [];
		}

		try {
			return $this->descender->hierarchicalTables();
		} catch (Throwable $e) {
			// No expansion rather than no grants: the caller's DIRECT grants
			// are unaffected by this failing, and withdrawing them would lock
			// people out of objects they were plainly invited to.
			$this->logUnreadableHierarchies(error: $e);
			return [];
		}
	}//end hierarchiesToDescend()

	/**
	 * Say that the hierarchical schemas could not be read, so no grant is inherited.
	 *
	 * @param Throwable $error Why the read failed.
	 *
	 * @return void
	 */
	private function logUnreadableHierarchies(Throwable $error): void {
		$this->logger->error(
			message: '[HierarchyGrantExpander] Could not read the hierarchical schemas; no grant is inherited this request',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'exception' => $error->getMessage(),
			]
		);
	}//end logUnreadableHierarchies()

	/**
	 * The frontier a descent starts from: every direct grant THAT TRAVELS.
	 *
	 * A descendant reached on a later level is expanded too, which is what
	 * makes the grandchild work, but only ever as the descendant of the root it
	 * came from.
	 *
	 * @param array<string, int> $seeds The grants that travel.
	 *
	 * @return array<string, array{mask: int, root: string}> The frontier.
	 */
	private function frontierOf(array $seeds): array {
		$frontier = [];
		foreach ($seeds as $uuid => $mask) {
			$frontier[$uuid] = ['mask' => $mask, 'root' => $uuid];
		}

		return $frontier;
	}//end frontierOf()

	/**
	 * Every object already decided: the frontier, then every other direct grant.
	 *
	 * Everything already granted is `seen`, travelling or not: a
	 * non-inheritable grant on an object still means the object is decided,
	 * and re-deciding it from an ancestor would put the very grant the flag
	 * was written to stop straight back.
	 *
	 * @param array<string, array{mask: int, root: string}> $frontier The seeded frontier.
	 * @param array<string, int>                            $granted  The grants so far.
	 *
	 * @return array<string, array{mask: int, root: string}> The seen map.
	 */
	private function seenFrom(array $frontier, array $granted): array {
		$seen = $frontier;
		foreach (array_keys($granted) as $uuid) {
			if (isset($seen[$uuid]) === false) {
				$seen[$uuid] = ['mask' => $granted[$uuid], 'root' => $uuid];
			}
		}

		return $seen;
	}//end seenFrom()

	/**
	 * Walk one hierarchy level by level from the frontier, up to its depth bound.
	 *
	 * @param HierarchyInheritanceRun $run      The hierarchy and the descent state, modified in place.
	 * @param array                   $frontier The seeded frontier.
	 *
	 * @return void
	 */
	private function descend(HierarchyInheritanceRun $run, array $frontier): void {
		for ($run->depth = 0; $run->depth < $run->hierarchy['maxDepth']; $run->depth++) {
			if (empty($frontier) === true) {
				break;
			}

			$next = $this->nextFrontier(run: $run, frontier: $frontier);
			if ($next === null) {
				break;
			}

			$frontier = $next;
		}//end for
	}//end descend()

	/**
	 * The frontier one level down, or null when the descent stops here.
	 *
	 * It stops when the level cannot be read, and when the descendant bound
	 * was passed: nothing below that point is inherited, and stopping there is
	 * the whole point of the bound.
	 *
	 * @param HierarchyInheritanceRun $run      The hierarchy and the descent state, modified in place.
	 * @param array                   $frontier The current frontier.
	 *
	 * @return array<string, array{mask: int, root: string}>|null The next frontier, or null.
	 */
	private function nextFrontier(HierarchyInheritanceRun $run, array $frontier): ?array {
		$run->frontier = $frontier;
		$children = $this->childrenOrNull(run: $run);
		if ($children === null) {
			return null;
		}

		return $this->absorbLevel(run: $run, children: $children);
	}//end nextFrontier()

	/**
	 * One level of children, or null when the level could not be read.
	 *
	 * A level that cannot be read stops the descent rather than skipping to the
	 * next one: the objects below it would otherwise be reached from nowhere.
	 *
	 * @param HierarchyInheritanceRun $run The hierarchy, the current frontier and the level, for the log.
	 *
	 * @return array<string, string>|null Child uuid => parent uuid, or null.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function childrenOrNull(HierarchyInheritanceRun $run): ?array {
		try {
			return $this->descender->childrenOf(
				level: new HierarchyLevel(table: $run->hierarchy['table'], parentColumn: $run->hierarchy['parentColumn']),
				parentUuids: array_keys($run->frontier)
			);
		} catch (Throwable $e) {
			$this->logUnreadableLevel(run: $run, error: $e);
			return null;
		}
	}//end childrenOrNull()

	/**
	 * Say that a level of the hierarchy could not be read, so the descent stops.
	 *
	 * @param HierarchyInheritanceRun $run   The hierarchy and the depth reached.
	 * @param Throwable               $error Why the read failed.
	 *
	 * @return void
	 */
	private function logUnreadableLevel(HierarchyInheritanceRun $run, Throwable $error): void {
		$this->logger->error(
			message: '[HierarchyGrantExpander] A level of the hierarchy could not be read; the descent stops here',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'schemaId' => $run->hierarchy['schemaId'],
				'depth' => $run->depth,
				'exception' => $error->getMessage(),
			]
		);
	}//end logUnreadableLevel()

	/**
	 * Absorb one level of children, returning the next frontier.
	 *
	 * @param HierarchyInheritanceRun $run      The hierarchy, the current frontier and what the descent decided so far.
	 * @param array<string, string>   $children Child uuid => parent uuid.
	 *
	 * @return array<string, array{mask: int, root: string}>|null The next frontier, or null when the bound was passed.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function absorbLevel(HierarchyInheritanceRun $run, array $children): array|null {
		$next = [];
		foreach ($children as $childUuid => $parentUuid) {
			$entry = $this->childEntry(run: $run, edge: [(string)$childUuid, (string)$parentUuid]);
			if ($entry === null) {
				return null;
			}

			if ($entry !== false) {
				$next[(string)$childUuid] = $entry;
			}
		}

		return $next;
	}//end absorbLevel()

	/**
	 * Admit one child under its parent's entry.
	 *
	 * @param HierarchyInheritanceRun $run  The hierarchy, the current frontier and what the descent decided so far.
	 * @param array{string, string}   $edge The child uuid and its parent's uuid.
	 *
	 * @return array{mask: int, root: string}|false|null The child's entry; false when the child is skipped (seen before,
	 *                                                   or its parent is not on the frontier); null when the bound was passed.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function childEntry(HierarchyInheritanceRun $run, array $edge): array|false|null {
		[$childUuid, $parentUuid] = $edge;
		if ($this->loggedRevisit(run: $run, childUuid: $childUuid) === true) {
			return false;
		}

		if ($this->passesTheBound(run: $run) === true) {
			return null;
		}

		if (isset($run->frontier[$parentUuid]) === false) {
			return false;
		}

		$entry = $this->inheritedEntry(run: $run, from: $run->frontier[$parentUuid]);
		$run->admit(childUuid: $childUuid, entry: $entry);

		return $entry;
	}//end childEntry()

	/**
	 * Whether the descent resolved this child before; a revisit is logged, because it means a cycle or a shared child.
	 *
	 * @param HierarchyInheritanceRun $run       The hierarchy and what the descent decided so far.
	 * @param string                  $childUuid The child.
	 *
	 * @return bool True when the child was seen before (and the revisit was logged).
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function loggedRevisit(HierarchyInheritanceRun $run, string $childUuid): bool {
		if (isset($run->descent->seen[$childUuid]) === false) {
			return false;
		}

		$this->logRevisit(hierarchy: $run->hierarchy, childUuid: $childUuid);

		return true;
	}//end loggedRevisit()

	/**
	 * Count one more descendant, and log and report when that passes the bound.
	 *
	 * @param HierarchyInheritanceRun $run The hierarchy being descended and its state, modified in place.
	 *
	 * @return bool True when the descendant bound is now passed.
	 */
	private function passesTheBound(HierarchyInheritanceRun $run): bool {
		$descent = $run->descent;
		$descent->added++;
		if ($descent->added <= self::MAX_DESCENDANTS) {
			return false;
		}

		$this->logBoundPassed(run: $run);
		return true;
	}//end passesTheBound()

	/**
	 * Say that the descent passed its descendant bound.
	 *
	 * @param HierarchyInheritanceRun $run The hierarchy being descended.
	 *
	 * @return void
	 */
	private function logBoundPassed(HierarchyInheritanceRun $run): void {
		$this->logger->warning(
			message: '[HierarchyGrantExpander] The descent passed its descendant bound; nothing below this point is inherited',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'schemaId' => $run->hierarchy['schemaId'],
				'bound' => self::MAX_DESCENDANTS,
			]
		);
	}//end logBoundPassed()

	/**
	 * A child's frontier entry: the parent's mask narrowed by the hierarchy's verbs, under the parent's root.
	 *
	 * @param HierarchyInheritanceRun        $run  The hierarchy being descended.
	 * @param array{mask: int, root: string} $from The parent's frontier entry.
	 *
	 * @return array{mask: int, root: string} The child's frontier entry.
	 */
	private function inheritedEntry(HierarchyInheritanceRun $run, array $from): array {
		return ['mask' => $this->narrow(mask: $from['mask'], verbs: $run->hierarchy['verbs']), 'root' => $from['root']];
	}//end inheritedEntry()

	/**
	 * Note that the parent chain returned to an object already resolved.
	 *
	 * A cycle, or a diamond. Either way this object has already been decided
	 * and re-deciding it is how a walk never ends. A CYCLE ADDS NOTHING: the
	 * object keeps whatever grant it already had, which for an object nobody
	 * was invited to is none at all.
	 *
	 * @param array{table: string, parentColumn: string, maxDepth: int, verbs: string[], schemaId: int} $hierarchy One declaration, resolved.
	 * @param string $childUuid The object reached a second time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function logRevisit(array $hierarchy, string $childUuid): void {
		$this->logger->info(
			message: '[HierarchyGrantExpander] The parent chain returns to an object already resolved; that branch grants nothing further',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'schemaId' => $hierarchy['schemaId'],
				'object' => $childUuid,
				'reason' => 'cycle-or-revisit',
			]
		);
	}//end logRevisit()

	/**
	 * The ancestor's bitmask, narrowed by what the schema lets travel down.
	 *
	 * The verb NEVER GROWS (D-2), which costs nothing to enforce here because
	 * the mask is copied rather than recomputed. What this adds is the
	 * narrowing: a schema that declares `inheritedVerbs: ["read"]` sends read
	 * down a chain whose root also carries update, and the update stays at the
	 * root. A schema declaring none sends the ancestor's mask unchanged.
	 *
	 * @param integer $mask The ancestor's bitmask.
	 * @param string[] $verbs The verbs the schema lets travel down, or [].
	 *
	 * @return integer The narrowed bitmask.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function narrow(int $mask, array $verbs): int {
		if (empty($verbs) === true) {
			return $mask;
		}

		$allowed = 0;
		foreach ($verbs as $verb) {
			$bit = PermissionBit::forAction(action: $verb);
			if ($bit !== null) {
				$allowed |= $bit;
			}
		}

		return ($mask & $allowed);
	}//end narrow()
}//end class
