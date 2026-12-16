<?php

/**
 * DestructionReviewAnswersInterface: the answers a reviewer may give on a destruction-list entry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

/**
 * The answers a reviewer may give on a destruction-list entry.
 *
 * A role of DestructionReviewServiceInterface; type a caller against the role it uses instead of the whole interface.
 */
interface DestructionReviewAnswersInterface {

	/**
	 * Destroy the record. It has reached its disposal date and nothing holds it.
	 */
	public const ANSWER_DESTROY = 'destroy';

	/**
	 * Keep the record, on a new disposal date, for a recorded reason.
	 */
	public const ANSWER_RETAIN = 'retain';

	/**
	 * Hand the record to an e-Depot rather than destroy it.
	 */
	public const ANSWER_TRANSFER = 'transfer';

	/**
	 * Anonymise the record rather than destroy it: it stays, without what identifies a person.
	 *
	 * The same value as Appraisal::ANONYMISE, the archival action it answers with.
	 * The entry is withheld from destruction; the anonymisation itself runs
	 * through the schema's declared profile, never as a destruction.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public const ANSWER_ANONYMISE = 'anonymise';

	/**
	 * The four answers a reviewer may give, and no others.
	 *
	 * @var string[]
	 */
	public const ANSWERS = [
		self::ANSWER_DESTROY,
		self::ANSWER_RETAIN,
		self::ANSWER_TRANSFER,
		self::ANSWER_ANONYMISE,
	];
}//end interface
