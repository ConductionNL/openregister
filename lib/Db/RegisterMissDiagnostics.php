<?php

/**
 * The diagnostics of a register lookup that every identifier arm missed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Tells "no such register" from "the row matched, then a filter removed it".
 *
 * RegisterMapper builds one for each uncached find(): it builds the identifier
 * query of each arm, logs the search, and on a miss probes the unfiltered table
 * before it rethrows. A scoping bug is logged as an error, an absent register
 * at debug level.
 *
 * @spec openspec/specs/register-slug-resolution/spec.md
 */
final class RegisterMissDiagnostics {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db         The connection the queries are built on.
	 * @param LoggerInterface $logger     The logger the diagnostics write to.
	 * @param \Closure        $findEntity RegisterMapper::findEntity(), which maps one row to a Register.
	 *
	 * @phpstan-param \Closure(IQueryBuilder $query): Register $findEntity
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly \Closure $findEntity,
	) {
	}//end __construct()

	/**
	 * Log the start of one uncached register lookup.
	 *
	 * @param RegisterLookup $lookup The identifier and filter flags.
	 *
	 * @return void
	 */
	public function logSearch(RegisterLookup $lookup): void {
		$this->logger->info(
			message: '[RegisterMapper] Searching for register',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'identifier' => $lookup->id,
				'rbac' => $lookup->rbac,
				'multi' => $lookup->multitenancy,
			]
		);
	}//end logSearch()

	/**
	 * Log a register lookup that every arm missed, and rethrow the miss.
	 *
	 * The probe runs only here, on a miss: a hit needs no diagnostics, and asking
	 * it on every lookup doubled the queries of each uncached register read.
	 *
	 * The probe asks the same arms the lookup asked: both come from IdentifierArms::of().
	 *
	 * @param RegisterLookup                                  $lookup The identifier and filter flags.
	 * @param \OCP\AppFramework\Db\DoesNotExistException|null $e      The last arm's miss.
	 *
	 * @return never
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException Always.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-schema-and-register-resolution-is-read-once-per-request
	 */
	public function reportMiss(RegisterLookup $lookup, ?\OCP\AppFramework\Db\DoesNotExistException $e): never {
		$e ??= new DoesNotExistException('Register not found: ' . $lookup->id);
		$existsBeforeFilter = $this->probeRegisterBeforeFilters(id: $lookup->id, arms: IdentifierArms::of(id: $lookup->id));
		$context = self::missContext(lookup: $lookup, existsBeforeFilter: $existsBeforeFilter) + ['error' => $e->getMessage()];

		// `existsBeforeFilter` separates "no such row" from "the row matched
		// and then a filter removed it": a bad identifier versus a scoping bug.
		// Only the scoping bug is an error. A register that does not exist is an
		// ordinary miss: callers such as ExternalIntegrationRouter probe several
		// spellings of a register slug and catch this exception, and the probe
		// above has already logged the absence at warning level, so this line is
		// debug to avoid reporting the same miss twice.
		if ($existsBeforeFilter === false) {
			$this->logger->debug(message: '[RegisterMapper] Register does not exist', context: $context);
			throw $e;
		}

		$this->logger->error(message: '[RegisterMapper] Register not found after filters', context: $context);
		throw $e;
	}//end reportMiss()

	/**
	 * The log context of a register lookup that every arm missed, without the error.
	 *
	 * @param RegisterLookup $lookup             The identifier and filter flags.
	 * @param bool           $existsBeforeFilter Whether a row matched before the filters.
	 *
	 * @return array<string, mixed> The context, in log order.
	 */
	private static function missContext(RegisterLookup $lookup, bool $existsBeforeFilter): array {
		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'identifier' => $lookup->id,
			'existsBeforeFilter' => $existsBeforeFilter,
			'multiEnabled' => $lookup->multitenancy,
			'rbacEnabled' => $lookup->rbac,
		];
	}//end missContext()

	/**
	 * A query for the register one arm of an identifier matches.
	 *
	 * @param int|string $id  The identifier.
	 * @param string     $arm The column to match, one of the IdentifierArms constants.
	 *
	 * @return IQueryBuilder The query, without filters.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-schema-and-register-resolution-is-read-once-per-request
	 */
	public function identifierQuery(string|int $id, string $arm): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_registers')
			->where(IdentifierArms::condition(qb: $qb, arm: $arm, id: $id));

		return $qb;
	}//end identifierQuery()

	/**
	 * Whether the register exists before the organisation filter, for the
	 * not-found diagnostics. Each arm's probe is capped to one row in id order,
	 * so duplicate slugs cannot raise MultipleObjectsReturnedException out of it.
	 *
	 * @param int|string         $id   The identifier.
	 * @param array<int, string> $arms The arms the lookup asked, in order.
	 *
	 * @return bool Whether a row matched.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	private function probeRegisterBeforeFilters(string|int $id, array $arms): bool {
		$cause = \OCP\AppFramework\Db\DoesNotExistException::class;
		foreach ($arms as $arm) {
			try {
				$testResult = ($this->findEntity)(query: $this->buildProbeQuery(id: $id, arm: $arm));
			} catch (\OCP\AppFramework\Db\DoesNotExistException|\OCP\AppFramework\Db\MultipleObjectsReturnedException $e) {
				$cause = $e::class;
				continue;
			}

			$this->logProbeHit(id: $id, register: $testResult);
			return true;
		}

		$this->logProbeMiss(id: $id, cause: $cause);
		return false;
	}//end probeRegisterBeforeFilters()

	/**
	 * The unfiltered probe query for one arm, capped to the oldest row so
	 * duplicate slugs cannot raise MultipleObjectsReturnedException.
	 *
	 * @param int|string $id  The identifier.
	 * @param string     $arm The column to match, one of the IdentifierArms constants.
	 *
	 * @return IQueryBuilder The query, without filters.
	 */
	private function buildProbeQuery(string|int $id, string $arm): IQueryBuilder {
		$qb = $this->identifierQuery(id: $id, arm: $arm);
		$qb->orderBy('id', 'ASC');
		$qb->setMaxResults(1);

		return $qb;
	}//end buildProbeQuery()

	/**
	 * Log that the probe found the register before the filters.
	 *
	 * @param int|string $id       The identifier.
	 * @param Register   $register The row the probe found.
	 *
	 * @return void
	 */
	private function logProbeHit(string|int $id, Register $register): void {
		$this->logger->debug(
			message: '[RegisterMapper] Register exists before filters',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'identifier' => $id,
				'registerId' => $register->getId(),
				'organisation' => $register->getOrganisation(),
			]
		);
	}//end logProbeHit()

	/**
	 * Log that no arm found the register before the filters.
	 *
	 * The exception class is recorded in `cause` rather than hedged in prose:
	 * absence and duplication have different fixes (learniq#620).
	 *
	 * @param int|string $id    The identifier.
	 * @param string     $cause The class of the last arm's exception.
	 *
	 * @return void
	 */
	private function logProbeMiss(string|int $id, string $cause): void {
		$this->logger->warning(
			message: '[RegisterMapper] Register not resolvable before filters',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'identifier' => $id,
				'cause' => $cause,
			]
		);
	}//end logProbeMiss()
}//end class
