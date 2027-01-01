<?php

/**
 * ExpiredDraftLister: reads the expired drafts of one register and schema for DraftExpiry.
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
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Lists the drafts of one register and schema that nobody changed since the cutoff.
 *
 * Built by DraftExpiry, which removes what this finds; it never deletes.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-one-background-job-must-remove-drafts-past-their-schemas-lifetime
 */
final class ExpiredDraftLister {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Lists and counts objects.
	 * @param LoggerInterface           $logger  Records a list that could not be read.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The uuids of the drafts in one register and schema that nobody changed since the cutoff, and how many more lie beyond the read cap.
	 *
	 * The store is asked for the expired drafts alone (last changed before the
	 * cutoff, or never changed and created before it), so the rows one run
	 * reads are expired rows and a schema full of young drafts cannot hide an
	 * old one behind them. Read in full before anything is deleted, so a
	 * delete never shifts the page the next read asks for. When the cap of
	 * MAX_PAGES full pages is reached, the rest is counted, not read.
	 *
	 * @param DraftExpiryPair $pair The register, the schema and the cutoff: drafts last changed before it are expired.
	 *
	 * @return array{0: array<int, string>, 1: int} The uuids, and the number of expired drafts left unread.
	 */
	public function expiredIn(DraftExpiryPair $pair): array {
		$tally = new ExpiredDraftTally(pages: DraftExpiry::MAX_PAGES);
		foreach ($this->expiredFilters(pair: $pair) as $filter) {
			$run = new ExpiredDraftListRun(pair: $pair, query: $this->expiredQuery(pair: $pair, filter: $filter));
			if ($tally->pages <= 0) {
				$tally->unread += $this->countOf(run: $run);
				continue;
			}

			if ($this->readExpired(run: $run, tally: $tally) === false) {
				break;
			}
		}

		return [array_values(array_unique($tally->expired)), $tally->unread];
	}//end expiredIn()

	/**
	 * The two filters that together select the expired drafts.
	 *
	 * @param DraftExpiryPair $pair The register, the schema and the cutoff.
	 *
	 * @return array<int, array<string, mixed>> The `@self` filters.
	 */
	private function expiredFilters(DraftExpiryPair $pair): array {
		$moment = gmdate('Y-m-d H:i:s', $pair->cutoff->getTimestamp());

		return [
			// Changed at some point, and not since the cutoff.
			['updated' => ['lt' => $moment]],
			// Never changed: the created moment counts.
			['updated' => 'IS NULL', 'created' => ['lt' => $moment]],
		];
	}//end expiredFilters()

	/**
	 * The list query for one filter of a register and schema's expired drafts.
	 *
	 * @param DraftExpiryPair      $pair   The register, the schema and the cutoff.
	 * @param array<string, mixed> $filter One of the expired-draft filters.
	 *
	 * @return array<string, mixed> The list query, without paging.
	 */
	private function expiredQuery(DraftExpiryPair $pair, array $filter): array {
		return [
			'@self' => (['register' => (string)$pair->register->getId(), 'schema' => (string)$pair->schema->getId()] + $filter),
			// Drafts alone, whoever owns them (decision 201's lens).
			DraftListLens::PARAMETER => 'true',
		];
	}//end expiredQuery()

	/**
	 * Read one list of expired drafts within the pages left, and count what lies beyond them.
	 *
	 * @param ExpiredDraftListRun $run   The list to read.
	 * @param ExpiredDraftTally   $tally What the reads found so far.
	 *
	 * @return bool False when the list could not be read and the schema's other list is not tried.
	 */
	private function readExpired(ExpiredDraftListRun $run, ExpiredDraftTally $tally): bool {
		$scan = $this->scan(run: $run, pages: $tally->pages);
		array_push($tally->expired, ...$scan['uuids']);
		if ($scan['failed'] === true) {
			// A list that cannot be read is logged once; the schema's drafts wait for the next run.
			return false;
		}

		$tally->pages -= $scan['pages'];
		if ($scan['full'] === true) {
			$tally->unread += max(1, ($this->countOf(run: $run) - $scan['rows']));
		}

		return true;
	}//end readExpired()

	/**
	 * Read the pages of one list, up to a page budget.
	 *
	 * @param ExpiredDraftListRun $run   The register, schema and cutoff, and the list query without paging.
	 * @param int                 $pages How many pages may be read.
	 *
	 * @return array{uuids: array<int, string>, pages: int, rows: int, full: bool, failed: bool}
	 *         The expired uuids, the pages and rows read, whether the last page was full when the pages ran out,
	 *         and whether a read failed.
	 */
	private function scan(ExpiredDraftListRun $run, int $pages): array {
		$scan = ['uuids' => [], 'pages' => 0, 'rows' => 0, 'full' => false, 'failed' => false];
		for ($page = 0; $page < $pages; $page++) {
			$found = $this->readPage(run: $run, page: $page);
			if ($found === null) {
				return ['failed' => true] + $scan;
			}

			$scan = $this->withPage(scan: $scan, found: $found, run: $run);
			if (count($found) < DraftExpiry::PAGE_SIZE) {
				return $scan;
			}

			$scan['full'] = (($page + 1) === $pages);
		}//end for

		return $scan;
	}//end scan()

	/**
	 * The scan with one more page counted: its rows, and the uuids on it that expired.
	 *
	 * @param array{uuids: array<int, string>, pages: int, rows: int, full: bool, failed: bool} $scan  The scan so far.
	 * @param array                                                                             $found The page read.
	 * @param ExpiredDraftListRun                                                               $run   The cutoff the drafts are compared with.
	 *
	 * @return array{uuids: array<int, string>, pages: int, rows: int, full: bool, failed: bool}
	 */
	private function withPage(array $scan, array $found, ExpiredDraftListRun $run): array {
		$scan['pages']++;
		$scan['rows'] += count($found);
		array_push($scan['uuids'], ...$this->expiredUuids(found: $found, cutoff: $run->pair->cutoff));

		return $scan;
	}//end withPage()

	/**
	 * Read one page of drafts, or null (logged) when the list cannot be read.
	 *
	 * @param ExpiredDraftListRun $run  The register, the schema and the cutoff, and the list query.
	 * @param int                 $page The zero-based page.
	 *
	 * @return array|null The page
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-one-background-job-must-remove-drafts-past-their-schemas-lifetime
	 */
	private function readPage(ExpiredDraftListRun $run, int $page): ?array {
		try {
			$found = $this->searchPage(run: $run, page: $page);
		} catch (Throwable $exception) {
			$this->logListingFailure(pair: $run->pair, exception: $exception);
			return null;
		}

		if (is_array($found) === false) {
			return null;
		}

		return $found;
	}//end readPage()

	/**
	 * One page of a list of expired drafts, read outside RBAC and multitenancy.
	 *
	 * @param ExpiredDraftListRun $run  The list.
	 * @param int                 $page The page, from 0.
	 *
	 * @return mixed What the search returned.
	 */
	private function searchPage(ExpiredDraftListRun $run, int $page): mixed {
		return $this->objects->searchObjects(
			query: ($run->query + ['_limit' => DraftExpiry::PAGE_SIZE, '_offset' => ($page * DraftExpiry::PAGE_SIZE)]),
			_rbac: false,
			_multitenancy: false
		);
	}//end searchPage()

	/**
	 * Warn that a schema's drafts could not be listed.
	 *
	 * @param DraftExpiryPair $pair      The register and schema.
	 * @param Throwable       $exception Why they could not be listed.
	 *
	 * @return void
	 */
	private function logListingFailure(DraftExpiryPair $pair, Throwable $exception): void {
		$this->logger->warning(
			message: '[DraftExpiry] The drafts of a schema could not be listed',
			context: ['register' => $pair->register->getSlug(), 'schema' => $pair->schema->getSlug(), 'exception' => $exception->getMessage()]
		);
	}//end logListingFailure()

	/**
	 * The UUIDs of the listed objects that are expired drafts.
	 *
	 * The store was asked for expired drafts; each object is asked once more.
	 *
	 * @param array             $found  The listed objects.
	 * @param DateTimeImmutable $cutoff The cutoff.
	 *
	 * @return list<string> The UUIDs
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-one-background-job-must-remove-drafts-past-their-schemas-lifetime
	 */
	private function expiredUuids(array $found, DateTimeImmutable $cutoff): array {
		$uuids = [];
		foreach ($found as $candidate) {
			if ($this->isExpired(candidate: $candidate, cutoff: $cutoff) === true) {
				$uuids[] = (string)$candidate->getUuid();
			}
		}

		return $uuids;
	}//end expiredUuids()

	/**
	 * How many drafts one list matches, for what lies beyond the read cap.
	 *
	 * @param ExpiredDraftListRun $run The register and schema, and the list query without paging.
	 *
	 * @return int The count; zero when it cannot be asked.
	 */
	private function countOf(ExpiredDraftListRun $run): int {
		$pair = $run->pair;
		try {
			return (int)$this->objects->countSearchObjects(query: $run->query, _rbac: false, _multitenancy: false);
		} catch (Throwable $exception) {
			$this->logger->warning(
				message: '[DraftExpiry] The expired drafts beyond the read cap could not be counted',
				context: ['register' => $pair->register->getSlug(), 'schema' => $pair->schema->getSlug(), 'exception' => $exception->getMessage()]
			);

			return 0;
		}
	}//end countOf()

	/**
	 * Whether a search hit is a draft whose last change is before the cutoff.
	 *
	 * A hit that is not a draft is never expired, whatever the search
	 * answered: the status is asked of the object itself, so a search that
	 * ignores the lens cannot make this sweep delete a sent object. A draft
	 * without any date is left alone too.
	 *
	 * @param mixed             $candidate The search hit.
	 * @param DateTimeImmutable $cutoff    The cutoff.
	 *
	 * @return bool True when it is an expired draft.
	 *
	 * @psalm-assert-if-true ObjectEntity $candidate
	 */
	public function isExpired(mixed $candidate, DateTimeImmutable $cutoff): bool {
		if (($candidate instanceof ObjectEntity) === false || $candidate->isDraft() === false) {
			return false;
		}

		$changed = ($candidate->getUpdated() ?? $candidate->getCreated());
		if ($changed === null || (string)$candidate->getUuid() === '') {
			return false;
		}

		return $changed->getTimestamp() < $cutoff->getTimestamp();
	}//end isExpired()
}//end class
