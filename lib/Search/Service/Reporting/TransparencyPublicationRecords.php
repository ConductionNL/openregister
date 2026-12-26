<?php

/**
 * OpenRegister Woo Publication Records
 *
 * The DiWoo publication records of a year's published Woo documents.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Writes one publication record per published document: identifier, title,
 * category, publication date, reference and its DiWoo metadata.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
final class TransparencyPublicationRecords {
	/**
	 * The publication records of a year's documents; an unpublished document has none.
	 *
	 * @param array<string, mixed> $set       The register, schema and judged documents.
	 * @param callable             $reference Builds a document's reference from register, schema and identifier.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function records(array $set, callable $reference): array {
		$records = [];
		foreach ($set['documents'] as $document) {
			if ($document['publicationDate'] === null) {
				continue;
			}

			$records[] = $this->record(
				document: $document,
				documentReference: $reference($set['register'], $set['schema'], $document['identifier'])
			);
		}

		return $records;
	}//end records()

	/**
	 * One document's publication record.
	 *
	 * @param array<string, mixed> $document          The judged document.
	 * @param string               $documentReference Where the document can be found.
	 *
	 * @return array<string, mixed>
	 */
	private function record(array $document, string $documentReference): array {
		return [
			'identifier' => $document['identifier'],
			'title' => $document['title'],
			'category' => implode(', ', array_column($document['categories'], 'label')),
			'publicationDate' => $document['publicationDate'],
			'documentReference' => $documentReference,
			'diwoo' => [
				'identifiers' => [$document['identifier']],
				'titelcollectie' => ['officieleTitel' => $document['title']],
				'classificatiecollectie' => ['informatiecategorieen' => $this->diwooCategories(categories: $document['categories'])],
			],
		];
	}//end record()

	/**
	 * The DiWoo categories: each category's resource URI and label, the URI left out when unknown.
	 *
	 * @param array<int, array{label: string, uri: string|null}> $categories The document's categories.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function diwooCategories(array $categories): array {
		$out = [];
		foreach ($categories as $category) {
			$out[] = array_filter(['resource' => $category['uri'], 'label' => $category['label']], static fn (?string $v): bool => $v !== null);
		}

		return $out;
	}//end diwooCategories()
}//end class
