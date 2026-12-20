<?php

/**
 * OpenRegister TranslationRowWriter
 *
 * Writes one object's projected translation slots to the
 * `openregister_translations` sidecar: upserts the desired slots and
 * removes, best effort, the rows that are no longer desired.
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

use OCA\OpenRegister\Db\TranslationEdit;
use OCA\OpenRegister\Db\TranslationMapperInterface;
use OCA\OpenRegister\Db\TranslationSlot;
use Psr\Log\LoggerInterface;

/**
 * The sidecar writes of {@see TranslationProjectionService}.
 *
 * @spec openspec/specs/register-i18n/spec.md
 */
final class TranslationRowWriter {

	/**
	 * Constructor.
	 *
	 * @param TranslationMapperInterface $translationMapper The translation sidecar store.
	 * @param LoggerInterface            $logger            The logger.
	 */
	public function __construct(
		private readonly TranslationMapperInterface $translationMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Upsert every desired slot, keeping an existing slot's status and defaulting a new one to draft.
	 *
	 * @param string                                                                                                    $uuid The object's uuid.
	 * @param array{slots: array<string, array<string, string>>, sources: array<string, string>, translator: ?string} $plan The slots, source languages and translator.
	 *
	 * @return string[] The `property|language` keys written.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function upsertSlots(string $uuid, array $plan): array {
		$context = ['uuid' => $uuid, 'translator' => $plan['translator']];
		$keys = [];
		foreach ($plan['slots'] as $property => $byLanguage) {
			$slot = array_merge($context, ['property' => $property, 'sourceLanguage' => $plan['sources'][$property]]);
			$this->upsertProperty(slot: $slot, byLanguage: $byLanguage);
			foreach (array_keys($byLanguage) as $language) {
				$keys[] = $property . '|' . $language;
			}
		}

		return $keys;
	}//end upsertSlots()

	/**
	 * Upsert one property's slots; status null keeps an existing slot's status and drafts a new one.
	 *
	 * @param array{uuid: string, translator: ?string, property: string, sourceLanguage: string} $slot       The row identity.
	 * @param array<string, string>                                                           $byLanguage Value by language.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	private function upsertProperty(array $slot, array $byLanguage): void {
		foreach ($byLanguage as $language => $stringValue) {
			$this->translationMapper->upsert(
				slot: new TranslationSlot(objectUuid: $slot['uuid'], property: $slot['property'], language: $language),
				edit: new TranslationEdit(value: $stringValue, status: null, translator: $slot['translator'], sourceLanguage: $slot['sourceLanguage'])
			);
		}
	}//end upsertProperty()

	/**
	 * Delete, best effort, the object's rows whose `property|language` was not just written.
	 *
	 * @param string   $uuid     The object's uuid.
	 * @param string[] $keptKeys The keys to keep.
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
	 * Delete one stale translation row, best effort.
	 *
	 * @param object $row  The stale translation row.
	 * @param string $uuid The object it belongs to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	private function deleteStaleRow(object $row, string $uuid): void {
		try {
			$this->translationMapper->delete($row);
		} catch (\Throwable $e) {
			// Best effort: the row is retried on the next projection of this object.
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
