<?php

/**
 * SourceLanguageBackfill: fills the empty source_language of translation rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Translation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/i18n-source-of-truth/tasks.md#phase-1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Translation;

use OCA\OpenRegister\Db\TranslationBackfillScope;
use OCA\OpenRegister\Db\TranslationSourceLanguageBackfillInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The source-language back-fill of the translations sidecar: per register with
 * its default language, then 'nl' for every row still empty, plus the count of
 * rows still pending. Split out of TranslationMapper so the mapper keeps the
 * row reads and writes only.
 *
 * @spec openspec/changes/i18n-source-of-truth/tasks.md#phase-1
 */
class SourceLanguageBackfill implements TranslationSourceLanguageBackfillInterface {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection handle.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Back-fill the source_language column on rows that have an empty value.
	 *
	 * Used by the `openregister:translations:backfill-source-language`
	 * command and the post-migration repair step.
	 *
	 * @param array<int|string, string> $registerDefaults Map of register id => default language.
	 * @param int                       $batchSize        Maximum rows updated per pass.
	 *
	 * @return int Number of rows updated across all batches.
	 *
	 * @spec openspec/changes/i18n-source-of-truth/tasks.md#phase-1
	 */
	#[\Override]
	public function backfillSourceLanguage(array $registerDefaults, int $batchSize = 1000): int {
		return $this->run(registerDefaults: $registerDefaults, batchSize: $batchSize);
	}//end backfillSourceLanguage()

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

		$stmt = $qb->executeQuery();
		$row = $stmt->fetch();
		$stmt->closeCursor();
		if ($row === false) {
			return 0;
		}

		return (int)($row['pending'] ?? 0);
	}//end countMissingSourceLanguage()

	/**
	 * Back-fill every register's empty rows, then the orphans.
	 *
	 * @param array<int|string, string> $registerDefaults Map of register id => default language.
	 * @param int                       $batchSize        Maximum rows updated per pass.
	 *
	 * @return int Number of rows updated across all batches.
	 *
	 * @spec openspec/changes/i18n-source-of-truth/tasks.md#phase-1
	 */
	public function run(array $registerDefaults, int $batchSize): int {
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
	}//end run()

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
}//end class
