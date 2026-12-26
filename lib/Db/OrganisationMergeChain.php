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
	 * not verify.
	 *
	 * @param string $organisationUuid The (possibly merged-away) organisation UUID
	 *
	 * @return string The UUID of the surviving organisation
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#scenario-an-unresolvable-link-keeps-the-last-verified-uuid
	 */
	public function resolve(string $organisationUuid): string {
		// Verified is the UUID returned when the walk reaches a link that cannot be loaded, the
		// last one that was, or the starting UUID when even that one cannot be loaded.
		$walk    = ['seen' => [$organisationUuid => true], 'verified' => $organisationUuid];
		$context = ['organisation' => $organisationUuid, 'at' => $organisationUuid];

		// A chain longer than this is a data defect, not a deep hierarchy.
		for ($hop = 0; $hop < self::MAX_MERGE_HOPS; $hop++) {
			$next = $this->findMergeSuccessor(current: $context['at']);
			$end  = $this->walkEndsAt(next: $next, walk: $walk, context: $context);
			if ($end !== null) {
				return $end;
			}

			$walk['verified']     = $context['at'];
			$walk['seen'][$next] = true;
			$context['at']        = $next;
		}

		return $this->stopMergeResolution(reason: 'exceeded the hop limit', context: $context);
	}//end resolve()

	/**
	 * Where a merge-chain walk stops at this step, or null to take the next hop.
	 *
	 * An unresolvable link stops on the last verified UUID, never on one that was not
	 * verified. The end of the chain, or a cycle (A merged into B merged into A), stops on
	 * the current node rather than looping, so the caller gets a real, loadable tenant.
	 *
	 * @param string|null                                                $next    The successor found: '' at the end, null when
	 *                                                                            the current node cannot be loaded.
	 * @param array{seen: array<string, true>, verified: string}       $walk    The UUIDs seen and the last verified one.
	 * @param array{organisation: string, at: string}                  $context The organisation asked for and the node reached.
	 *
	 * @return string|null The UUID the walk ends on, or null to continue
	 */
	private function walkEndsAt(?string $next, array $walk, array $context): ?string {
		if ($next === null) {
			return $walk['verified'];
		}

		if ($next === '' || isset($walk['seen'][$next]) === true) {
			return $this->mergeWalkEnd(next: $next, context: $context);
		}

		return null;
	}//end walkEndsAt()

	/**
	 * The node a merge-chain walk ends on: the current one, logged when the chain cycled.
	 *
	 * @param string                                   $next    The successor found ('' at the end of the chain).
	 * @param array{organisation: string, at: string} $context The organisation asked for and the node reached.
	 *
	 * @return string The UUID the walk ends on
	 */
	private function mergeWalkEnd(string $next, array $context): string {
		if ($next === '') {
			return $context['at'];
		}

		return $this->stopMergeResolution(reason: 'contains a cycle', context: $context);
	}//end mergeWalkEnd()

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
	 * The organisation the given one was merged into, or '' when the walk ends here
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
	 * The stored merge target of an organisation, '' when it has none, or null when it cannot be loaded
	 *
	 * @param string $current The organisation UUID reached so far
	 *
	 * @return string|null The stored merged_into value, '' or null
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
