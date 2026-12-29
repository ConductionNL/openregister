<?php

/**
 * OpenRegister Schema Import — ReferencePlacement.
 *
 * Applies a decided reference plan to the references of an import that the
 * importer could not resolve to a document URL: a reference bound to an
 * existing schema becomes an OpenRegister relation property. A reference set
 * to imported or inline needs the referenced document, so without a URL it is
 * listed as skipped and the batch result names it instead of losing it.
 * References with a URL go through ReferencedSchemas and the reference batch.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport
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

namespace OCA\OpenRegister\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\Ref\ReferencePlan;

/**
 * Turns decided references into relation properties or skipped entries.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
class ReferencePlacement {

	/**
	 * The reason a reference that is not bound is listed as skipped.
	 */
	public const NOT_IN_BATCH = 'not imported in this batch: the source importer did not report the referenced document';

	/**
	 * Place every reference of the root schema by its decision.
	 *
	 * @param array<int, array<string, mixed>> $references The decided references.
	 * @param ReferencePlan                    $plan       The decisions.
	 *
	 * @return array{properties: array<string, mixed>, skipped: array<int, array<string, string>>} Relation properties by name and skipped references.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function place(array $references, ReferencePlan $plan): array {
		$placed = ['properties' => [], 'skipped' => []];
		foreach ($references as $reference) {
			$decision = (array) $plan->decision(reference: $reference);
			if (($decision['mode'] ?? null) === 'bound') {
				$placed['properties'][(string) ($reference['property'] ?? '')] = $plan->relation(reference: $reference, slug: (string) $decision['schema']);
				continue;
			}

			$placed['skipped'][] = ['reference' => $this->identify(reference: $reference), 'reason' => self::NOT_IN_BATCH];
		}

		return $placed;
	}//end place()

	/**
	 * How a reference is named in the batch result: its resolved URL, else its ref, else its property.
	 *
	 * @param array<string, mixed> $reference A reference-list entry.
	 *
	 * @return string The name.
	 */
	private function identify(array $reference): string {
		foreach (['resolvedUrl', 'ref', 'property'] as $key) {
			if (is_string($reference[$key] ?? null) === true && $reference[$key] !== '') {
				return $reference[$key];
			}
		}

		return '';
	}//end identify()
}//end class
