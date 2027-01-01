<?php

/**
 * The object being restored, the moment windows are judged at, and the objects its delete acted on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * What every item of one cascade restore preview is classified against.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class CascadeRestoreContext {
	/**
	 * Constructor.
	 *
	 * @param ObjectEntity                $root  The object being restored.
	 * @param DateTimeImmutable           $now   The moment windows are judged at.
	 * @param array<string, ObjectEntity> $found The objects the delete acted on that still exist, keyed by uuid.
	 */
	public function __construct(
		public readonly ObjectEntity $root,
		public readonly DateTimeImmutable $now,
		public readonly array $found,
	) {
	}//end __construct()

	/**
	 * The object an audit entry names as it is now, or null when destroyed.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return ObjectEntity|null The object.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function objectOf(string $uuid): ?ObjectEntity {
		return ($this->found[$uuid] ?? null);
	}//end objectOf()
}//end class
