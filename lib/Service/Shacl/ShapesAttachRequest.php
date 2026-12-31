<?php

/**
 * ShapesAttachRequest: attach the shapes at a URL to a schema.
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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;

/**
 * The entry point of an attach by URL or provider: it fetches the document
 * once and hands it to the route, which attaches it in the request or queues
 * it when it is over 1 MiB.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShapesAttachRequest
{

	/**
	 * Constructor.
	 *
	 * @param ShapesSource      $sources Fetches the document.
	 * @param ShapesAttachRoute $route   Attaches it now or queues it.
	 */
	public function __construct(
		private readonly ShapesSource $sources,
		private readonly ShapesAttachRoute $route,
	) {
	}//end __construct()

	/**
	 * Attach the shapes at a URL to a schema.
	 *
	 * @param Schema               $schema  The schema.
	 * @param array<string, mixed> $request `url`, and optionally `provider`, `reference`, `userId`, `mode`, and `inline`
	 *                                      (true attaches now whatever the size: the background job's own call).
	 *
	 * @return array{queued: bool, schema: Schema} Whether the attach was queued, and the schema (updated when it was not).
	 *
	 * @throws ShaclConfigurationException A refusal of the document.
	 * @throws SchemaFetchException unsafe_url, provider_unreachable or document_too_large.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function attachUrl(Schema $schema, array $request): array {
		$document = $this->sources->fromUrl(url: (string) $request['url'], via: array_intersect_key($request, ['provider' => true, 'reference' => true]));
		$document = $document->with(about: array_intersect_key($request, ['userId' => true, 'mode' => true]));

		if (($request['inline'] ?? false) === true) {
			return ['queued' => false, 'schema' => $this->route->attachNow(schema: $schema, document: $document)];
		}

		return $this->route->attach(schema: $schema, document: $document);
	}//end attachUrl()
}//end class
