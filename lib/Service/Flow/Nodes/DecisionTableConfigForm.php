<?php

/**
 * OpenRegister Decision Table Config Form
 *
 * The form fields a decision-table flow step describes for its editor.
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/flow-decision-tables/spec.md#requirement-the-node-describes-its-own-form-and-writes-an-optional-evaluation-record
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Dmn\DecisionTableStore;
use OCP\IL10N;

/**
 * Describes the decision-table step's form: the table (inline or stored),
 * the input and output mappings, the no-match defaults and the record key.
 *
 * @spec openspec/specs/flow-decision-tables/spec.md#requirement-the-node-describes-its-own-form-and-writes-an-optional-evaluation-record
 */
final class DecisionTableConfigForm {
	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translates the labels and help texts.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The step's form fields, in editor order.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-decision-tables/spec.md#requirement-the-node-describes-its-own-form-and-writes-an-optional-evaluation-record
	 */
	public function fields(): array {
		return [
			$this->tableField(),
			$this->tableRefField(),
			$this->inputMappingField(),
			$this->outputMappingField(),
			$this->defaultOutputsField(),
			$this->resultKeyField(),
		];
	}//end fields()

	/**
	 * The field for an inline table, as JSON.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function tableField(): array {
		return [
			'key' => 'table',
			'label' => $this->l10n->t('Decision table'),
			'type' => 'textarea',
			'help' => $this->l10n->t(
				'The table as JSON: hit policy, inputs, outputs and rules. Saving refuses a table the engine cannot run. Leave empty to use a stored table.'
			),
		];
	}//end tableField()


	/**
	 * The field that picks a stored table from the decision-tables register.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function tableRefField(): array {
		return [
			'key' => 'tableRef',
			'label' => $this->l10n->t('Stored decision table'),
			'type' => 'select',
			'optionsFrom' => '/apps/openregister/api/v1/objects/'.DecisionTableStore::REGISTER.'/'.DecisionTableStore::SCHEMA,
			'help' => $this->l10n->t('A table from the decision-tables register. Use this or an inline table, not both.'),
		];
	}//end tableRefField()


	/**
	 * The field that maps table inputs onto record fields.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function inputMappingField(): array {
		return [
			'key' => 'inputMapping',
			'label' => $this->l10n->t('Input fields'),
			'type' => 'textarea',
			'help' => $this->l10n->t(
				'Where each table input is read from, as input name to field path. An input without an entry reads the field with its own name.'
			),
		];
	}//end inputMappingField()


	/**
	 * The field that maps table outputs onto record fields.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function outputMappingField(): array {
		return [
			'key' => 'outputMapping',
			'label' => $this->l10n->t('Output fields'),
			'type' => 'textarea',
			'help' => $this->l10n->t(
				'Where each table output is written, as output name to field path. An output without an entry writes the field with its own name.'
			),
		];
	}//end outputMappingField()


	/**
	 * The field for the values written when no rule matches.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function defaultOutputsField(): array {
		return [
			'key' => 'defaultOutputs',
			'label' => $this->l10n->t('When no rule matches'),
			'type' => 'textarea',
			'help' => $this->l10n->t('Values to write when no rule matches, one per output. Leave empty to fail the step instead.'),
		];
	}//end defaultOutputsField()


	/**
	 * The field for the path the evaluation record is written under.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function resultKeyField(): array {
		return [
			'key' => 'resultKey',
			'label' => $this->l10n->t('Record the evaluation under'),
			'type' => 'text',
			'help' => $this->l10n->t('Optional field path for the evaluation record: which rules matched and under which hit policy.'),
		];
	}//end resultKeyField()

}//end class
