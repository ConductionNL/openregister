<?php

/**
 * OpenRegister Organisation Merge Chain
 *
 * Follows the merge chain of a merged-away organisation to the survivor.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db;

use Closure;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use Psr\Log\LoggerInterface;

/**
 * Resolves the organisation that is authoritative today for a possibly merged-away one.
 *
 * Built by OrganisationMapper, which hands in its own lookup (findByUuid) as a closure.
 */
class OrganisationMergeChain {

	/**
	 * Maximum merge hops followed before the chain is treated as a data defect.
	 *
	 * @var int
	 */
	private const MAX_MERGE_HOPS = 16;

	/**
	 * OrganisationMergeChain constructor
	 *
	 * @param LoggerInterface $logger     Logger interface
	 * @param Closure         $findByUuid Loads an organisation by uuid, throwing when it does not exist
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly Closure $findByUuid,
	) {
	}//end __construct()

	/**
	 * Follow a merge chain to the organisation that is authoritative today
	 *
	 * The walk is bounded and cycle-guarded: on a cycle or an unresolvable link this
	 * returns the LAST UUID it could actually load, never null and never a UUID it did
	 * not verify. A chain longer than MAX_MERGE_HOPS is a data defect, not a deep
	 * hierarchy. At the end of the chain, or on a cycle (A merged into B merged into
	 * A), it stops on the current node rather than looping, so the caller gets a real,
	 * loadable tenant.
	 *
	 * @param string $organisationUuid The (possibly merged-away) organisation UUID
	 *
	 * @return string The UUID of the surviving organisation
	 */
	public function resolve(string $organisationUuid): string {
		$current = $organisationUuid;
		$seen    = [$current => true];
		for ($hop = 0; $hop < self::MAX_MERGE_HOPS; $hop++) {
			$next = $this->findMergeSuccessor(current: $current);
			// The end of the chain, a cycle (A merged into B merged into A), or a link to an
			// organisation that cannot be loaded (null): stop on a node that was verified.
			if ($next === null || $next === '' || isset($seen[$next]) === true) {
				return $this->mergeWalkEnd(next: $next, seen: $seen);
			}

			$seen[$next] = true;
			$current = $next;
		}

		// The last hop named a successor it never loaded; hand back the last verified uuid.
		return $this->stopMergeResolution(reason: 'exceeded the hop limit', context: $this->walkContext(seen: $seen, at: $this->lastVerified(seen: $seen)));
	}//end resolve()

	/**
	 * The node a merge-chain walk ends on.
	 *
	 * The end of the chain ends on the node reached last; a link to an organisation
	 * that cannot be loaded ends on the last verified node; a cycle ends on the node
	 * reached last, logged.
	 *
	 * @param string|null         $next The successor found ('' at the end of the chain, null when unloadable).
	 * @param array<string, true> $seen The UUIDs of the walk, in the order they were reached.
	 *
	 * @return string The UUID the walk ends on
	 */
	private function mergeWalkEnd(?string $next, array $seen): string {
		$current = (string) array_key_last($seen);
		if ($next === null) {
			return $this->lastVerified(seen: $seen);
		}

		if ($next === '') {
			return $current;
		}

		return $this->stopMergeResolution(reason: 'contains a cycle', context: $this->walkContext(seen: $seen, at: $current));
	}//end mergeWalkEnd()

	/**
	 * The log context of a walk: the organisation asked for and the node it stopped on.
	 *
	 * @param array<string, true> $seen The UUIDs of the walk, the one asked for first.
	 * @param string              $at   The node the walk stopped on.
	 *
	 * @return array{organisation: string, at: string}
	 */
	private function walkContext(array $seen, string $at): array {
		return ['organisation' => (string) array_key_first($seen), 'at' => $at];
	}//end walkContext()

	/**
	 * The last UUID of the walk that was loaded: the one before the node reached last.
	 *
	 * The node reached last was named by its predecessor but not (successfully) loaded
	 * yet. With only the starting UUID in the walk, that one is returned, as before.
	 *
	 * @param array<string, true> $seen The UUIDs of the walk, in the order they were reached.
	 *
	 * @return string The last verified UUID
	 */
	private function lastVerified(array $seen): string {
		$walk = array_map('strval', array_keys($seen));

		return ($walk[(count($walk) - 2)] ?? $walk[0]);
	}//end lastVerified()

	/**
	 * Log why a merge-chain walk stopped early and return the node it stopped on.
	 *
	 * @param string                                   $reason  Why the walk stopped.
	 * @param array{organisation: string, at: string} $context The organisation asked for and the node reached.
	 *
	 * @return string The UUID the walk stopped on (the last one it could load)
	 */
	private function stopMergeResolution(string $reason, array $context): string {
		$this->logger->warning('Organisation merge chain ' . $reason . '; stopping resolution', $context);

		return $context['at'];
	}//end stopMergeResolution()

	/**
	 * The organisation the given one was merged into, '' when the walk ends here, null when it cannot be loaded
	 *
	 * The walk ends on an organisation that cannot be loaded (stay on the last UUID
	 * that was verified) and on one with no merge target or a merge into itself.
	 *
	 * @param string $current The organisation UUID reached so far
	 *
	 * @return string|null The next UUID in the merge chain, '' to stop, or null when $current cannot be loaded
	 */
	private function findMergeSuccessor(string $current): ?string {
		$next = $this->loadMergedInto(current: $current);
		if ($next === null) {
			return null;
		}
		if ($next === '' || $next === $current) {
			return '';
		}

		return $next;
	}//end findMergeSuccessor()

	/**
	 * The stored merge target of an organisation, '' when it has none, null when it cannot be loaded
	 *
	 * @param string $current The organisation UUID reached so far
	 *
	 * @return string|null The stored merged_into value, '' when there is none, or null when it cannot be loaded
	 */
	private function loadMergedInto(string $current): ?string {
		try {
			$organisation = ($this->findByUuid)($current);
		} catch (DoesNotExistException|MultipleObjectsReturnedException $e) {
			// Unresolvable link: the caller stays on the last UUID it did verify.
			return null;
		}

		return $organisation->getMergedInto() ?? '';
	}//end loadMergedInto()
}//end class
