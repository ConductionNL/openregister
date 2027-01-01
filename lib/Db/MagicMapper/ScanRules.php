<?php

/**
 * ScanRules: every predicate one scan of a magic table applies.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Every predicate one scan of a magic table applies, in one place.
 *
 * The lifecycle defaults, the draft and preserved lenses, the organisation
 * boundary and the caller's row-level read rule, in that order. The native
 * aggregation and the query plan executor both take their WHERE from here, so
 * no reader of the engine sees an object the list would not show
 * (REQ-SEA-003, REQ-SAC-001).
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanRules {

	/**
	 * Build the rules for one caller.
	 *
	 * @param ScanListLenses $lenses The caller's draft and preserved lenses
	 */
	public function __construct(
		private readonly ScanListLenses $lenses,
	) {
	}//end __construct()

	/**
	 * The predicates of a scan, or null when its organisation scope cannot be expressed in SQL.
	 *
	 * @param ScanSubject $subject The schema and table scanned
	 * @param ScanAccess  $access  The caller's organisation scope and row rule
	 *
	 * @return array<int, ScanPredicate>|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The lifecycle and organisation predicates are stateless renderers
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function predicates(ScanSubject $subject, ScanAccess $access): ?array {
		$column       = $subject->table->quoted(column: '_organisation');
		$organisation = ScanOrganisationPredicate::forScope(scope: $access->organisationScope, column: $column);
		if ($organisation === null) {
			return null;
		}

		$predicates = [
			...ScanLifecyclePredicate::all(postgres: $subject->table->isPostgres()),
			...$this->lenses->predicates(schema: $subject->schema, table: $subject->table),
			self::withBranch(organisation: $organisation, branch: $access->organisationBranch()),
			new ScanPredicate(sql: ($access->rowPredicate ?? '')),
		];

		return self::nonEmpty(predicates: $predicates);
	}//end predicates()

	/**
	 * The organisation boundary widened by the cross-organisation branch, as the list ORs them.
	 *
	 * No boundary (empty SQL) has nothing to widen, so the branch is not added.
	 *
	 * @param ScanPredicate $organisation The organisation boundary
	 * @param string|null   $branch       The rows the caller's `crossOrganisation` rules admit, null when none
	 *
	 * @return ScanPredicate
	 */
	private static function withBranch(ScanPredicate $organisation, ?string $branch): ScanPredicate {
		if ($branch === null || $organisation->sql === '') {
			return $organisation;
		}

		return new ScanPredicate(sql: '('.$organisation->sql.' OR '.$branch.')', bindings: $organisation->bindings);
	}//end withBranch()

	/**
	 * The predicates that say something: an empty one (no boundary, no row rule) is dropped.
	 *
	 * @param array<int, ScanPredicate> $predicates The predicates
	 *
	 * @return array<int, ScanPredicate>
	 */
	private static function nonEmpty(array $predicates): array {
		return array_values(array_filter($predicates, static fn (ScanPredicate $predicate): bool => $predicate->sql !== ''));
	}//end nonEmpty()
}//end class
