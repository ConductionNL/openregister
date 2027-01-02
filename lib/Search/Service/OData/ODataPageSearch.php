<?php

/**
 * ODataPageSearch — the query options and the search of an OData entity set page.
 *
 * Translates the request's query options (refusing an invalid one) and runs
 * the page search through `searchObjectsPaginated()` with RBAC and
 * multi-tenancy on, the same search the REST list runs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\OData
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\OData;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\EncryptedFieldFilterException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectAccess;

/**
 * The page search of {@see ODataService::entitySet()}.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */
final class ODataPageSearch {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Runs the search.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * The request's query options, translated; an invalid option or a `$select` of an unknown name is refused.
	 *
	 * @param ODataQueryTranslator $translator The translator of the entity set.
	 * @param array<string, mixed> $params     The request parameters.
	 *
	 * @return array{params: array<string, mixed>, select: list<string>|null, top: int|null, skip: int, limit: int}
	 *
	 * @throws ODataRefusal When an option is invalid or selects an unknown name.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function translatedOptions(ODataQueryTranslator $translator, array $params): array {
		try {
			$options = $translator->translate(params: $params);
		} catch (InvalidArgumentException $e) {
			throw ODataRefusal::badRequest(message: $e->getMessage());
		}

		foreach (($options['select'] ?? []) as $name) {
			if ($translator->isSelectable(name: $name) === false) {
				throw ODataRefusal::badRequest(message: '$select: "'.$name.'" is not a property of this entity set');
			}
		}

		return $options;
	}//end translatedOptions()

	/**
	 * One page of the pair's objects, with RBAC and multitenancy applied.
	 *
	 * @param array{0: Register, 1: Schema} $pair          The register and schema.
	 * @param array<string, mixed>          $requestParams The translated search parameters.
	 *
	 * @return array<string, mixed> The paginated search result.
	 *
	 * @throws ODataRefusal When the filter addresses an encrypted field.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function search(array $pair, array $requestParams): array {
		[$register, $schema] = $pair;
		$this->objects->setRegister($register);
		$this->objects->setSchema($schema);
		$query = $this->objects->buildSearchQuery(
			requestParams: $requestParams,
			register: $register->getId(),
			schema: $schema->getId()
		);

		try {
			return $this->objects->searchObjectsPaginated(query: $query, access: ObjectAccess::Scoped);
		} catch (EncryptedFieldFilterException $e) {
			throw ODataRefusal::badRequest(message: $e->getMessage());
		}
	}//end search()
}//end class
