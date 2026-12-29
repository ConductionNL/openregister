<?php

/**
 * ArchivalDeclarationRefusals: the MDTO mapping and archival annotations a schema save refuses.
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
use OCA\OpenRegister\Kernel\Contracts\Core\RetentionDeclarationCheckInterface;
use OCA\OpenRegister\Service\Archival\AnonymisationPlanner;
use OCA\OpenRegister\Service\Archival\AnonymisationProfile;
use OCA\OpenRegister\Service\Archival\ElementMappingValidatorInterface;
use OCA\OpenRegister\Service\Archival\InheritedAppraisal;
use OCA\OpenRegister\Service\Retention\ExpiryDeclaration;
use OCA\OpenRegister\Service\Schemas\ArchivalDeclarationValidators;
use Psr\Log\LoggerInterface;

/**
 * Save-time checks of the MDTO element mapping, the archival annotation, the expiry block and the retention declaration.
 *
 * Compliance contributes them to the schema save through
 * SchemaDeclarationChecksEvent, in the MDTO_MAPPING, ARCHIVAL (with the expiry block) and RETENTION slots;
 * the anonymisation profile is checked in the ARCHIVAL slot, after the archival annotation.
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
 */
final class ArchivalDeclarationRefusals {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface                    $logger    Receives the notice about unknown keys.
	 * @param RetentionDeclarationCheckInterface $retention Core's check of the `x-openregister-retention` declaration.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly RetentionDeclarationCheckInterface $retention,
	) {
	}//end __construct()

	/**
	 * Validate the optional `x-openregister-mdto-mapping` annotation.
	 *
	 * 🔴 EVERY ERROR HERE REFUSES THE SAVE, unlike the lifecycle block. Two
	 * reasons. The key is new, so no register ships one and refusing breaks no
	 * existing import, which is exactly the argument that made the lifecycle
	 * condition codes blocking. And a mapping stored broken is worse than no
	 * mapping: `MdtoPreconditions` refuses a transfer the moment a schema
	 * declares a mapping that does not fill a mandatory element, so an
	 * administrator who saved a typo would find out when a transfer they had
	 * scheduled stopped, with the schema editor having reported success.
	 *
	 * @param Schema $schema Schema to validate.
	 *
	 * @throws \Exception When the mapping names an element MDTO does not have, a
	 *                    property the schema does not declare, no source, two
	 *                    sources, or leaves a mandatory element unfilled.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function checkMdtoMapping(Schema $schema): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: ElementMappingValidatorInterface::ANNOTATION_KEY);
		if ($annotation->isBlock() === true) {
			$validator = ArchivalDeclarationValidators::elementMapping();
			$annotation->faults()->refuseInvalid(
				errors: $validator->validate(mapping: $annotation->value(), properties: $schema->getProperties())
			);
		}
	}//end checkMdtoMapping()

	/**
	 * Validate the optional `x-openregister-archival` annotation.
	 *
	 * Errors are aggregated by the archival annotation validator and thrown here
	 * as a single message so callers see a clear schema-save failure.
	 *
	 * An UNKNOWN key is surfaced and ignored, never fatal: the same rule R07
	 * applies to an unknown `x-openregister-*` key one level up. It declares
	 * nothing, so dropping it loses nothing, whereas refusing it refuses the
	 * whole schema: at import time that costs the register every object of that
	 * schema, and the operator sees it as a seeding failure several layers away
	 * from the annotation.
	 *
	 * @param Schema $schema Schema to validate.
	 *
	 * @throws \Exception When the annotation is malformed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	public function checkArchival(Schema $schema): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: 'x-openregister-archival');
		if ($annotation->isBlock() === false) {
			return;
		}

		$validator = ArchivalDeclarationValidators::archival();
		$findings  = $validator->validate(schema: ['x-openregister-archival' => $annotation->value()]);
		$split     = $validator->partition(findings: $findings);
		if (count($split['warnings']) > 0) {
			$this->logger->warning($annotation->faults()->unknownKeysNotice(warnings: $split['warnings']));
		}

		$annotation->faults()->refuse(errors: $split['errors']);
	}//end checkArchival()

	/**
	 * Refuse a save whose `x-openregister.expiry` names an unknown action or a property the schema lacks.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @throws \Exception When the expiry block is invalid; the message names the allowed actions.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function checkExpiry(Schema $schema): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: ExpiryDeclaration::ANNOTATION);
		$annotation->faults()->refuseWith(
			messages: ExpiryDeclaration::faults(
				block: ExpiryDeclaration::rawBlock(configuration: ($schema->getConfiguration() ?? [])),
				properties: $schema->getProperties()
			)
		);
	}//end checkExpiry()

	/**
	 * Refuse an `x-openregister-retention` declaration that names a property the
	 * schema lacks, or one that holds no reference.
	 *
	 * It throws rather than warns: a declaration that follows nothing holds no
	 * record back, and the first anyone would learn of it is a destroyed record
	 * whose parent was meant to be kept.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @throws \Exception When the declaration cannot be followed.
	 *
	 * @spec openspec/specs/archivering-vernietiging/spec.md
	 */
	public function checkRetention(Schema $schema): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: InheritedAppraisal::ANNOTATION);
		if ($annotation->isWritten() === true) {
			$annotation->faults()->refuseWith(
				messages: $this->retention->validate(annotation: $annotation->value(), properties: $schema->getProperties())
			);
		}
	}//end checkRetention()

	/**
	 * Refuse an anonymisation profile that names an undeclared property, or one
	 * declared in both the `x-openregister-archival` block and the `archive`
	 * block (design D-6).
	 *
	 * A profile may sit under `x-openregister-archival.anonymisation` (the block
	 * that also carries `retention`) or under `archive.anonymisation`, for a
	 * schema that archives through the `archive` block and has no `retention`
	 * object to give. Either way the profile may only name properties the schema
	 * declares, because it would otherwise silently anonymise nothing; and it may
	 * sit in only one place, so there is never a question which one wins.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @throws \Exception When the profile names an undeclared property or is declared twice.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function checkAnonymisationProfile(Schema $schema): void {
		// The archival annotation first, the archive block second, as declaredBlock() reads them.
		$blocks     = [(array) (($schema->getConfiguration() ?? [])['x-openregister-archival'] ?? []), $schema->getArchive()];
		$inArchival = self::declaresProfile(block: $blocks[0]);
		$inArchive  = self::declaresProfile(block: $blocks[1]);
		if ($inArchival === false && $inArchive === false) {
			return;
		}

		$this->refuseProfileFaults(schema: $schema, blocks: $blocks);
	}//end checkAnonymisationProfile()

	/**
	 * Report the faults of a declared profile: declared in both places, or a plan that does not hold.
	 *
	 * @param Schema                                       $schema The schema that declares the profile.
	 * @param array{0: array<mixed>, 1: array<mixed>|null} $blocks The archival annotation, then the archive block.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	private function refuseProfileFaults(Schema $schema, array $blocks): void {
		$inArchival = self::declaresProfile(block: $blocks[0]);
		$annotation = new SchemaAnnotation(schema: $schema, key: 'x-openregister-archival');
		if ($inArchival === true && self::declaresProfile(block: $blocks[1]) === true) {
			$this->refuseDoubleProfile(annotation: $annotation);
		}

		$annotation->faults()->refuseWith(
			messages: self::planRefusals(schema: $schema, block: self::declaredBlock(blocks: $blocks, inArchival: $inArchival))
		);
	}//end refuseProfileFaults()

	/**
	 * Whether a block declares the anonymisation profile.
	 *
	 * @param array<mixed>|null $block The archival annotation or the archive block.
	 *
	 * @return bool
	 */
	private static function declaresProfile(?array $block): bool {
		return (($block[AnonymisationProfile::ANNOTATION_KEY] ?? null) !== null);
	}//end declaresProfile()

	/**
	 * The block that declares the profile: the archival annotation when it does, else the archive block.
	 *
	 * @param array<int, array<mixed>> $blocks     The archival annotation, then the archive block.
	 * @param bool                     $inArchival Whether the archival annotation declares the profile.
	 *
	 * @return array<mixed>
	 */
	private static function declaredBlock(array $blocks, bool $inArchival): array {
		if ($inArchival === true) {
			return $blocks[0];
		}

		return $blocks[1];
	}//end declaredBlock()

	/**
	 * Refuse a profile that is declared in both places.
	 *
	 * @param SchemaAnnotation $annotation The annotation the fault is reported on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	private function refuseDoubleProfile(SchemaAnnotation $annotation): void {
		$annotation->faults()->refuseWith(
			messages: [
				'The anonymisation profile is declared in both x-openregister-archival.anonymisation and '
				.'archive.anonymisation; declare it in one place only.',
			]
		);
	}//end refuseDoubleProfile()

	/**
	 * The faults the anonymisation planner finds in a declared profile.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $block  The block that declares the profile.
	 *
	 * @return array<int, string> The refusal messages, none when the profile is sound.
	 */
	private static function planRefusals(Schema $schema, array $block): array {
		return (new AnonymisationPlanner())->refusals(
			annotation: $block,
			declaredProperties: array_keys($schema->getProperties())
		);
	}//end planRefusals()
}//end class
