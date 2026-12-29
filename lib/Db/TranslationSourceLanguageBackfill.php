<?php

/**
 * OpenRegister TranslationSourceLanguageBackfill
 *
 * The two queries the source-language back-fill command runs against the
 * `openregister_translations` sidecar.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\Core\TranslationSourceLanguageBackfillInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Back-fills `source_language` on translation rows that still carry the empty default.
 *
 * @spec openspec/changes/i18n-source-of-truth/tasks.md#phase-1
 */
class TranslationSourceLanguageBackfill implements TranslationSourceLanguageBackfillInterface {

	/**
	 * Construct the back-fill bound to the database connection.
	 *
	 * @param IDBConnection $db Database connection handle.
	 *
	 * @return void
	 */
	public function __construct(private readonly IDBConnection $db) {
	}//end __construct()

	/**
	 * Back-fill the source_language column on rows that have an empty value.
	 *
	 * Streams candidate rows in batches and updates each row's
	 * `source_language` to the resolved `<defaultLanguage>` for the parent
	 * register. Used by the
	 * `openregister:translations:backfill-source-language` console command.
	 *
	 * @param array<int|string, string> $registerDefaults Map of `register_id =>
	 *        default_language`. Keys are int|string, not string: register ids are
	 *        canonical numeric strings, which PHP coerces to int array keys.
	 * @param int $batchSize Maximum rows updated per pass.
	 *
	 * @return int Number of rows updated across all batches.
	 *
	 * @spec openspec/changes/i18n-source-of-truth/tasks.md#phase-1
	 */
	#[\Override]
	public function backfillSourceLanguage(array $registerDefaults, int $batchSize = 1000): int {
		if (count($registerDefaults) === 0) {
			return $this->fillEmptySourceLanguage();
		}

		$totalUpdated = 0;
		foreach ($registerDefaults as $registerId => $defaultLanguage) {
			$language = $this->languageOrDefault(language: $defaultLanguage);
			$scope = new TranslationBackfillScope(registerId: (string)$registerId, language: $language, batchSize: $batchSize);
			$totalUpdated += $this->backfillRegister(scope: $scope);
		}

		// Catch-all for orphans: rows whose object UUID no longer joins back to a register.
		return $totalUpdated + $this->fillEmptySourceLanguage();
	}//end backfillSourceLanguage()

	/**
	 * The register's default language, or 'nl' when it has none.
	 *
	 * @param mixed $language The register's configured default language.
	 *
	 * @return string The language to back-fill with.
	 */
	private function languageOrDefault(mixed $language): string {
		if (in_array($language, ['', null], true) === true) {
			return 'nl';
		}

		return (string)$language;
	}//end languageOrDefault()

	/**
	 * Back-fill one register's empty rows, bounded by the batch size where the driver allows it.
	 *
	 * @param TranslationBackfillScope $scope The register, its language and the batch size.
	 *
	 * @return int Number of rows updated.
	 */
	private function backfillRegister(TranslationBackfillScope $scope): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update('openregister_translations', 't');
		$this->scopeToRegister(qb: $qb, scope: $scope)->setMaxResults(max(1, $scope->batchSize));

		try {
			return $qb->executeStatement();
		} catch (\Throwable $e) {
			// Driver doesn't support setMaxResults on UPDATE — fall back to
			// a single non-bounded UPDATE for this register.
			$fallback = $this->db->getQueryBuilder();
			$fallback->update('openregister_translations');
			return (int)$this->scopeToRegister(qb: $fallback, scope: $scope)->executeStatement();
		}
	}//end backfillRegister()

	/**
	 * Set the source language on the register's rows that still have the empty default.
	 *
	 * @param IQueryBuilder $qb An UPDATE on the translations table.
	 * @param TranslationBackfillScope $scope The register and its language.
	 *
	 * @return IQueryBuilder The same builder.
	 */
	private function scopeToRegister(IQueryBuilder $qb, TranslationBackfillScope $scope): IQueryBuilder {
		return $qb->set('source_language', $qb->createNamedParameter($scope->language))
			->where($qb->expr()->eq('source_language', $qb->createNamedParameter('')))
			->andWhere(
				'object_uuid IN (SELECT uuid FROM `*PREFIX*openregister_objects` WHERE register = '
				. (string) $qb->createNamedParameter($scope->registerId) . ')'
			);
	}//end scopeToRegister()

	/**
	 * Set 'nl' as the source language on every row that still has the empty default.
	 *
	 * Used when no register is given, so the NOT NULL DEFAULT '' constraint is
	 * honoured, and as the conservative fallback for orphaned rows.
	 *
	 * @return int Number of rows updated.
	 */
	private function fillEmptySourceLanguage(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update('openregister_translations')
			->set('source_language', $qb->createNamedParameter('nl'))
			->where($qb->expr()->eq('source_language', $qb->createNamedParameter('')));
		return (int)$qb->executeStatement();
	}//end fillEmptySourceLanguage()

	/**
	 * Count rows whose `source_language` is the empty back-fill default.
	 *
	 * Used by the back-fill command's idempotency check.
	 *
	 * @return int Count of rows still pending back-fill.
	 *
	 * @spec openspec/changes/i18n-source-of-truth/tasks.md#phase-1
	 */
	#[\Override]
	public function countMissingSourceLanguage(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->createFunction('COUNT(*) AS pending'))
			->from('openregister_translations')
			->where($qb->expr()->eq('source_language', $qb->createNamedParameter('')));

		$row = $this->fetchSingleRow(qb: $qb);
		return (int)($row['pending'] ?? 0);
	}//end countMissingSourceLanguage()

	/**
	 * Read the first row of a query, or an empty array.
	 *
	 * @param IQueryBuilder $qb The SELECT.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function fetchSingleRow(IQueryBuilder $qb): array {
		$stmt = $qb->executeQuery();
		$row = $stmt->fetch();
		$stmt->closeCursor();
		if ($row === false) {
			return [];
		}

		return $row;
	}//end fetchSingleRow()
}//end class
