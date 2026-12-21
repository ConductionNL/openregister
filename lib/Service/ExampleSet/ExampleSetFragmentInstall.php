<?php

/**
 * OpenRegister Example Set Fragment Install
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

use Closure;

/**
 * Installs the rows of one fragment for one part, and lets go of the held rows it no longer declares.
 *
 * ExampleSetEngineRows::installFragment() builds it with new, handing over its own
 * refusal and fill-context steps, and delegates here.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-the-record-lets-go-of-a-held-entry-the-set-no-longer-declares
 */
final class ExampleSetFragmentInstall {

	/**
	 * Constructor.
	 *
	 * @param Closure $refusal The part's refusalIn(): why a filled row cannot be written in this run, or ''.
	 * @param Closure $fill    The part's fillContext(): the context its rows are filled in.
	 */
	public function __construct(
		/** @var Closure(FilledRow, array<string, mixed>): string */
		private readonly Closure $refusal,
		/** @var Closure(array<string, mixed>): array<string, mixed> */
		private readonly Closure $fill,
	) {
	}//end __construct()

	/**
	 * Write the rows of one fragment that the record does not hold, and let go of the held ones it no longer declares.
	 *
	 * @param ExampleSetEngineRows    $rows   The part the rows belong to.
	 * @param ExampleSetFragmentWrite $write  The fragment, the context placeholders draw on and their filler.
	 * @param RecordLedger            $ledger The report and the record, held by reference.
	 *
	 * @return bool Whether the record changed and is to be written.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExampleSetRecord::letGoUndeclared() is a pure function of its arguments, shared by every part.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-record-lets-go-of-a-held-entry-the-set-no-longer-declares
	 */
	public function install(ExampleSetEngineRows $rows, ExampleSetFragmentWrite $write, RecordLedger $ledger): bool {
		$fragment = $write->fragment;
		$install  = new ExampleSetRowInstall(rows: $rows, refusal: $this->refusal, fill: $this->fill, values: $write->values);
		$changed  = $install->fragment(write: $write, ledger: $ledger);
		$part     = new ExampleSetRecordPart(part: $rows->part(), noun: $rows->noun());
		if (ExampleSetRecord::letGoUndeclared(declaring: new FragmentPart(fragment: $fragment, part: $part), ledger: $ledger) === true) {
			$changed = true;
		}

		return $changed;
	}//end install()
}//end class
