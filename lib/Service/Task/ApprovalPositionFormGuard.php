<?php

/**
 * OpenRegister ApprovalPositionFormGuard
 *
 * Refuses, at schema save, an approval chain position whose form no approver
 * could fill in (approval-position-task-form, D-2).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-position-may-declare-the-form-its-task-presents
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ApprovalPositionFormCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaConfigurationCheckInterface;
use OCA\OpenRegister\Service\Schemas\ApprovalChainDeclarations;
use OCP\IL10N;
use Throwable;
use UnexpectedValueException;

/**
 * Judges the forms of a schema body's approval chains against that body.
 *
 * The rule and the reasons are the flow step's (`flow-task-forms`, "A field
 * that cannot be rendered is refused when the step is saved"): the same
 * {@see TaskFormReader} parses the declaration and names why a field cannot
 * be asked for. Refusing here, not when the first approval is requested,
 * keeps the failure in front of the schema author instead of the requester.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-position-may-declare-the-form-its-task-presents
 */
class ApprovalPositionFormGuard implements ApprovalPositionFormCheckInterface {

	/**
	 * The schema configuration key that declares approval chains.
	 *
	 * @var string
	 */
	public const CHAINS_KEY = ApprovalChainDeclarations::CHAINS_KEY;

	/**
	 * Constructor.
	 *
	 * @param TaskFormReader                    $forms              Parses a form record and names unrenderable fields.
	 * @param IL10N                             $l10n               Translations, for refusals an author reads.
	 * @param SchemaConfigurationCheckInterface $configurationCheck What a schema write stores the body's configuration as.
	 */
	public function __construct(
		private readonly TaskFormReader $forms,
		private readonly IL10N $l10n,
		private readonly SchemaConfigurationCheckInterface $configurationCheck,
	) {
	}//end __construct()

	/**
	 * Whether a schema body declares any position form, so the guard has work.
	 *
	 * @param array<string, mixed> $data The schema body.
	 *
	 * @return bool True when at least one `approvers` entry carries `form`.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-position-may-declare-the-form-its-task-presents
	 */
	public static function declaresForms(array $data): bool {
		return ApprovalChainDeclarations::declaresForms(data: $data);
	}//end declaresForms()

	/**
	 * One refusal per position form that cannot be filled in, naming the chain, the position, the field and why.
	 *
	 * @param array<string, mixed> $data The schema body: `properties`, `configuration`, `slug`.
	 *
	 * @return array<int, string> The refusals, empty when every form can be filled in.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-position-may-declare-the-form-its-task-presents
	 */
	#[\Override]
	public function violations(array $data): array {
		$schema     = $this->bodySchema(data: $data);
		$violations = [];
		foreach (ApprovalChainDeclarations::chainsOf(data: $data) as $chainKey => $chain) {
			$approvers = array_values((array)($chain['approvers'] ?? []));
			foreach ($approvers as $index => $approver) {
				$violations = array_merge(
					$violations,
					$this->positionViolations(position: ['chain' => (string)$chainKey, 'index' => $index, 'approver' => $approver], schema: $schema)
				);
			}
		}

		return $violations;
	}//end violations()

	/**
	 * The refusals of one approval position's form, each prefixed with where the position is.
	 *
	 * @param array{chain: string, index: int, approver: mixed} $position The chain key, the position's index and its entry.
	 * @param Schema                                            $schema   The schema the body describes.
	 *
	 * @return array<int, string> The refusals, empty when the position declares no form or a valid one.
	 */
	private function positionViolations(array $position, Schema $schema): array {
		$approver = $position['approver'];
		if (is_array($approver) === false || array_key_exists('form', $approver) === false) {
			return [];
		}

		$where = $this->l10n->t(
			'Approval chain "%1$s", position %2$d (%3$s)',
			[$position['chain'], ($position['index'] + 1), trim((string)($approver['role'] ?? ''))]
		);

		return array_map(
			static fn (string $reason): string => $where . ': ' . $reason,
			$this->formViolations(declared: $approver['form'], schema: $schema)
		);
	}//end positionViolations()

	/**
	 * Why one position form cannot be filled in.
	 *
	 * @param mixed  $declared The declared form.
	 * @param Schema $schema   The schema the body describes.
	 *
	 * @return array<int, string> The reasons.
	 */
	private function formViolations(mixed $declared, Schema $schema): array {
		$record = ApprovalPositionForm::declaration(declared: $declared, schemaId: 0);
		if ($record === null) {
			return [];
		}

		try {
			$fields = $this->fieldsToCheck(record: $record, schema: $schema);
		} catch (UnexpectedValueException $refused) {
			return [$refused->getMessage()];
		}

		return $this->unrenderable(fields: $fields, schema: $schema);
	}//end formViolations()

	/**
	 * Why each field the form asks for cannot be rendered, one translated reason per field.
	 *
	 * @param array<int, array{field: string, required: bool}> $fields The fields the form asks for.
	 * @param Schema                                           $schema The schema the fields belong to.
	 *
	 * @return array<int, string> The reasons; empty when every field can be asked for.
	 */
	private function unrenderable(array $fields, Schema $schema): array {
		$reasons = [];
		foreach ($fields as $field) {
			$reason = $this->forms->unrenderableReason(schema: $schema, field: $field['field']);
			if ($reason !== null) {
				$reasons[] = $this->l10n->t(
					'Field "%1$s" of schema "%2$s" cannot be asked for: %3$s',
					[$field['field'], (string)$schema->getSlug(), $reason]
				);
			}
		}

		return $reasons;
	}//end unrenderable()

	/**
	 * The fields a position form asks for that must render; none for an external form, which is
	 * validated instead, or for a record without a form.
	 *
	 * @param array<string, mixed> $record The form record the declaration resolves to.
	 * @param Schema               $schema The schema the body describes.
	 *
	 * @return array<int, array{field: string, required: bool}> The declared fields.
	 *
	 * @throws UnexpectedValueException When the form is refused.
	 */
	private function fieldsToCheck(array $record, Schema $schema): array {
		$form = $this->forms->fromRecord(record: $record);
		if ($form->isExternal() === true) {
			$this->forms->validate(form: $form);
			return [];
		}

		if ($form->hasForm() === false) {
			return [];
		}

		return $this->forms->declaredFields(form: $form, schema: $schema);
	}//end fieldsToCheck()

	/**
	 * The schema the body describes, to judge fields and actions against.
	 *
	 * @param array<string, mixed> $data The schema body.
	 *
	 * @return Schema The unsaved schema.
	 */
	private function bodySchema(array $data): Schema {
		$schema = new Schema();
		$schema->setSlug(trim((string)($data['slug'] ?? '')));
		$schema->setProperties((array)($data['properties'] ?? []));
		$schema->setConfiguration($this->checkedConfiguration(data: $data));

		return $schema;
	}//end bodySchema()

	/**
	 * The body's configuration as the vocabulary accepts it, or an empty one when it refuses it.
	 *
	 * @param array<string, mixed> $data The schema body.
	 *
	 * @return array
	 */
	private function checkedConfiguration(array $data): array {
		try {
			return $this->configurationCheck->checked(
				configuration: (array)($data['configuration'] ?? []),
				properties: (array)($data['properties'] ?? [])
			) ?? [];
		} catch (Throwable) {
			// A configuration the vocabulary refuses is answered by the save
			// itself; only a lifecycle action form needs it here, and that
			// form is then refused as naming an undeclared action.
			return [];
		}
	}//end checkedConfiguration()
}//end class
