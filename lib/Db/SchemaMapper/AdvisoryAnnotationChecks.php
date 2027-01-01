<?php

/**
 * AdvisoryAnnotationChecks: annotations whose faults a schema save only logs.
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
use OCA\OpenRegister\Service\Quality\MasterDataAnnotationValidators;
use OCA\OpenRegister\Service\Schemas\SchemaAnnotationValidators;
use Psr\Log\LoggerInterface;

/**
 * Save-time checks of the annotations that are metadata on top of a schema.
 *
 * Each of these is ADVISORY, not a storage requirement: the schema stores
 * objects perfectly well without it. A malformed block must not abort the whole
 * schema import, so a fault degrades to a warning.
 *
 * @spec exclude schema save plumbing moved out of SchemaMapper, not a capability of its own
 */
final class AdvisoryAnnotationChecks {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface           $logger    Receives the warnings.
	 * @param DiscardedAnnotations|null $discarded Collects the ignored annotations for the save response.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?DiscardedAnnotations $discarded = null,
	) {
	}//end __construct()

	/**
	 * Validate an advisory annotation whose rule another area contributes.
	 *
	 * The area that owns the annotation's meaning (Search for aggregations,
	 * Processes for parties) supplies the key, the validation and what an ignored
	 * block means; the warning and the save-response entry are this class's, the
	 * same as for the annotations it validates itself.
	 *
	 * @param Schema                 $schema Schema to validate.
	 * @param AdvisoryAnnotationRule $rule   The annotation and how to validate it.
	 *
	 * @return void
	 *
	 * @spec exclude schema save plumbing moved out of SchemaMapper, not a capability of its own
	 */
	public function checkContributed(Schema $schema, AdvisoryAnnotationRule $rule): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: $rule->key);
		if ($annotation->isBlock() === true) {
			$this->warn(
				schema: $schema,
				fault: new AnnotationFault(
					family: $rule->key,
					errors: ($rule->errors)($annotation, $schema),
					text: $annotation->label() . ' is invalid and was ignored (' . $rule->consequence . ')'
				)
			);
		}
	}//end checkContributed()

	/**
	 * Validate the optional `x-openregister-quality` annotation.
	 *
	 * The schema still stores objects; the score simply won't be materialised.
	 *
	 * @param Schema $schema Schema to validate.
	 *
	 * @return void
	 *
	 * @spec exclude moved unchanged from SchemaMapper, which named no spec for it
	 */
	public function checkQuality(Schema $schema): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: 'x-openregister-quality');
		if ($annotation->isBlock() === true) {
			$this->warn(
				schema: $schema,
				fault: new AnnotationFault(
					family: 'x-openregister-quality',
					errors: MasterDataAnnotationValidators::quality()->validate($annotation->shape()),
					text: $annotation->label() . ' is invalid and was ignored (quality score not materialised)'
				)
			);
		}
	}//end checkQuality()

	/**
	 * Validate the optional `x-openregister-dedup` annotation.
	 *
	 * Match rules are consumed on demand by DuplicateDetectionService, and
	 * duplicate detection simply falls back to caller-supplied rules.
	 *
	 * @param Schema $schema Schema to validate.
	 *
	 * @return void
	 *
	 * @spec exclude moved unchanged from SchemaMapper, which named no spec for it
	 */
	public function checkDedup(Schema $schema): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: 'x-openregister-dedup');
		if ($annotation->isBlock() === true) {
			$this->warn(
				schema: $schema,
				fault: new AnnotationFault(
					family: 'x-openregister-dedup',
					errors: MasterDataAnnotationValidators::dedup()->validate($annotation->shape()),
					text: $annotation->label() . ' is invalid and was ignored (declared match rules not used)'
				)
			);
		}
	}//end checkDedup()

	/**
	 * Validate the lens, list and geographic-inheritance annotations.
	 *
	 * All three are declarative reading instructions: a malformed one costs a
	 * surface, never an object. It does warn, because the failure mode without
	 * it is a lens that renders empty forever and reads exactly like a field
	 * nobody filled in.
	 *
	 * @param Schema $schema Schema to validate.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function checkHinge(Schema $schema): void {
		$declared = self::declaredHinge(schema: $schema);
		if ($declared === []) {
			return;
		}

		$this->warn(
			schema: $schema,
			fault: new AnnotationFault(
				family: 'hinge',
				errors: SchemaAnnotationValidators::hinge()->validate(['properties' => ($schema->getProperties())] + $declared),
				text: 'Hinge annotations on schema "' . ((string)($schema->getSlug() ?? '')) . '" are invalid and were ignored'
			)
		);
	}//end checkHinge()

	/**
	 * The hinge annotations (lens, list and geo inheritance) the schema declares with a value.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<string, mixed> The declared annotations, keyed by annotation name.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private static function declaredHinge(Schema $schema): array {
		$keys     = [Schema::LENS_ANNOTATION, Schema::LIST_ANNOTATION, Schema::GEO_INHERITANCE_ANNOTATION];
		$declared = array_intersect_key(($schema->getConfiguration() ?? []), array_flip($keys));

		return array_filter($declared, static fn (mixed $value): bool => $value !== null);
	}//end declaredHinge()

	/**
	 * Validate the optional `x-openregister-survivorship` annotation.
	 *
	 * The schema still stores objects; the golden record simply won't be materialised.
	 *
	 * @param Schema $schema Schema to validate.
	 *
	 * @return void
	 *
	 * @spec exclude moved unchanged from SchemaMapper, which named no spec for it
	 */
	public function checkSurvivorship(Schema $schema): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: 'x-openregister-survivorship');
		if ($annotation->isBlock() === true) {
			$this->warn(
				schema: $schema,
				fault: new AnnotationFault(
					family: 'x-openregister-survivorship',
					errors: SchemaAnnotationValidators::survivorship()->validate($annotation->shape()),
					text: $annotation->label() . ' is invalid and was ignored (golden record not materialised)'
				)
			);
		}
	}//end checkSurvivorship()

	/**
	 * Validate the optional `x-openregister-merge` annotation.
	 *
	 * Merge config is steward-action metadata; merges simply fall back to the
	 * documented defaults.
	 *
	 * @param Schema $schema Schema to validate.
	 *
	 * @return void
	 *
	 * @spec exclude moved unchanged from SchemaMapper, which named no spec for it
	 */
	public function checkMerge(Schema $schema): void {
		$annotation = new SchemaAnnotation(schema: $schema, key: 'x-openregister-merge');
		if ($annotation->isBlock() === true) {
			$this->warn(
				schema: $schema,
				fault: new AnnotationFault(
					family: 'x-openregister-merge',
					errors: MasterDataAnnotationValidators::merge()->validate($annotation->shape()),
					text: $annotation->label() . ' is invalid and was ignored (merge falls back to defaults)'
				)
			);
		}
	}//end checkMerge()

	/**
	 * Log a fault with the messages of its errors, and record it as discarded, if it has any.
	 *
	 * @param Schema          $schema The schema being saved.
	 * @param AnnotationFault $fault  The annotation's family, errors and meaning.
	 *
	 * @return void
	 */
	private function warn(Schema $schema, AnnotationFault $fault): void {
		if ($fault->found() === true) {
			$this->logger->warning($fault->message());
			$this->discarded?->record(family: $fault->family, schema: $schema, errors: $fault->errors);
		}
	}//end warn()
}//end class
