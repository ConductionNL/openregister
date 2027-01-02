<?php

/**
 * OpenRegister DeepLinkObject DTO
 *
 * The object a deep link is asked for: its register, its schema and its data.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Dto
 * @package  OCA\OpenRegister\Dto
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deep-link-registry/spec.md#requirement-deep-link-registry-shall-resolve-urls-for-unified-search-results
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Dto;

/**
 * The object a deep link is asked for.
 *
 * The register and schema pick the app that claimed the pair; the data fills the
 * placeholders of that app's URL template. Built with for() and then withData(),
 * so no unit takes more than two values.
 *
 * @spec openspec/specs/deep-link-registry/spec.md#requirement-deep-link-registry-shall-resolve-urls-for-unified-search-results
 */
final class DeepLinkObject {

	/**
	 * Constructor.
	 *
	 * @param array{0: int, 1: int} $pair       The register id and the schema id.
	 * @param array<string, mixed>  $objectData The object data for the placeholders.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-deep-link-registry-shall-resolve-urls-for-unified-search-results
	 */
	private function __construct(private readonly array $pair, public readonly array $objectData) {
	}//end __construct()

	/**
	 * The object of a register and schema, without data yet.
	 *
	 * @param int $registerId The register database id.
	 * @param int $schemaId   The schema database id.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-deep-link-registry-shall-resolve-urls-for-unified-search-results
	 */
	public static function for(int $registerId, int $schemaId): self {
		return new self(pair: [$registerId, $schemaId], objectData: []);
	}//end for()

	/**
	 * The same register and schema, with this object data.
	 *
	 * @param array<string, mixed> $objectData The object data for the placeholders.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-deep-link-registry-shall-resolve-urls-for-unified-search-results
	 */
	public function withData(array $objectData): self {
		return new self(pair: $this->pair, objectData: $objectData);
	}//end withData()

	/**
	 * The register database id.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-deep-link-registry-shall-resolve-urls-for-unified-search-results
	 */
	public function registerId(): int {
		return $this->pair[0];
	}//end registerId()

	/**
	 * The schema database id.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-deep-link-registry-shall-resolve-urls-for-unified-search-results
	 */
	public function schemaId(): int {
		return $this->pair[1];
	}//end schemaId()
}//end class
