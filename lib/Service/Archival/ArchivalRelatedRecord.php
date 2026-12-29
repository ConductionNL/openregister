<?php

/**
 * ArchivalRelatedRecord: the record a relation property points at, for a relation-based brondatum.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use Psr\Log\LoggerInterface;

/**
 * Picks the one reference a relation property holds and reads the record it points at.
 *
 * Moved unchanged out of ArchiveActionDateCalculator, which reads the date on that record.
 * Every failure is logged and answers null, never a guess.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class ArchivalRelatedRecord {

	/**
	 * Constructor.
	 *
	 * @param ObjectReaderInterface $objectReader Reads another record, for following a relation to it
	 * @param LoggerInterface       $logger       Logger
	 */
	public function __construct(
		private readonly ObjectReaderInterface $objectReader,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The data of the record a reference points at, or null when it cannot be read.
	 *
	 * @param string|null $reference The reference, or null when there is none
	 *
	 * @return array|null The related record's data
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function relatedData(?string $reference): ?array {
		if ($reference === null) {
			return null;
		}

		$relatedData = $this->findRelated(reference: $reference)?->getObject();
		if (is_array($relatedData) === false) {
			return null;
		}

		return $relatedData;
	}//end relatedData()

	/**
	 * The record a reference points at, or null when it cannot be resolved.
	 *
	 * @param string $reference The reference
	 *
	 * @return ObjectEntity|null The related record
	 */
	private function findRelated(string $reference): ?ObjectEntity {
		try {
			return $this->objectReader->findOne(identifier: $reference);
		} catch (Exception $e) {
			$this->logger->warning(
				'[RetentionService] Cannot resolve the related object for a brondatum: ' . $reference,
				['exception' => $e]
			);

			return null;
		}
	}//end findRelated()

	/**
	 * The single reference a relation property points at.
	 *
	 * A relation is stored as a uuid, a uri, or a list of either. A list
	 * resolves through its FIRST entry and says so in the log, because a
	 * disposal date derived from several unrelated dates is not derived at
	 * all, and picking silently would hide that the schema is ambiguous.
	 *
	 * @param mixed $value The raw relation value
	 *
	 * @return string|null The reference, or null when there is none
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function firstReference(mixed $value): ?string {
		if (is_array($value) === true) {
			if ($value === []) {
				return null;
			}

			$this->logger->info(
				'[RetentionService] Relation holds several references; the brondatum uses the first'
			);
			$value = reset($value);
		}

		return ArchivalText::fromStringOrInt(value: $value);
	}//end firstReference()
}//end class
