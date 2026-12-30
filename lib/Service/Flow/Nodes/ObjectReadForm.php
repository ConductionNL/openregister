<?php

/**
 * ObjectReadForm - the form fields of an object-read step
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

/**
 * The form fields of an object-read step.
 */
class ObjectReadForm {

	/**
	 * Constructor.
	 *
	 * @param FlowNodePresentation $presentation Translations.
	 */
	public function __construct(
		private readonly FlowNodePresentation $presentation,
	) {
	}//end __construct()

	/**
	 * The fields, in the order the form shows them.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	public function fields(): array {
		return [
			$this->registerField(),
			$this->schemaField(),
			$this->fanOutField(),
			$this->limitField(),
			$this->pagedField(),
			$this->outputField(),
		];
	}//end fields()

	/**
	 * The form field naming the register the objects are read from.
	 *
	 * @return array<string, mixed>
	 */
	private function registerField(): array {
		return [
			'key' => 'register',
			'label' => $this->presentation->l10n->t('Register'),
			'type' => 'select',
			'help' => $this->presentation->l10n->t('The register the objects are read from.'),
			'required' => true,
			'optionsFrom' => '/apps/openregister/api/v1/registers',
		];
	}//end registerField()

	/**
	 * The form field naming the schema of the objects to read.
	 *
	 * @return array<string, mixed>
	 */
	private function schemaField(): array {
		return [
			'key' => 'schema',
			'label' => $this->presentation->l10n->t('Schema'),
			'type' => 'select',
			'help' => $this->presentation->l10n->t(
				'The schema of the objects to read. The filters are edited in the JSON pane as property/value pairs; '
					. 'placeholders such as {{uuid}} are filled in from each item, and one that comes out empty fails the step.'
			),
			'required' => true,
			'optionsFrom' => '/apps/openregister/api/v1/schemas',
		];
	}//end schemaField()

	/**
	 * The form field switching between one item per object and one list on the item.
	 *
	 * @return array<string, mixed>
	 */
	private function fanOutField(): array {
		return [
			'key' => 'fanOut',
			'label' => $this->presentation->l10n->t('One item per object'),
			'type' => 'boolean',
			'help' => $this->presentation->l10n->t(
				'Emit each object as its own item, so the next steps act on every one. Off, the matches land as one '
					. 'list on the item.'
			),
		];
	}//end fanOutField()

	/**
	 * The form field capping how many objects one read returns.
	 *
	 * @return array<string, mixed>
	 */
	private function limitField(): array {
		return [
			'key' => 'limit',
			'label' => $this->presentation->l10n->t('At most this many objects'),
			'type' => 'number',
			'help' => $this->presentation->l10n->t('Defaults to 100, and is capped at 1000.'),
		];
	}//end limitField()

	/**
	 * The form field that makes the read one page of a repeat step.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-an-object-read-step-can-read-one-page-per-repeat-pass
	 */
	private function pagedField(): array {
		return [
			'key' => 'paged',
			'label' => $this->presentation->l10n->t('Read one page per pass'),
			'type' => 'boolean',
			'help' => $this->presentation->l10n->t(
				'Inside a repeat step: pass 0 reads the first "limit" objects, pass 1 the next ones, and so on, '
					. 'so a run over every object holds one page at a time. An empty page ends the repeat.'
			),
		];
	}//end pagedField()

	/**
	 * The form field naming the item key a non-fan-out list lands under.
	 *
	 * @return array<string, mixed>
	 */
	private function outputField(): array {
		return [
			'key' => 'output',
			'label' => $this->presentation->l10n->t('Put the list under'),
			'type' => 'text',
			'help' => $this->presentation->l10n->t('Without "One item per object": the item field the list lands in. Defaults to "objects".'),
		];
	}//end outputField()
}//end class
