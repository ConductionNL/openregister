<?php

/**
 * OpenRegister TranslationRows
 *
 * Writes an object's rows in the `openregister_translations` sidecar for TranslationProjectionService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\TranslationMapperInterface;
use OCA\OpenRegister\Db\TranslationSlot;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationEdit;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Upserts, prunes and purges one object's translation rows.
 *
 * The projection decides which (property, language) slots an object should have;
 * this class writes them, attributed to the signed-in translator, and removes the
 * rows that are no longer wanted. Deleting a stale row and purging are best
 * effort: a failure is logged and retried on the next projection.
 *
 * @spec openspec/specs/register-i18n/spec.md
 */
final class TranslationRows {
	/**
	 * Constructor.
	 *
	 * @param TranslationMapperInterface $translationMapper The translation sidecar store.
	 * @param IUserSession               $userSession       The user session, for the translator attribution.
	 * @param LoggerInterface            $logger            The logger.
	 */
	public function __construct(
		private readonly TranslationMapperInterface $translationMapper,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Upsert every desired slot of an object and answer the keys written.
	 *
	 * @param string                               $uuid    The object's uuid.
	 * @param array<string, array<string, string>> $slots   The values by property, then by language.
	 * @param array<string, string>                $sources The source language of each property.
	 *
	 * @return list<string> The `property|language` keys written.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function upsert(string $uuid, array $slots, array $sources): array {
		$translator = $this->userSession->getUser()?->getUID();
		$keys       = [];
		foreach ($slots as $property => $byLanguage) {
			foreach ($byLanguage as $language => $stringValue) {
				$this->translationMapper->upsert(
					slot: new TranslationSlot(objectUuid: $uuid, property: $property, language: $language),
					edit: new TranslationEdit(value: $stringValue, status: null, translator: $translator, sourceLanguage: $sources[$property])
				);
				$keys[] = $property . '|' . $language;
			}
		}

		return $keys;
	}//end upsert()

	/**
	 * Delete every row of an object whose `property|language` key is not kept.
	 *
	 * @param string       $uuid     The object's uuid.
	 * @param list<string> $keptKeys The keys to keep.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function deleteRowsNotIn(string $uuid, array $keptKeys): void {
		foreach ($this->translationMapper->findByObject($uuid) as $row) {
			if (in_array($row->getProperty() . '|' . $row->getLanguage(), $keptKeys, true) === true) {
				continue;
			}

			$this->deleteStaleRow(row: $row, uuid: $uuid);
		}
	}//end deleteRowsNotIn()

	/**
	 * Delete every row of an object, best effort.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function purge(string $uuid): void {
		try {
			$this->translationMapper->deleteByObject($uuid);
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('[TranslationProjection] purge failed for object %s: %s', $uuid, $e->getMessage())
			);
		}
	}//end purge()

	/**
	 * Delete one stale row, best effort: the row is retried on the next projection.
	 *
	 * @param object $row  The translation row.
	 * @param string $uuid The object's uuid, for the log line.
	 *
	 * @return void
	 */
	private function deleteStaleRow(object $row, string $uuid): void {
		try {
			$this->translationMapper->delete($row);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[TranslationProjection] Stale translation row not deleted',
				context: [
					'uuid' => $uuid,
					'exception' => $e->getMessage(),
				]
			);
		}
	}//end deleteStaleRow()
}//end class
