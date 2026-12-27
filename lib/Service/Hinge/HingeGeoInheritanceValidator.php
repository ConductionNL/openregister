<?php

/**
 * HingeGeoInheritanceValidator — schema-save checks for the
 * geographic-inheritance annotation.
 *
 * Every `from` source names a reference property on the schema. A source that
 * names nothing, or a property the schema does not declare, collects no
 * features, which reads exactly like an object without geography.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Hinge
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Hinge;

/**
 * Pure validation of x-openregister-geo-inheritance. No I/O, no framework.
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hinge
 */
final class HingeGeoInheritanceValidator {

	/**
	 * The message of each finding code, filled with sprintf.
	 *
	 * @var array<string, string>
	 */
	private const MESSAGES = [
		'geo-inheritance-empty' => 'x-openregister-geo-inheritance must declare `from`: the reference properties to collect features through.',
		'geo-inheritance-unnamed' => 'A geographic-inheritance source names no reference property.',
		'geo-inheritance-unknown' => 'Geographic inheritance reads through "%s", which this schema does not declare.',
	];

	/**
	 * Check every inherited-geography source names a reference property.
	 *
	 * @param mixed              $geo           The declared geographic-inheritance block.
	 * @param array<int, string> $propertyNames The schema's own property names.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function validate(mixed $geo, array $propertyNames): array {
		if (is_array($geo) === false) {
			return [];
		}

		$sources = ($geo['from'] ?? null);
		if (is_array($sources) === false) {
			return [$this->finding(code: 'geo-inheritance-empty')];
		}

		return $this->sourceFindings(sources: $sources, propertyNames: $propertyNames);
	}//end validate()

	/**
	 * The findings for each declared source.
	 *
	 * @param array<int, mixed>  $sources       The declared `from` sources.
	 * @param array<int, string> $propertyNames The schema's property names.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function sourceFindings(array $sources, array $propertyNames): array {
		$errors = [];
		foreach ($sources as $source) {
			$finding = $this->sourceFinding(through: $this->throughOf(source: $source), propertyNames: $propertyNames);
			if ($finding !== null) {
				$errors[] = $finding;
			}
		}

		return $errors;
	}//end sourceFindings()

	/**
	 * The reference property a source names: the source itself, or its `through` when it is an object.
	 *
	 * @param mixed $source The declared source.
	 *
	 * @return mixed The declared name, unvalidated.
	 */
	private function throughOf(mixed $source): mixed {
		if (is_array($source) === true) {
			return ($source['through'] ?? null);
		}

		return $source;
	}//end throughOf()

	/**
	 * Check the reference property one inherited-geography source names.
	 *
	 * @param mixed              $through       The declared reference property name.
	 * @param array<int, string> $propertyNames The schema's own property names.
	 *
	 * @return array{code: string, message: string}|null The finding, or null when the source is declared.
	 */
	private function sourceFinding(mixed $through, array $propertyNames): ?array {
		if (is_string($through) === false || $through === '') {
			return $this->finding(code: 'geo-inheritance-unnamed');
		}

		if (in_array($through, $propertyNames, true) === false) {
			return $this->finding(code: 'geo-inheritance-unknown', names: [$through]);
		}

		return null;
	}//end sourceFinding()

	/**
	 * One finding: a stable code and its message, filled with the offending names.
	 *
	 * @param string             $code  The machine-readable finding code, a key of MESSAGES.
	 * @param array<int, string> $names The names the message template mentions, in order.
	 *
	 * @return array{code: string, message: string} The finding.
	 */
	private function finding(string $code, array $names=[]): array {
		return ['code' => $code, 'message' => sprintf(self::MESSAGES[$code], ...$names)];
	}//end finding()
}//end class
