<?php

/**
 * BRP Personen Query
 *
 * Builds the HaalCentraal Personen v2.0 `POST personen` requests the BRP
 * provider sends: the lookup by BSN, the family calls and the residents count.
 * The BSN travels in the request body only, never in the path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-10-05-integration-brp-haalcentraal/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

use OCA\OpenRegister\Service\Integration\UpstreamRequest;

/**
 * The HaalCentraal `personen` requests of the BRP provider.
 *
 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-brp-haalcentraal-person-lookup
 */
final class BrpPersonenQuery {

	/**
	 * Default field set requested from HaalCentraal. The BRP API requires an
	 * explicit `fields` list on every query. Mirrors the field set pipelinq's
	 * `HaalCentraalClient` requests so the consuming app's normaliser receives
	 * the subtrees it expects.
	 *
	 * @var array<int,string>
	 */
	private const DEFAULT_FIELDS = [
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
	 * The `RaadpleegMetBurgerservicenummer` lookup of one BSN with the default
	 * fields, exactly what the API requires.
	 *
	 * @param string $bsn The 9-digit BSN to query.
	 *
	 * @return UpstreamRequest
	 *
	 * @spec openspec/changes/archive/2026-10-05-integration-brp-haalcentraal/tasks.md
	 */
	public function lookupRequest(string $bsn): UpstreamRequest {
		return $this->personenRequest(
			body: [
				'type' => 'RaadpleegMetBurgerservicenummer',
				'burgerservicenummer' => [$bsn],
				'fields' => self::DEFAULT_FIELDS,
			]
		);
	}//end lookupRequest()

	/**
	 * A `RaadpleegMetBurgerservicenummer` call of the family lookup (design D1).
	 *
	 * @param array<int,string> $bsns   The BSNs asked.
	 * @param array<int,string> $fields The fields asked.
	 *
	 * @return UpstreamRequest
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public function familyRequest(array $bsns, array $fields): UpstreamRequest {
		return $this->personenRequest(
			body: ['type' => 'RaadpleegMetBurgerservicenummer', 'burgerservicenummer' => array_values($bsns), 'fields' => $fields]
		);
	}//end familyRequest()

	/**
	 * The `ZoekMetAdresseerbaarObjectIdentificatie` call asking only the BSN field, with the
	 * bodies withheld from the connector's log.
	 *
	 * @param string $addressObjectId The 16-digit adresseerbaarObjectIdentificatie.
	 *
	 * @return UpstreamRequest
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-brp-count-of-residents-at-an-address-object
	 */
	public function residentCountRequest(string $addressObjectId): UpstreamRequest {
		return $this->personenRequest(
			body: [
				'type' => 'ZoekMetAdresseerbaarObjectIdentificatie',
				'adresseerbaarObjectIdentificatie' => $addressObjectId,
				'fields' => ['burgerservicenummer'],
			],
			extraOptions: ['withholdBodies' => true]
		);
	}//end residentCountRequest()

	/**
	 * A HAL+JSON query to the BRP `personen` endpoint.
	 *
	 * @param array<string,mixed> $body         The query body.
	 * @param array<string,mixed> $extraOptions Further connector options, after the body and headers.
	 *
	 * @return UpstreamRequest
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-brp-haalcentraal-person-lookup
	 */
	public function personenRequest(array $body, array $extraOptions=[]): UpstreamRequest {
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
	}//end personenRequest()
}//end class
