<?php

/**
 * The HaalCentraal Personen requests BrpPersonProvider sends.
 *
 * Every BRP call is a HAL+JSON POST to `personen`; this builds those requests
 * and the two query bodies the provider asks for by itself: one person by BSN,
 * and the residents of one addressable object.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/integration-brp-audit-metadata/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

use OCA\OpenRegister\Service\Integration\UpstreamRequest;

/**
 * Builds the `personen` requests of the BRP person provider.
 *
 * @spec openspec/changes/integration-brp-audit-metadata/tasks.md
 */
final class BrpPersonenRequests {
	/**
	 * Default field set requested from HaalCentraal. The BRP API requires an
	 * explicit `fields` list on every query. Mirrors the field set pipelinq's
	 * `HaalCentraalClient` requests so the consuming app's normaliser receives
	 * the subtrees it expects.
	 *
	 * @var array<int,string>
	 */
	public const DEFAULT_FIELDS = [
		'burgerservicenummer',
		'naam.voornamen',
		'naam.voorletters',
		'naam.voorvoegsel',
		'naam.geslachtsnaam',
		'naam.adellijkeTitelPredicaat',
		'geboorte.datum',
		'geboorte.plaats',
		'geboorte.land',
		'geslacht',
		'verblijfplaats',
		'indicatieGeheim',
	];

	/**
	 * A HAL+JSON query to the BRP `personen` endpoint.
	 *
	 * @param array<string,mixed> $body         The query body.
	 * @param array<string,mixed> $extraOptions Further connector options, after the body and headers.
	 *
	 * @return UpstreamRequest
	 *
	 * @spec openspec/changes/integration-brp-audit-metadata/tasks.md
	 */
	public function personen(array $body, array $extraOptions=[]): UpstreamRequest {
		return new UpstreamRequest(
			method: 'POST',
			path: 'personen',
			options: array_merge(
				[
					'body' => $body,
					'headers' => ['Accept' => 'application/hal+json', 'Content-Type' => 'application/json'],
				],
				$extraOptions
			)
		);
	}//end personen()

	/**
	 * Build the `RaadpleegMetBurgerservicenummer` query body for the
	 * HaalCentraal `/personen` POST. The BSN list + the explicit `fields`
	 * set are exactly what the API requires.
	 *
	 * @param string $bsn The 9-digit BSN to query.
	 *
	 * @return array<string,mixed> The decoded body (router/CallService
	 *                             JSON-encodes it for the request).
	 *
	 * @spec openspec/changes/integration-brp-audit-metadata/tasks.md
	 */
	public function byBsnBody(string $bsn): array {
		return [
			'type' => 'RaadpleegMetBurgerservicenummer',
			'burgerservicenummer' => [$bsn],
			'fields' => self::DEFAULT_FIELDS,
		];
	}//end byBsnBody()

	/**
	 * The query that counts the residents of one addressable object: only their BSNs are asked, and the
	 * connector keeps the bodies out of its log.
	 *
	 * @param string $addressObjectId The 16-digit addressable object id.
	 *
	 * @return UpstreamRequest
	 *
	 * @spec openspec/changes/integration-brp-audit-metadata/tasks.md
	 */
	public function residentCount(string $addressObjectId): UpstreamRequest {
		return $this->personen(
			body: [
				'type' => 'ZoekMetAdresseerbaarObjectIdentificatie',
				'adresseerbaarObjectIdentificatie' => $addressObjectId,
				'fields' => ['burgerservicenummer'],
			],
			extraOptions: ['withholdBodies' => true]
		);
	}//end residentCount()
}//end class
