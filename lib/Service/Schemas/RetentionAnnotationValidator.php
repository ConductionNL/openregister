<?php

/**
 * Refuses an `x-openregister-retention` declaration that cannot be followed
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/archivering-vernietiging/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use OCA\OpenRegister\Kernel\Contracts\Core\RetentionDeclarationCheckInterface;
use OCA\OpenRegister\Service\Relation\RelationPropertyShape;

/**
 * Checks `inheritAppraisalFrom` against the schema's own properties.
 *
 * A name that is not a property, or a property that holds no reference, would
 * be followed to nothing, so the declaration would hold nothing back while its
 * author believed a parent's permanent appraisal protected the records.
 *
 * @spec openspec/specs/archivering-vernietiging/spec.md
 */
class RetentionAnnotationValidator implements RetentionDeclarationCheckInterface {

	/**
	 * The key of the declared properties inside `x-openregister-retention`.
	 *
	 * The schema declaration is Core's vocabulary; the archival reader that
	 * follows the declaration reads the same key.
	 *
	 * @var string
	 */
	public const KEY = 'inheritAppraisalFrom';

	/**
	 * Why a declaration is refused; none when it is sound or absent.
	 *
	 * @param mixed                $annotation The `x-openregister-retention` value.
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/archivering-vernietiging/spec.md
	 */
	#[\Override]
	public function validate(mixed $annotation, array $properties): array {
		if ($annotation === null) {
			return [];
		}

		if (self::isObjectShaped(annotation: $annotation) === false) {
			return ['The annotation must be an object.'];
		}

		return self::listErrors(annotation: $annotation, properties: $properties);
	}//end validate()

	/**
	 * Whether the annotation is a JSON object: an array that is not a non-empty list.
	 *
	 * @param mixed $annotation The `x-openregister-retention` value.
	 *
	 * @return bool True for an object.
	 */
	private static function isObjectShaped(mixed $annotation): bool {
		return is_array($annotation) === true && ($annotation === [] || array_is_list($annotation) === false);
	}//end isObjectShaped()

	/**
	 * The errors of the annotation's list of property names.
	 *
	 * @param array<string, mixed> $annotation The annotation, known to be an object.
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return list<string> The errors.
	 *
	 * @spec openspec/specs/archivering-vernietiging/spec.md
	 */
	private static function listErrors(array $annotation, array $properties): array {
		if (array_key_exists(self::KEY, $annotation) === false) {
			return [];
		}

		$declared = $annotation[self::KEY];
		if (is_array($declared) === false || array_is_list($declared) === false) {
			return [self::KEY.' must be a list of property names.'];
		}

		$errors = [];
		foreach ($declared as $name) {
			$errors = array_merge($errors, self::refusalsOf(name: $name, properties: $properties));
		}

		return $errors;
	}//end listErrors()

	/**
	 * Why one declared name is refused.
	 *
	 * @param mixed                $name       The declared name.
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return list<string>
	 */
	private static function refusalsOf(mixed $name, array $properties): array {
		if (is_string($name) === false || trim($name) === '') {
			return [self::KEY.' must name properties by their non-empty name.'];
		}

		if (array_key_exists($name, $properties) === false) {
			return [sprintf("%s names '%s', which is not a property of this schema.", self::KEY, $name)];
		}

		if (RelationPropertyShape::isReferenceProperty(property: $properties[$name]) === false) {
			return [sprintf("%s names '%s', which does not reference other objects.", self::KEY, $name)];
		}

		return [];
	}//end refusalsOf()
}//end class
