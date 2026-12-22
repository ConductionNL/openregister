<?php

/**
 * BatchLookup — the uuids a bulk restore or purge asked for and the rows the lookup found.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The requested uuids of a bulk action and the rows found for them.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class BatchLookup {
	/**
	 * Constructor.
	 *
	 * @param array          $ids     The requested uuids.
	 * @param ObjectEntity[] $objects The rows the lookup found.
	 */
	public function __construct(
		private readonly array $ids,
		private readonly array $objects,
	) {
	}//end __construct()

	/**
	 * The outcome once the action handled some of the found rows.
	 *
	 * Every found row that was not handled failed, and so did every requested uuid without a row.
	 *
	 * @param int $done How many of the found rows the action handled.
	 *
	 * @return BatchOutcome The counts.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function outcome(int $done): BatchOutcome {
		$foundIds = [];
		foreach ($this->objects as $object) {
			$foundIds[] = $object->getUuid();
		}

		$notFound = count(array_diff($this->ids, $foundIds));

		return new BatchOutcome(done: $done, failed: count($this->objects) - $done + $notFound, notFound: $notFound);
	}//end outcome()
}//end class
