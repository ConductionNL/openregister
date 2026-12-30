<?php

/**
 * ShaclAttachJob: attach a large shapes document in the background.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Service\Shacl\ShaclAttachRun;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/**
 * Parsing the whole 7 MB GGM shapes file takes about 15 seconds and 160 MB
 * (measured 27 Dec 2026), too long for a request. A document over 1 MiB is
 * therefore attached here: the job fetches it again (the fetcher's cache
 * answers), slices it and stores the slice through the schema update path.
 * The pending record says "preparing" until then, and carries the refusal
 * when the attach fails.
 *
 * Arguments: `schemaId`, `url`, and optionally `provider`, `reference`,
 * `userId` and `mode`.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShaclAttachJob extends QueuedJob
{

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory   $time      The clock.
	 * @param ShaclAttachRun $attachRun Runs the attach and settles its outcome.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly ShaclAttachRun $attachRun,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Attach the document named in the arguments.
	 *
	 * @param mixed $argument The job arguments.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	protected function run($argument): void {
		$this->attachRun->run(argument: $argument);
	}//end run()
}//end class
