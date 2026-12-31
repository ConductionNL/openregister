<?php

/**
 * Lets go of the held rows of a part that a fragment no longer declares.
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
 * The let-go step of an engine row kind's install.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ExampleSetRecord::letGoUndeclared() is a pure function of its arguments, shared by every part.
 */
final class ExampleSetLetGo {

	/**
	 * Let go of the held entries of the part the fragment no longer declares.
	 *
	 * @param array<string, mixed> $fragment The fragment.
	 * @param string               $part     The part's key.
	 * @param string               $noun     What one row of the part is called.
	 * @param RecordLedger         $ledger   The report and the record.
	 *
	 * @return bool Whether the record changed.
	 */
	public function undeclared(array $fragment, string $part, string $noun, RecordLedger $ledger): bool {
		$recordPart = new ExampleSetRecordPart(part: $part, noun: $noun);

		return ExampleSetRecord::letGoUndeclared(declaring: new FragmentPart(fragment: $fragment, part: $recordPart), ledger: $ledger);
	}//end undeclared()

}//end class
