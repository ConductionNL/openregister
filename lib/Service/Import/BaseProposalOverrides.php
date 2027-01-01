<?php

/**
 * BaseProposalOverrides: the administrator's title and slug changes applied to a base proposal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * Applies the administrator's register and schema renames to a proposal and keeps the references to renamed schemas.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
class BaseProposalOverrides {

	/**
	 * The proposal with the administrator's changes to register and schema titles and slugs.
	 *
	 * @param array<string, mixed> $proposal  The proposal.
	 * @param array<string, mixed> $overrides The changes.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public static function apply(array $proposal, array $overrides): array {
		$proposal['register'] = self::withTitleAndSlug(target: $proposal['register'], changes: (array) ($overrides['register'] ?? []));

		$renamed = [];
		foreach ($proposal['schemas'] as $table => $schema) {
			$changes = (array) ($overrides['schemas'][$table] ?? []);
			$proposal['schemas'][$table] = self::withTitleAndSlug(target: $schema, changes: $changes);
			$renamed[$schema['slug']]    = $proposal['schemas'][$table]['slug'];
		}

		// A renamed schema keeps the references other schemas make to it.
		return self::withRenamedReferences(proposal: $proposal, renamed: $renamed);
	}//end apply()

	/**
	 * A register or schema proposal with the non-blank title and slug changes applied, trimmed.
	 *
	 * @param array<string, mixed> $target  The register or schema proposal.
	 * @param array<string, mixed> $changes The administrator's changes to it.
	 *
	 * @return array<string, mixed>
	 */
	private static function withTitleAndSlug(array $target, array $changes): array {
		foreach (['title', 'slug'] as $key) {
			$value = trim((string) ($changes[$key] ?? ''));
			if ($value !== '') {
				$target[$key] = $value;
			}
		}

		return $target;
	}//end withTitleAndSlug()

	/**
	 * The proposal with every `$ref` and `items.$ref` to a renamed schema pointing at its new slug.
	 *
	 * @param array<string, mixed>  $proposal The proposal.
	 * @param array<string, string> $renamed  Old schema slug to new.
	 *
	 * @return array<string, mixed>
	 */
	private static function withRenamedReferences(array $proposal, array $renamed): array {
		foreach ($proposal['schemas'] as $table => $schema) {
			foreach ($schema['properties'] as $property => $definition) {
				if (isset($definition['$ref']) === true) {
					$proposal['schemas'][$table]['properties'][$property]['$ref'] = ($renamed[$definition['$ref']] ?? $definition['$ref']);
				}

				if (isset($definition['items']['$ref']) === true) {
					$target = $definition['items']['$ref'];
					$proposal['schemas'][$table]['properties'][$property]['items']['$ref'] = ($renamed[$target] ?? $target);
				}
			}
		}

		return $proposal;
	}//end withRenamedReferences()
}//end class
