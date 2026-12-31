<?php

/**
 * ShaclAttachQueue: a large shapes document queued for the background attach.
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

use OCA\OpenRegister\BackgroundJob\ShaclAttachJob;
use OCA\OpenRegister\Db\Schema;
use OCP\BackgroundJob\IJobList;

/**
 * Records the "preparing" state for the schema and adds a `ShaclAttachJob`
 * whose argument names the schema, the document's URL and how it is attached
 * (provider, reference, who attaches it, mode). The job fetches the document
 * again; the fetcher's cache answers.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShaclAttachQueue
{

	/**
	 * Constructor.
	 *
	 * @param ShaclAttachPending $pending The "preparing" state.
	 * @param IJobList           $jobList The background job list.
	 */
	public function __construct(
		private readonly ShaclAttachPending $pending,
		private readonly IJobList $jobList,
	) {
	}//end __construct()

	/**
	 * Queue the attach of a fetched document.
	 *
	 * @param Schema         $schema   The schema.
	 * @param ShapesDocument $document The document, fetched from a URL.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function queue(Schema $schema, ShapesDocument $document): void {
		$schemaId = (int) $schema->getId();
		$url      = (string) $document->url();
		$this->pending->preparing(schemaId: $schemaId, url: $url);

		$argument = [
			'schemaId' => $schemaId,
			'url' => $url,
			'provider' => ($document->source['provider'] ?? null),
			'reference' => ($document->source['reference'] ?? null),
			'userId' => $document->userId,
			'mode' => $document->mode,
		];
		$this->jobList->add(ShaclAttachJob::class, array_filter($argument, static fn (mixed $value): bool => $value !== null));
	}//end queue()
}//end class
