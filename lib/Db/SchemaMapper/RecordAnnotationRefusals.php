<?php

/**
 * RecordAnnotationRefusals: annotations about what a record holds, refused at save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Service\ExternalLink\ExternalLinkResolverInterface;
use OCA\OpenRegister\Service\Search\SearchResultDeclaration;
use OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators;

/**
 * Save-time checks of annotations whose faults are silent later, so the save refuses them.
 *
 * The widget annotation is Search's: SearchDeclarationChecksListener contributes
 * its check in the WIDGETS slot of SchemaDeclarationOrder.
 *
 * @spec exclude schema save plumbing moved out of SchemaMapper, not a capability of its own
 */
final class RecordAnnotationRefusals {

	/**
	 * Refuse a broken `x-openregister-external-links` declaration at save.
	 *
	 * This one throws rather than warns, and the reason is the feature's own
	 * failure mode. A link whose placeholder cannot be filled is HIDDEN by
	 * design, because a URL with `{bagId}` still in it is a broken link that
	 * looks like a working one. That makes a misspelt placeholder and an object
	 * with no value indistinguishable at render: an author would read a 200,
	 * see no link, and have no way to tell which of the two happened. The save
	 * is the only moment the two can be told apart, so it is the only moment
	 * worth refusing at.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @throws \Exception When a declaration cannot produce a link.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-a-schema-declares-links-out-of-its-objects-req-avs-001
	 */
	public function checkExternalLinks(Schema $schema): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: ExternalLinkResolverInterface::ANNOTATION);
		if ($annotation->hasValue() === true) {
			$annotation->faults()->refuseWith(messages: SchemaDeclarationValidators::externalLinks()->validate($annotation->shape()));
		}
	}//end checkExternalLinks()

	/**
	 * Refuse a save whose `x-openregister-search-result` names a property this schema does not have.
	 *
	 * A declared title that is not there would leave every result of the
	 * schema on the derived title while the schema says otherwise.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @throws \Exception When the declaration names something the schema does not have.
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-schema-declares-its-result-title-subline-and-ordering-date-req-psp-002
	 */
	public function checkSearchResult(Schema $schema): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: SearchResultDeclaration::ANNOTATION);
		$annotation->faults()->refuseWith(
			messages: SearchResultDeclaration::faults(
				block: $annotation->value(),
				properties: $schema->getProperties()
			)
		);
	}//end checkSearchResult()

	/**
	 * Refuse a malformed `x-openregister-processing` annotation at save.
	 *
	 * Both faults are silent later: `logReads` is read as `=== true`, so the
	 * string "yes" quietly switches read logging off, and a legal basis outside
	 * the Art. 6 vocabulary is dropped by the catalogue seeder, leaving the
	 * activity without a lawful basis. The legacy `x-openregister-processing-activity`
	 * string is another key and is not checked here.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @throws \Exception When the annotation is not an object, `logReads` is not a boolean or a catalogue entry names an unknown legal basis.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-apps-must-contribute-processing-activities-and-attribution-declaratively-via-x-openregister-processing-or-pa-2
	 */
	public function checkProcessing(Schema $schema): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: 'x-openregister-processing');
		if ($annotation->hasValue() === false) {
			return;
		}

		if ($annotation->isBlock() === false) {
			$annotation->faults()->refuseWith(messages: ['It must be an object.']);
			return;
		}

		$block    = $annotation->block();
		$messages = [];
		if (array_key_exists('logReads', $block) === true && is_bool($block['logReads']) === false) {
			$messages[] = 'logReads must be true or false.';
		}

		$entries = [];
		if (is_array($block['activities'] ?? null) === true) {
			$entries = $block['activities'];
		}

		foreach ($entries as $index => $entry) {
			$messages = array_merge($messages, $this->legalBasisFaults(entry: $entry, path: 'activities[' . $index . ']'));
		}

		$messages = array_merge($messages, $this->legalBasisFaults(entry: $block, path: 'annotation'));

		$annotation->faults()->refuseWith(messages: $messages);
	}//end checkProcessing()

	/**
	 * The faults of the legal basis of one catalogue entry.
	 *
	 * @param mixed  $entry The catalogue entry.
	 * @param string $path  Where the entry sits in the annotation.
	 *
	 * @return array<int, string> The reasons, none when the entry is fine.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-apps-must-contribute-processing-activities-and-attribution-declaratively-via-x-openregister-processing-or-pa-2
	 */
	private function legalBasisFaults(mixed $entry, string $path): array {
		if (is_array($entry) === false) {
			return [];
		}

		$messages = [];
		foreach (['rechtsgrond', 'legalBasis'] as $field) {
			if (array_key_exists($field, $entry) === false || $entry[$field] === null || $entry[$field] === '') {
				continue;
			}

			$basis = $entry[$field];
			if (is_string($basis) === true) {
				$basis = str_replace('-', '_', strtolower($basis));
			}

			if (in_array(needle: $basis, haystack: Verwerkingsactiviteit::LEGAL_BASIS_VOCABULARY, strict: true) === false) {
				$messages[] = $path . '.' . $field . ' must be one of ' . implode(', ', Verwerkingsactiviteit::LEGAL_BASIS_VOCABULARY) . '.';
			}
		}

		return $messages;
	}//end legalBasisFaults()
}//end class
