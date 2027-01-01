<?php

/**
 * OpenRegister time tracker entry info
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TimeTracker
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\TimeTracker;

use DateTime;
use OCA\OpenRegister\Db\TimeTrackerLink;
use Throwable;

/**
 * The cached metadata of a linked TimeManager entry: read from an upstream
 * row, and written onto a link row when it differs from what is cached.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
final class TimeTrackerEntryInfo {

	/**
	 * Apply refreshed upstream metadata onto a link row. Returns whether
	 * any of the denormalised fields actually changed (so the reconcile
	 * stats can distinguish "in sync" from "rewritten").
	 *
	 * @param TimeTrackerLink $link The link row.
	 * @param array<string,mixed> $info Normalised upstream info.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function applyTo(TimeTrackerLink $link, array $info): bool {
		$changed = $this->refreshName(link: $link, name: (string)($info['name'] ?? ''));
		$changed = $this->refreshDuration(link: $link, duration: $info['duration'] ?? null) || $changed;
		$changed = $this->refreshBillable(link: $link, billable: $info['billable'] ?? null) || $changed;
		$changed = $this->refreshStartedAt(link: $link, startedAt: $info['startedAt'] ?? null) || $changed;

		return $changed;
	}//end applyTo()

	/**
	 * Take a non-empty upstream name that differs from the cached one.
	 *
	 * @param TimeTrackerLink $link The link row.
	 * @param string          $name Upstream name.
	 *
	 * @return bool Whether it changed.
	 */
	private function refreshName(TimeTrackerLink $link, string $name): bool {
		if ($name === '' || $name === (string)$link->getName()) {
			return false;
		}

		$link->setName($name);
		return true;
	}//end refreshName()

	/**
	 * Take an upstream duration that differs from the cached one.
	 *
	 * @param TimeTrackerLink $link     The link row.
	 * @param mixed           $duration Upstream duration, null when unknown.
	 *
	 * @return bool Whether it changed.
	 */
	private function refreshDuration(TimeTrackerLink $link, mixed $duration): bool {
		if ($duration === null || (int)$duration === (int)$link->getDuration()) {
			return false;
		}

		$link->setDuration((int)$duration);
		return true;
	}//end refreshDuration()

	/**
	 * Take an upstream billable flag that differs from the cached one.
	 *
	 * @param TimeTrackerLink $link     The link row.
	 * @param mixed           $billable Upstream flag, null when unknown.
	 *
	 * @return bool Whether it changed.
	 */
	private function refreshBillable(TimeTrackerLink $link, mixed $billable): bool {
		if ($billable === null || (bool)$billable === (bool)$link->getBillable()) {
			return false;
		}

		$link->setBillable((bool)$billable);
		return true;
	}//end refreshBillable()

	/**
	 * Take an upstream start time that differs from the cached one.
	 *
	 * @param TimeTrackerLink $link      The link row.
	 * @param mixed           $startedAt Upstream start, a DateTime or null.
	 *
	 * @return bool Whether it changed.
	 */
	private function refreshStartedAt(TimeTrackerLink $link, mixed $startedAt): bool {
		if ($startedAt instanceof DateTime === false) {
			return false;
		}

		$cached = $link->getStartedAt();
		if ($cached !== null && $startedAt->getTimestamp() === $cached->getTimestamp()) {
			return false;
		}

		$link->setStartedAt($startedAt);
		return true;
	}//end refreshStartedAt()

	/**
	 * Normalise a raw upstream row into the entry-info shape.
	 *
	 * @param object $row Raw upstream row.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function fromRow(object $row): array {
		return [
			'name' => $this->stringProperty(row: $row, property: 'name'),
			'duration' => $this->durationOf(row: $row),
			'billable' => $this->billableOf(row: $row),
			'startedAt' => $this->startedAtOf(row: $row),
		];
	}//end fromRow()

	/**
	 * A row property as a string, '' when it is not set.
	 *
	 * @param object $row      Raw upstream row.
	 * @param string $property Property name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function stringProperty(object $row, string $property): string {
		if (isset($row->{$property}) === true) {
			return (string)$row->{$property};
		}

		return '';
	}//end stringProperty()

	/**
	 * A row's duration, null when unset or empty.
	 *
	 * @param object $row Raw upstream row.
	 *
	 * @return int|null
	 */
	private function durationOf(object $row): ?int {
		if (isset($row->duration) === true && $row->duration !== '') {
			return (int)$row->duration;
		}

		return null;
	}//end durationOf()

	/**
	 * A row's billable flag: TimeManager's `payed` (0 means billable), else `billable`, else null.
	 *
	 * @param object $row Raw upstream row.
	 *
	 * @return bool|null
	 */
	private function billableOf(object $row): ?bool {
		if (isset($row->payed) === true) {
			return ((int)$row->payed) === 0;
		}

		if (isset($row->billable) === true) {
			return (bool)$row->billable;
		}

		return null;
	}//end billableOf()

	/**
	 * A row's start time, null when unset, empty or unreadable.
	 *
	 * @param object $row Raw upstream row.
	 *
	 * @return DateTime|null
	 */
	private function startedAtOf(object $row): ?DateTime {
		if (isset($row->start) === false || (string)$row->start === '') {
			return null;
		}

		try {
			return new DateTime((string)$row->start);
		} catch (Throwable $e) {
			return null;
		}
	}//end startedAtOf()
}//end class
