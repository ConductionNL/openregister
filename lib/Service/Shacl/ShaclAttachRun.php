<?php

/**
 * ShaclAttachRun: one run of the background shapes attach.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use Throwable;

/**
 * Runs the attach a `ShaclAttachJob` names and settles its outcome: done,
 * refused (kept on the pending record), or failed (logged).
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShaclAttachRun
{

	/**
	 * Constructor.
	 *
	 * @param ShaclAttachStep    $step    The attach.
	 * @param ShaclAttachOutcome $outcome What the attach leaves behind.
	 */
	public function __construct(
		private readonly ShaclAttachStep $step,
		private readonly ShaclAttachOutcome $outcome,
	) {
	}//end __construct()

	/**
	 * Attach the document the job argument names.
	 *
	 * @param mixed $argument The job argument: `schemaId`, `url`, and optionally `provider`, `reference`, `userId` and `mode`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function run(mixed $argument): void {
		if (is_array($argument) === false || isset($argument['schemaId'], $argument['url']) === false) {
			$this->outcome->malformed(argument: $argument);
			return;
		}

		$schemaId = (int) $argument['schemaId'];
		try {
			$this->step->attach(argument: $argument);
			$this->outcome->done(schemaId: $schemaId);
		} catch (ShaclConfigurationException | SchemaFetchException $refusal) {
			$this->outcome->refused(schemaId: $schemaId, refusal: $refusal);
		} catch (Throwable $failure) {
			$this->outcome->failed(schemaId: $schemaId, failure: $failure);
		}
	}//end run()
}//end class
