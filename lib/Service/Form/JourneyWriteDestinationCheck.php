<?php

/**
 * The author-time check of where a journey write lands: its schema exists for the author, and its mapping fits that schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\IL10N;
use Throwable;

/**
 * Judges one journey write against the schema it writes into.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
final class JourneyWriteDestinationCheck {

	/**
	 * Finding code: a write names a schema the author cannot find.
	 *
	 * @var string
	 */
	public const WRITE_SCHEMA = 'write-schema-unknown';

	/**
	 * Wire the check.
	 *
	 * @param SchemaMapperInterface             $schemas      Finds a write's schema, under the author's RBAC and tenancy.
	 * @param FormDestinationValidatorInterface $destinations Judges a write's mapping against its schema.
	 * @param IL10N                             $l10n         Translates findings.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly FormDestinationValidatorInterface $destinations,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The findings of one destination of a write: its schema must exist for the author, its mapping must fit it.
	 *
	 * @param array<string, mixed> $write  The write `{ register, schema, mapping?, as? }`.
	 * @param string               $stepId The step declaring it.
	 *
	 * @return list<array<string, mixed>> The findings, each carrying the step.
	 */
	public function findings(array $write, string $stepId): array {
		$schemaRef = trim((string)($write['schema'] ?? ''));
		try {
			$schema = $this->schemas->find($schemaRef, _rbac: true, _multitenancy: true);
		} catch (Throwable) {
			return [
				[
					'step' => $stepId,
					'code' => self::WRITE_SCHEMA,
					'message' => $this->l10n->t('Step %1$s writes into schema %2$s, which does not exist.', [$stepId, $schemaRef]),
				],
			];
		}

		return $this->withStep(stepId: $stepId, findings: $this->mappingFindings(write: $write, schema: $schema));
	}//end findings()

	/**
	 * The findings of a write's mapping against the schema it writes into.
	 *
	 * @param array<string, mixed> $write  The write `{ register, schema, mapping?, as? }`.
	 * @param Schema               $schema The schema it writes into.
	 *
	 * @return list<array<string, mixed>> The findings, without the step.
	 */
	private function mappingFindings(array $write, Schema $schema): array {
		$mapping = [];
		if (is_array($write['mapping'] ?? null) === true) {
			$mapping = $write['mapping'];
		}

		return $this->destinations->validate(mapping: $mapping, destination: new FormDestination(schema: $schema));
	}//end mappingFindings()

	/**
	 * The findings, each carrying the step that declares the write.
	 *
	 * @param string                     $stepId   The step declaring the write.
	 * @param list<array<string, mixed>> $findings The findings.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function withStep(string $stepId, array $findings): array {
		$tagged = [];
		foreach ($findings as $finding) {
			$tagged[] = array_merge(['step' => $stepId], $finding);
		}

		return $tagged;
	}//end withStep()
}//end class
