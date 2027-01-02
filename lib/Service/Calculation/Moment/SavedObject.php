<?php

/**
 * One object as it is being saved: its schema, its calculation payload and when it was saved.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\Moment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\Moment;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * What arming reads from one save (design D-4): the object, its schema, the calculation payload of the save
 * (data plus `@self` and `@ref`) and the instant the search for its moments starts at.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
final class SavedObject {

	/**
	 * The instant of the save.
	 *
	 * @var DateTimeImmutable
	 */
	public readonly DateTimeImmutable $savedAt;

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity           $object  The object as it is being saved.
	 * @param Schema                 $schema  Its schema.
	 * @param array<string, mixed>   $payload The calculation payload of the save.
	 * @param DateTimeImmutable|null $savedAt The instant of the save; the real time when null.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function __construct(
		public readonly ObjectEntity $object,
		public readonly Schema $schema,
		public readonly array $payload,
		?DateTimeImmutable $savedAt = null,
	) {
		$this->savedAt = ($savedAt ?? new DateTimeImmutable('now'));
	}//end __construct()
}//end class
