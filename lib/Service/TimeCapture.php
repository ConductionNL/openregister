<?php

/**
 * One capture of work in progress: the object, the work and who books it under which commit.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\TimeTrackerLink;

/**
 * What every write of one {@see TimeEntryCaptureService::capture()} shares.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
final class TimeCapture {

	/**
	 * Constructor.
	 *
	 * @param LinkTarget                  $target The object.
	 * @param CapturedTime                $time   The work.
	 * @param array{0: string, 1: string} $owner  The caller and the commit uuid every TimeManager row is written under.
	 */
	public function __construct(
		public readonly LinkTarget $target,
		public readonly CapturedTime $time,
		public readonly array $owner,
	) {
	}//end __construct()

	/**
	 * The caller.
	 *
	 * @return string The caller's uid.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function uid(): string {
		return $this->owner[0];
	}//end uid()

	/**
	 * A new link row of one entry kind, stamped for the object and the caller.
	 *
	 * @param string $type `task` or `time`.
	 * @param string $name The name the link shows.
	 *
	 * @return TimeTrackerLink The unsaved link.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function newLink(string $type, string $name): TimeTrackerLink {
		$link = new TimeTrackerLink();
		$link->setEntryType($type);
		$link->setName($name);
		$this->target->stamp(link: $link, linkedBy: $this->uid());

		return $link;
	}//end newLink()
}//end class
