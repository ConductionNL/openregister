<?php

/**
 * OpenRegister Example Set Undeclared Rows
 *
 * Lets go of the rows of one part that a fragment no longer declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * Releases the rows a fragment stopped declaring.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */
class ExampleSetUndeclaredRows {
	/**
	 * Let go of the rows of one part that the fragment no longer declares.
	 *
	 * @param array<string, mixed> $fragment The fragment.
	 * @param string               $part     The part (`tasks`, `views`).
	 * @param string               $noun     The singular noun of the part.
	 * @param RecordLedger         $ledger   The report and the record.
	 *
	 * @return bool Whether the record changed.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExampleSetRecord::letGoUndeclared() is a pure function of its arguments, shared by every part.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	public function letGo(array $fragment, string $part, string $noun, RecordLedger $ledger): bool {
		$declaring = new FragmentPart(fragment: $fragment, part: new ExampleSetRecordPart(part: $part, noun: $noun));

		return ExampleSetRecord::letGoUndeclared(declaring: $declaring, ledger: $ledger) === true;
	}//end letGo()
}//end class
