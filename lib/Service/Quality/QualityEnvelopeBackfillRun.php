<?php

/**
 * OpenRegister QualityEnvelopeBackfillRun
 *
 * Backfills the quality envelope of every object of one register and schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Quality;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper\MagicQualityEnvelopeWrite;
use OCA\OpenRegister\Db\MagicMapper\MagicTablePresenceInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * One register and schema's objects, each with an empty envelope filled from its body score.
 *
 * A schema without an `x-openregister-quality` annotation is not scored, so it is skipped.
 * Objects are read a page at a time; each filled envelope is written to the object's row
 * without an object event, so the on-save listener does not score the object again.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Quality
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
final class QualityEnvelopeBackfillRun {
	/**
	 * Objects read per page.
	 *
	 * @var int
	 */
	public const PAGE = 500;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface   $objects  Reads the objects.
	 * @param MagicTablePresenceInterface $tables   The magic table of a register and schema.
	 * @param MagicQualityEnvelopeWrite   $write    Writes one envelope without an event.
	 * @param QualityEnvelopeBackfill     $backfill Fills one object's envelope.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly MagicTablePresenceInterface $tables,
		private readonly MagicQualityEnvelopeWrite $write,
		private readonly QualityEnvelopeBackfill $backfill = new QualityEnvelopeBackfill(),
	) {
	}//end __construct()

	/**
	 * Fill every empty envelope of the pair's objects that has a body score.
	 *
	 * @param Register          $register The register.
	 * @param Schema            $schema   The schema.
	 * @param DateTimeImmutable $now      When the envelopes are written.
	 *
	 * @return int The number of envelopes written.
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	public function pair(Register $register, Schema $schema, DateTimeImmutable $now): int {
		$quality = (($schema->getConfiguration() ?? [])['x-openregister-quality'] ?? null);
		if (is_array($quality) === false) {
			return 0;
		}

		$table = $this->tables->getTableNameForRegisterSchema($register, $schema);
		$written = 0;
		$offset = 0;
		do {
			$page = ObjectEntities::in(
				objects: $this->objects->findAll(
					[
						'filters' => ['register' => $register->getId(), 'schema' => $schema->getId()],
						'limit' => self::PAGE,
						'offset' => $offset,
					]
				)
			);
			foreach ($page as $object) {
				if ($this->backfill->fill(object: $object, quality: $quality, now: $now) === true
					&& $this->write->fillEmpty(tableName: $table, uuid: (string)$object->getUuid(), envelope: (array)$object->getQuality()) === true
				) {
					$written++;
				}
			}

			$offset += self::PAGE;
			$full = (count($page) === self::PAGE);
		} while ($full === true);

		return $written;
	}//end pair()
}//end class
