<?php

/**
 * OpenAPI document naming repair
 *
 * Makes the operationIds of a generated OpenAPI document unique and declares
 * every tag an operation uses, reporting each auto-correction; warns about
 * declared tags no operation uses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/oas-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

/**
 * Repairs operationIds and tags of a generated OpenAPI document.
 *
 * @spec openspec/specs/oas-validation/spec.md
 */
final class OasNamingRepair
{

	/**
	 * The document being repaired, by reference.
	 *
	 * @var array<string, mixed>
	 */
	private array $oas = [];

	/**
	 * The report the corrections and warnings are written to.
	 *
	 * @var OasValidationReport
	 */
	private OasValidationReport $report;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->report = new OasValidationReport();
	}//end __construct()

	/**
	 * Make operationIds unique and reconcile the declared and used tags.
	 *
	 * @param array<string, mixed> $oas    The document, repaired in place.
	 * @param OasValidationReport  $report The report the issues go to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public function repair(array &$oas, OasValidationReport $report): void {
		$this->oas = &$oas;
		$this->report = $report;
		$this->validateOperationIdUniqueness();
		$this->validateTagConsistency();
	}//end repair()

	/**
	 * Walk every operation and ensure operationIds are unique. Collisions are
	 * deduplicated in place by appending a numeric suffix (`_2`, `_3`, ...).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 */
	private function validateOperationIdUniqueness(): void {
		if (isset($this->oas['paths']) === false || is_array($this->oas['paths']) === false) {
			return;
		}

		$seen = [];
		foreach (array_keys($this->oas['paths']) as $pathName) {
			if (is_array($this->oas['paths'][$pathName]) === true) {
				$this->dedupeOperationIds(pathName: $pathName, seen: $seen);
			}
		}
	}//end validateOperationIdUniqueness()

	/**
	 * Rename the operationIds under one path that an earlier operation already took.
	 *
	 * @param int|string        $pathName The path.
	 * @param array<string,int> $seen     Use count per operationId taken so far.
	 *
	 * @return void
	 */
	private function dedupeOperationIds(int|string $pathName, array &$seen): void {
		foreach ($this->oas['paths'][$pathName] as $method => &$operation) {
			$original = $this->operationIdOf(operation: $operation);
			if ($original === '') {
				continue;
			}

			$candidate = $this->claimOperationId(seen: $seen, operationId: $original);
			if ($candidate !== $original) {
				$operation['operationId'] = $candidate;
				$message = 'Duplicate operationId "' . $original . '" auto-renamed to "' . $candidate . '".';
				$path    = 'paths.' . $pathName . '.' . $method . '.operationId';
				$this->report->addAutoCorrection(issue: new OasIssue(path: $path, message: $message, code: OasValidationReport::CODE_DUPLICATE_OPERATION_ID));
			}
		}

		unset($operation);
	}//end dedupeOperationIds()

	/**
	 * Take an operationId: the id itself when free, otherwise the first free `_2`, `_3`, ... form.
	 *
	 * @param array<string,int> $seen        Use count per operationId taken so far.
	 * @param string            $operationId The wanted operationId.
	 *
	 * @return string The operationId taken.
	 */
	private function claimOperationId(array &$seen, string $operationId): string {
		if (isset($seen[$operationId]) === false) {
			$seen[$operationId] = 1;
			return $operationId;
		}

		do {
			$seen[$operationId]++;
			$candidate = $operationId . '_' . $seen[$operationId];
		} while (isset($seen[$candidate]) === true);

		$seen[$candidate] = 1;
		return $candidate;
	}//end claimOperationId()

	/**
	 * The operationId of an operation; '' when it is not an operation or has none.
	 *
	 * @param mixed $operation A path item entry.
	 *
	 * @return string The operationId.
	 */
	private function operationIdOf($operation): string {
		if (is_array($operation) === false || isset($operation['operationId']) === false) {
			return '';
		}

		return (string)$operation['operationId'];
	}//end operationIdOf()

	/**
	 * Cross-check declared `tags` against tag references in path operations.
	 *
	 * - Every tag referenced by an operation MUST exist in the top-level tags array
	 *   (orphan tag → auto-injected with a generated description, warning logged).
	 * - Every tag defined at the top level SHOULD be referenced by at least one
	 *   operation (unused tag → warning only, not auto-removed).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function validateTagConsistency(): void {
		$declaredTags = $this->declaredTags();
		$usedTags = $this->usedTags();
		$this->addOrphanTags(declaredTags: $declaredTags, usedTags: $usedTags);
		$this->reportUnusedTags(declaredTags: $declaredTags, usedTags: $usedTags);
	}//end validateTagConsistency()

	/**
	 * The top-level tag names, each with its index in the tags array.
	 *
	 * @return array<string,int|string> Index by tag name.
	 */
	private function declaredTags(): array {
		$declaredTags = [];
		foreach (($this->oas['tags'] ?? []) as $idx => $tagDef) {
			if (is_array($tagDef) === true && isset($tagDef['name']) === true) {
				$declaredTags[(string)$tagDef['name']] = $idx;
			}
		}

		return $declaredTags;
	}//end declaredTags()

	/**
	 * The tag names operations use, each with the paths of the operations using it.
	 *
	 * @return array<string,array<int,string>> Operation paths by tag name.
	 */
	private function usedTags(): array {
		$usedTags = [];
		foreach (($this->oas['paths'] ?? []) as $pathName => $pathItem) {
			if (is_array($pathItem) === false) {
				continue;
			}

			foreach ($pathItem as $method => $operation) {
				foreach ($this->operationTags(operation: $operation) as $tagName) {
					$usedTags[$tagName][] = 'paths.' . $pathName . '.' . $method;
				}
			}
		}

		return $usedTags;
	}//end usedTags()

	/**
	 * The non-empty string tags of an operation.
	 *
	 * @param mixed $operation A path item entry.
	 *
	 * @return array<int,string> The tag names.
	 */
	private function operationTags($operation): array {
		if (is_array($operation) === false || is_array($operation['tags'] ?? []) === false) {
			return [];
		}

		return array_filter(($operation['tags'] ?? []), fn ($tagName): bool => is_string($tagName) === true && $tagName !== '');
	}//end operationTags()

	/**
	 * Declare, with a generated description, every used tag that is not declared.
	 *
	 * @param array<string,int|string>         $declaredTags Index by declared tag name.
	 * @param array<string,array<int,string>> $usedTags     Operation paths by used tag name.
	 *
	 * @return void
	 */
	private function addOrphanTags(array $declaredTags, array $usedTags): void {
		foreach ($usedTags as $tagName => $usages) {
			if (isset($declaredTags[$tagName]) === true) {
				continue;
			}

			$this->oas['tags'][] = ['name' => $tagName, 'description' => 'Operations for ' . $tagName];
			$this->report->addAutoCorrection(
				issue: new OasIssue(
					path: $usages[0],
					message: 'Tag "' . $tagName . '" used by operations but not declared in top-level tags; auto-added.',
					code: OasValidationReport::CODE_ORPHAN_TAG
				)
			);
		}
	}//end addOrphanTags()

	/**
	 * Warn about every declared tag no operation uses.
	 *
	 * @param array<string,int|string>         $declaredTags Index by declared tag name.
	 * @param array<string,array<int,string>> $usedTags     Operation paths by used tag name.
	 *
	 * @return void
	 */
	private function reportUnusedTags(array $declaredTags, array $usedTags): void {
		foreach (array_diff_key($declaredTags, $usedTags) as $tagName => $idx) {
			$this->report->addWarning(
				issue: new OasIssue(
					path: 'tags[' . $idx . '].name',
					message: 'Top-level tag "' . $tagName . '" is declared but not referenced by any operation.',
					code: OasValidationReport::CODE_UNUSED_TAG
				)
			);
		}
	}//end reportUnusedTags()

}//end class
