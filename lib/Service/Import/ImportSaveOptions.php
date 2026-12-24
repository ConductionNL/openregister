<?php

/**
 * ImportSaveOptions: the save options of an import write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;

/**
 * Options of a bulk write and of a single-row write, both without validation: the row was validated when it was decided.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
final class ImportSaveOptions {

	/**
	 * The options of a batch write.
	 *
	 * @param ImportRun $run The run.
	 *
	 * @return BulkSaveOptions The options.
	 */
	public function bulk(ImportRun $run): BulkSaveOptions {
		$destination = $run->destination;

		return new BulkSaveOptions(
			defaults: new BulkBatchDefaults(register: $destination->register, schema: $destination->schema),
			validation: false,
			events: false
		);
	}//end bulk()

	/**
	 * The options of a single-row write.
	 *
	 * @param ImportRun $run The run.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	public function row(ImportRun $run): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $run->destination->register, schema: $run->destination->schema),
			policy: new SavePolicy(validation: false),
			actor: new SaveActor(currentUser: $run->currentUser)
		);
	}//end row()
}//end class
