<?php

/**
 * Repairs the allOf use of a schema inside a generated OpenAPI document.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

/**
 * Keeps the usable items of a schema's allOf, for OasReferenceRepair, and reports an allOf it removes.
 *
 * @spec openspec/specs/oas-validation/spec.md
 */
class OasAllOfRepair {

	/**
	 * Constructor.
	 *
	 * @param OasValidationReport $report Receives what was repaired
	 */
	public function __construct(
		private readonly OasValidationReport $report,
	) {
	}//end __construct()

	/**
	 * Keep only the allOf items that carry a $ref, a type or properties; drop an allOf left empty.
	 *
	 * @param array<string, mixed> $schema  The schema
	 * @param string               $context The schema's path, for the report
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public function repair(array &$schema, string $context): void {
		if (isset($schema['allOf']) === false) {
			return;
		}

		$usable = $this->usableAllOfItems(allOf: $schema['allOf']);
		if ($usable !== []) {
			$schema['allOf'] = $usable;
			return;
		}

		if (is_array($schema['allOf']) === true && empty($schema['allOf']) === false) {
			$this->reportRemovedAllOf(context: $context);
		}

		unset($schema['allOf']);
	}//end repair()

	/**
	 * Report an allOf removed for having no usable item.
	 *
	 * @param string $context The schema's path
	 *
	 * @return void
	 */
	private function reportRemovedAllOf(string $context): void {
		$this->report->addAutoCorrection(
			issue: new OasIssue(
				path: $context . '.allOf',
				message: 'allOf with no valid items was removed.',
				code: OasValidationReport::CODE_INVALID_ALLOF
			)
		);
	}//end reportRemovedAllOf()

	/**
	 * The usable items of an allOf value.
	 *
	 * @param mixed $allOf The allOf value
	 *
	 * @return list<array<int|string, mixed>> The items
	 */
	private function usableAllOfItems(mixed $allOf): array {
		if (is_array($allOf) === false) {
			return [];
		}

		return array_values(
			array_filter($allOf, fn ($item): bool => is_array($item) === true && $this->isUsableAllOfItem(item: $item))
		);
	}//end usableAllOfItems()

	/**
	 * Whether an allOf item carries a non-empty string $ref, a type or properties.
	 *
	 * @param array<int|string, mixed> $item The item
	 *
	 * @return bool
	 */
	private function isUsableAllOfItem(array $item): bool {
		if (empty($item['$ref']) === false && is_string($item['$ref']) === true) {
			return true;
		}

		return ($item['type'] ?? null) !== null || ($item['properties'] ?? null) !== null;
	}//end isUsableAllOfItem()
}//end class
