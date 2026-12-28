<?php

/**
 * OpenRegister Schema Import — SourceUpdateClassification.
 *
 * Whether an update from source is safe or breaking, and which changes break.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Check;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDiffInterface;

/**
 * Classifies a proposed schema against the current one with the schema update classifier.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
final class SourceUpdateClassification {

	/**
	 * Change kinds the schema diff counts as breaking.
	 *
	 * @var array<int, string>
	 */
	private const BREAKING_KINDS = ['removed', 'renamed', 'type_changed', 'constraint_tightened', 'required_added', 'added_required_no_default'];

	/**
	 * Constructor.
	 *
	 * @param SchemaDiffInterface $diff Diffs two definitions (Core port).
	 */
	public function __construct(private readonly SchemaDiffInterface $diff) {
	}//end __construct()

	/**
	 * Safe or breaking, with the breaking changes.
	 *
	 * @param array<string, mixed> $current  The current definition: properties and required.
	 * @param array<string, mixed> $proposed The proposed definition.
	 *
	 * @return array{classification: string, breaking: array<int, array<string, mixed>>} The classification.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function classify(array $current, array $proposed): array {
		$changes  = $this->diff->diff(old: $current, new: $proposed);
		$breaking = array_filter($changes->getChanges(), static fn (array $change): bool => in_array($change['kind'] ?? '', self::BREAKING_KINDS, true));
		if ($changes->isBreaking() === true) {
			return ['classification' => 'breaking', 'breaking' => array_values($breaking)];
		}

		return ['classification' => 'safe', 'breaking' => []];
	}//end classify()

}//end class
