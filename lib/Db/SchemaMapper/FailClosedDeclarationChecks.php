<?php

/**
 * FailClosedDeclarationChecks: the save-time checks of the access declarations that fail closed.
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

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityAnnotationValidator;
use OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration;
use OCA\OpenRegister\Service\Rbac\RelationshipGrantDeclaration;
use Psr\Log\LoggerInterface;

/**
 * Checks the access declarations that fail closed: break glass, relationship grants and confidentiality.
 *
 * A broken block of these grants or shows nothing, so the author must hear of it at save time.
 * Split out of AccessDeclarationChecks.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class FailClosedDeclarationChecks {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Receives the error about a faulty confidentiality block.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Refuse a broken `x-openregister-break-glass` declaration at save.
	 *
	 * THIS ONE THROWS: a malformed declaration offers no emergency access at
	 * all (BreakGlassDeclaration fails closed), so the author must learn at
	 * save time rather than at the counter.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @throws Exception When the declaration cannot be honoured.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function checkBreakGlass(Schema $schema): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: BreakGlassDeclaration::ANNOTATION);
		if ($annotation->hasValue() === false) {
			return;
		}

		$errors = BreakGlassDeclaration::errorsOf(block: $annotation->value());
		if ($errors !== []) {
			throw new Exception(BreakGlassDeclaration::ANNOTATION . ': ' . implode('; ', $errors));
		}
	}//end checkBreakGlass()

	/**
	 * Refuse a broken `x-openregister-relationship-grants` declaration at save.
	 *
	 * THIS ONE THROWS, for the reason break glass does: a malformed declaration
	 * grants nothing at all (RelationshipGrantDeclaration fails closed), so the
	 * author must learn at save time rather than from a refused gemachtigde.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @throws Exception When the declaration cannot be honoured.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function checkRelationshipGrants(Schema $schema): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: RelationshipGrantDeclaration::ANNOTATION);
		if ($annotation->hasValue() === false) {
			return;
		}

		$errors = RelationshipGrantDeclaration::errorsOf(block: $annotation->value());
		if ($errors !== []) {
			throw new Exception(RelationshipGrantDeclaration::ANNOTATION . ': ' . implode('; ', $errors));
		}
	}//end checkRelationshipGrants()

	/**
	 * Log a faulty `x-openregister-confidentiality` block at error level.
	 *
	 * The schema still saves, unlike checkClassification(): the block fails
	 * closed instead (ConfidentialityRule), so a fault hides every object that
	 * carries a tier until it is fixed. The error-level line names the schema
	 * and each fault, because a warning reads as success to the author.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-a-malformed-confidentiality-annotation-must-fail-closed-not-silently-permit-access
	 */
	public function checkConfidentiality(Schema $schema): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: ConfidentialityAnnotationValidator::ANNOTATION);
		if ($annotation->hasValue() === false) {
			return;
		}

		$errors = (new ConfidentialityAnnotationValidator())->validate(
			block: $annotation->value(),
			properties: $schema->getProperties()
		);
		if ($errors === []) {
			return;
		}

		$this->logInvalidConfidentiality(schema: $schema, errors: $errors);
	}//end checkConfidentiality()

	/**
	 * Log the faults of a confidentiality block at error level, naming the schema.
	 *
	 * @param Schema   $schema The schema being saved.
	 * @param string[] $errors The faults.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-a-malformed-confidentiality-annotation-must-fail-closed-not-silently-permit-access
	 */
	private function logInvalidConfidentiality(Schema $schema, array $errors): void {
		$this->logger->error(
			sprintf(
				'[OpenRegister.SchemaMapper] %s on schema "%s" is invalid and fails closed (objects with a tier are hidden until fixed): %s.',
				ConfidentialityAnnotationValidator::ANNOTATION,
				(string)($schema->getSlug() ?? ''),
				implode('; ', $errors)
			)
		);
	}//end logInvalidConfidentiality()
}//end class
