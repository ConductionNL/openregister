<?php

/**
 * ShaclAttachStep: the background attach of one queued shapes document.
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
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;

/**
 * Loads the schema the job names and attaches the document at its URL in
 * full, without the size route that queued it (the fetcher's cache answers
 * the second fetch).
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShaclAttachStep
{

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemas Loads the schema.
	 * @param ShapesAttachRequest   $request Fetches and attaches the document.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly ShapesAttachRequest $request,
	) {
	}//end __construct()

	/**
	 * Attach the document the job argument names.
	 *
	 * @param array<string, mixed> $argument `schemaId`, `url`, and optionally `provider`, `reference`, `userId` and `mode`.
	 *
	 * @return void
	 *
	 * @throws ShaclConfigurationException A refusal of the document.
	 * @throws SchemaFetchException A refusal of the fetch.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function attach(array $argument): void {
		$schema = $this->schemas->find(id: (int) $argument['schemaId'], _rbac: false, _multitenancy: false);
		$this->request->attachUrl(schema: $schema, request: ['inline' => true] + $argument);
	}//end attach()
}//end class
