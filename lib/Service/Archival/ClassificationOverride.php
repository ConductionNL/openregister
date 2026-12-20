<?php

/**
 * Which selectielijst category applies to one record.
 *
 * The category is declared on the schema, and a schema may name an object
 * property through which one record overrides it (DECISIONS row 48: "record
 * management and selectielijst should be on schema type, and possible to
 * overwrite per object"). Pure: no store, no session, so every caller decides
 * the same way and a test can call it without wiring.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ValidationException;

/**
 * Resolves the schema's category and a record's override of it.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
class ClassificationOverride {

	/**
	 * The retention key an archivist's per-record category is kept under.
	 *
	 * Set through PUT /api/archival/objects/{id}/classification (openregister#2030);
	 * it wins over the record's own override property and the schema's category.
	 */
	public const ASSIGNMENT_KEY = 'classificationAssignment';

	/**
	 * The data property that holds a record's own category, or null when the schema allows none.
	 *
	 * Only a schema whose archive block is enabled lets a record carry its own category.
	 *
	 * @param Schema $schema The record's schema.
	 *
	 * @return string|null The property name.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function propertyOfSchema(Schema $schema): ?string {
		$archive = $schema->getArchive();
		if (($archive['enabled'] ?? false) !== true) {
			return null;
		}

		return $this->propertyOf(archive: $archive, configuration: ($schema->getConfiguration() ?? []));
	}//end propertyOfSchema()

	/**
	 * The object property a schema lets a record override its category with.
	 *
	 * `archive.classificationProperty` in the archive block, or
	 * `categoryProperty` in an `x-openregister-archival` block, the same
	 * pairing as `classification` and `category`.
	 *
	 * @param array<string, mixed> $archive       The schema's archive block.
	 * @param array<string, mixed> $configuration The schema's configuration.
	 *
	 * @return string|null The property name, or null when the schema allows no override.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function propertyOf(array $archive, array $configuration = []): ?string {
		$property = ($archive['classificationProperty'] ?? null);
		if ($this->text(value: $property) === null) {
			$annotation = ($configuration['x-openregister-archival'] ?? null);
			$property   = null;
			if (is_array($annotation) === true) {
				$property = ($annotation['categoryProperty'] ?? null);
			}
		}

		return $this->text(value: $property);
	}//end propertyOf()

	/**
	 * The value a record gives the override property, if it gives one.
	 *
	 * An absent key, null or a blank string is no override. Anything else is
	 * returned as given, so the caller can refuse a value that is not text.
	 *
	 * @param string|null          $property The override property, if declared.
	 * @param array<string, mixed> $data     The record's data.
	 *
	 * @return mixed The requested override, or null when the record asks for none.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function requested(?string $property, array $data): mixed {
		if ($property === null || array_key_exists($property, $data) === false) {
			return null;
		}

		$value = $data[$property];
		if ($value === null || (is_string($value) === true && trim($value) === '')) {
			return null;
		}

		if (is_string($value) === true) {
			return trim($value);
		}

		return $value;
	}//end requested()

	/**
	 * The category that applies: the record's override, else the schema's.
	 *
	 * @param CategoryDeclaration  $declaration The schema's archive block and configuration.
	 * @param array<string, mixed> $data        The record's data.
	 *
	 * @return string|null The effective category, or null when neither declares one.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function effective(CategoryDeclaration $declaration, array $data): ?string {
		$property  = $this->propertyOf(archive: $declaration->archive, configuration: $declaration->configuration);
		$requested = $this->requested(property: $property, data: $data);
		return $this->requestedOrDeclared(requested: $requested, archive: $declaration->archive);
	}//end effective()

	/**
	 * The category that applies to a stored record: an archivist's assignment, else effective().
	 *
	 * @param CategoryDeclaration  $declaration The schema's archive block and configuration.
	 * @param array<string, mixed> $data        The record's data.
	 * @param mixed                $retention   The record's retention block, as stored.
	 *
	 * @return string|null The effective category, or null when nothing declares one.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function effectiveForRecord(CategoryDeclaration $declaration, array $data, mixed $retention): ?string {
		return ($this->assigned(retention: $retention) ?? $this->effective(declaration: $declaration, data: $data));
	}//end effectiveForRecord()

	/**
	 * The category an archivist assigned to this record, if one did.
	 *
	 * @param mixed $retention The record's retention block, as stored.
	 *
	 * @return string|null The assigned category, or null when none is assigned.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function assigned(mixed $retention): ?string {
		if (is_array($retention) === false) {
			return null;
		}

		$assignment = ($retention[self::ASSIGNMENT_KEY] ?? null);
		if (is_array($assignment) === false) {
			return null;
		}

		return $this->text(value: ($assignment['classification'] ?? null));
	}//end assigned()

	/**
	 * The requested category when it is text, else the schema's own.
	 *
	 * @param mixed                $requested The record's override, as requested() reads it.
	 * @param array<string, mixed> $archive   The schema's archive block.
	 *
	 * @return string|null The effective category, or null when neither declares one.
	 */
	private function requestedOrDeclared(mixed $requested, array $archive): ?string {
		if (is_string($requested) === true) {
			return $requested;
		}

		return $this->text(value: ($archive['classification'] ?? null));
	}//end requestedOrDeclared()

	/**
	 * Refuse an override that is not text or names no selectielijst row.
	 *
	 * A category nobody can resolve would leave the record with the schema's
	 * defaults while it claims another category, so the save is refused and
	 * the message names the value.
	 *
	 * @param string|null           $property The override property, or null when none is declared
	 * @param array<string, mixed>  $data     The record's data as it will be stored
	 * @param SelectielijstResolver $resolver Resolves a category to its row
	 *
	 * @return void
	 *
	 * @throws ValidationException When the override is not text or matches no selectielijst row
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function guard(?string $property, array $data, SelectielijstResolver $resolver): void {
		$override = new RequestedCategory(property: $property, value: $this->requested(property: $property, data: $data));
		$this->refuseUnresolvable(override: $override, resolver: $resolver);
	}//end guard()

	/**
	 * Refuse a requested category that is not text or names no selectielijst row.
	 *
	 * @param RequestedCategory     $override The override property and the value the record gives it.
	 * @param SelectielijstResolver $resolver Resolves a category to its row
	 *
	 * @return void
	 *
	 * @throws ValidationException When the override is not text or matches no selectielijst row
	 */
	private function refuseUnresolvable(RequestedCategory $override, SelectielijstResolver $resolver): void {
		[$property, $requested] = [$override->property, $override->value];
		if ($requested === null) {
			return;
		}

		if (is_string($requested) === false) {
			throw new ValidationException(
				message: 'The selectielijst category in "' . (string) $property . '" must be text.'
			);
		}

		if ($resolver->entryFor(category: $requested) === null) {
			throw $this->unmatchedCategory(override: $override);
		}
	}//end refuseUnresolvable()

	/**
	 * The refusal for a requested category that matches no selectielijst row.
	 *
	 * @param RequestedCategory $override The property and the (string) category it names.
	 *
	 * @return ValidationException The refusal.
	 */
	private function unmatchedCategory(RequestedCategory $override): ValidationException {
		return new ValidationException(
			message: 'The selectielijst category "' . (string) $override->value . '" in "' . (string) $override->property
				. '" matches no selectielijst row.'
		);
	}//end unmatchedCategory()

	/**
	 * A non-empty trimmed string, or null.
	 *
	 * @param mixed $value The candidate.
	 *
	 * @return string|null The text.
	 */
	private function text(mixed $value): ?string {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end text()
}//end class
