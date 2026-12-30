<?php

/**
 * ShaclAttachOutcome: what a background shapes attach leaves behind.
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
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Clears the "preparing" state when the slice is in the block, keeps a
 * refusal on it so the Shapes tab can show why, and logs a failure that is
 * not a refusal, recording only that the server log has the reason.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShaclAttachOutcome
{

	/**
	 * Constructor.
	 *
	 * @param ShaclAttachPending $pending The "preparing" state.
	 * @param LoggerInterface    $logger  The logger.
	 */
	public function __construct(
		private readonly ShaclAttachPending $pending,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The slice is in the block.
	 *
	 * @param int $schemaId The schema.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function done(int $schemaId): void {
		$this->pending->clear(schemaId: $schemaId);
	}//end done()

	/**
	 * The document or its fetch was refused.
	 *
	 * @param int                                              $schemaId The schema.
	 * @param ShaclConfigurationException|SchemaFetchException $refusal  The refusal.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function refused(int $schemaId, ShaclConfigurationException|SchemaFetchException $refusal): void {
		if ($refusal instanceof ShaclConfigurationException) {
			$this->pending->failed(
				schemaId: $schemaId,
				refusal: ['error' => $refusal->getErrorCode(), 'message' => $refusal->getMessage(), 'detail' => $refusal->getDetail()]
			);
			return;
		}

		$this->pending->failed(
			schemaId: $schemaId,
			refusal: ['error' => $refusal->errorCode, 'message' => $refusal->getMessage(), 'detail' => array_diff_key($refusal->detail, ['previous' => true])]
		);
	}//end refused()

	/**
	 * The attach failed for a reason that is not a refusal.
	 *
	 * @param int       $schemaId The schema.
	 * @param Throwable $failure  The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function failed(int $schemaId, Throwable $failure): void {
		$this->logger->error(message: '[ShaclAttachJob] The shapes could not be attached', context: ['schemaId' => $schemaId, 'exception' => $failure]);
		$this->pending->failed(
			schemaId: $schemaId,
			refusal: ['error' => 'shapes_attach_failed', 'message' => 'The shapes could not be attached; the server log has the reason.']
		);
	}//end failed()

	/**
	 * The job argument names no schema or URL.
	 *
	 * @param mixed $argument The argument.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function malformed(mixed $argument): void {
		$this->logger->error(message: '[ShaclAttachJob] Missing schemaId or url in the job arguments', context: ['argument' => $argument]);
	}//end malformed()
}//end class
