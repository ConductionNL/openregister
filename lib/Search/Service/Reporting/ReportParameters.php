<?php

/**
 * Run-time parameters of a report template.
 *
 * A template declares `parameters` (name, type, required, default). Its
 * filters name one with the marker `{"$param": "<name>"}` in place of a value;
 * a render supplies the values, and each marker is replaced by the typed
 * value. A value is never spliced into text, so it cannot change a filter's
 * shape.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Validates supplied parameter values and binds them into a template's filters.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportParameters {
	/**
	 * The types a parameter may declare.
	 *
	 * @var array<int, string>
	 */
	public const TYPES = ['string', 'integer', 'number', 'boolean', 'date'];

	/**
	 * The key of a filter value that stands for a parameter.
	 *
	 * @var string
	 */
	public const MARKER = '$param';

	/**
	 * Bind the supplied values into the template's filters.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $values   The supplied values by parameter name.
	 *
	 * @return array<string, mixed> The template with every marker replaced.
	 *
	 * @throws InvalidArgumentException When a required value is missing, a value has the wrong type or names no declared parameter.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function bind(array $template, array $values): array {
		$declared    = $this->declared(template: $template);
		$bound       = $this->resolve(declared: $declared, values: $values);
		$scope       = $this->scopeOf(declared: $declared, bound: $bound);

		if (isset($template['dataSource']) === true) {
			$template['dataSource'] = $this->withFilters(entry: $template['dataSource'], scope: $scope);
		}

		if (is_array($template['sections'] ?? null) === true) {
			$template['sections'] = array_map(
				fn (mixed $section): mixed => $scope['expressions']->apply(node: $this->withFilters(entry: $section, scope: $scope)),
				$template['sections']
			);
		}

		return $template;
	}//end bind()

	/**
	 * What binding needs: the typed values, the optional parameters without one, and the expression binder.
	 *
	 * @param array<string, array<string, mixed>> $declared The declarations.
	 * @param array<string, mixed>                $bound    The typed values.
	 *
	 * @return array{bound: array<string, mixed>, unset: array<int, string>, expressions: ReportExpressionParameters}
	 */
	private function scopeOf(array $declared, array $bound): array {
		return [
			'bound'       => $bound,
			'unset'       => array_values(array_diff(array_keys($declared), array_keys($bound))),
			'expressions' => new ReportExpressionParameters(declared: $declared, bound: $bound),
		];
	}//end scopeOf()

	/**
	 * The template's parameter declarations by name.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When a declaration is malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function declared(array $template): array {
		$list = ($template['parameters'] ?? []);
		if (is_array($list) === false) {
			throw new InvalidArgumentException('A template\'s `parameters` MUST be a list.');
		}

		$declared = [];
		foreach ($list as $parameter) {
			$entry = $this->declaration(parameter: $parameter);
			$declared[$entry['name']] = $entry;
		}

		return $declared;
	}//end declared()

	/**
	 * One declaration, checked: it has a name and a known type.
	 *
	 * @param mixed $parameter The declared parameter.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When it has no name or an unknown type.
	 */
	private function declaration(mixed $parameter): array {
		$entry = ['name' => '', 'type' => 'string'];
		if (is_array($parameter) === true) {
			$entry = $parameter + $entry;
		}

		if ((string)$entry['name'] === '') {
			throw new InvalidArgumentException('Every template parameter MUST have a `name`.');
		}

		if (in_array(needle: $entry['type'], haystack: self::TYPES, strict: true) === false) {
			throw new InvalidArgumentException(
				sprintf('Parameter `%s` MUST have a type of: %s', (string)$entry['name'], implode(', ', self::TYPES))
			);
		}

		return $entry;
	}//end declaration()

	/**
	 * The typed value of every declared parameter.
	 *
	 * @param array<string, array<string, mixed>> $declared The declarations.
	 * @param array<string, mixed>                $values   The supplied values.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When a value is missing, wrongly typed or undeclared.
	 */
	private function resolve(array $declared, array $values): array {
		$this->assertDeclared(declared: $declared, values: $values);

		$bound = [];
		foreach ($declared as $name => $parameter) {
			$value = ($values[$name] ?? $parameter['default'] ?? null);
			if ($value !== null && $value !== '') {
				$bound[$name] = $this->typed(parameter: $parameter, value: $value);
				continue;
			}

			$this->assertOptional(parameter: $parameter);
		}

		return $bound;
	}//end resolve()

	/**
	 * Refuse a supplied value whose name the template does not declare.
	 *
	 * @param array<string, array<string, mixed>> $declared The declarations.
	 * @param array<string, mixed>                $values   The supplied values.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a name is not declared.
	 */
	private function assertDeclared(array $declared, array $values): void {
		foreach (array_keys($values) as $name) {
			if (isset($declared[(string)$name]) === false) {
				throw new InvalidArgumentException(sprintf('Parameter `%s` is not declared by the template.', (string)$name));
			}
		}
	}//end assertDeclared()

	/**
	 * Refuse a required parameter that has no value.
	 *
	 * @param array<string, mixed> $parameter The declaration.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the parameter is required.
	 */
	private function assertOptional(array $parameter): void {
		if (($parameter['required'] ?? false) === true) {
			throw new InvalidArgumentException(sprintf('Parameter `%s` is required.', (string)$parameter['name']));
		}
	}//end assertOptional()

	/**
	 * A value as its declared type.
	 *
	 * @param array<string, mixed> $parameter The declaration.
	 * @param mixed                $value     The supplied value.
	 *
	 * @return mixed
	 *
	 * @throws InvalidArgumentException When the value is not of the type.
	 */
	private function typed(array $parameter, mixed $value): mixed {
		$type = $parameter['type'];
		if ($this->isOfType(type: $type, value: $value) === false) {
			throw new InvalidArgumentException(sprintf('Parameter `%s` MUST be of type %s.', (string)$parameter['name'], $type));
		}

		return match ($type) {
			'integer' => (int)$value,
			'number'  => $value + 0,
			'boolean' => in_array(needle: $value, haystack: [true, 'true', '1'], strict: true),
			default   => (string)$value,
		};
	}//end typed()

	/**
	 * Whether a supplied value can be read as a type.
	 *
	 * @param string $type  The declared type.
	 * @param mixed  $value The supplied value.
	 *
	 * @return bool
	 */
	private function isOfType(string $type, mixed $value): bool {
		return match ($type) {
			'integer' => $this->isInteger(value: $value),
			'number'  => is_numeric($value),
			'boolean' => $this->isBoolean(value: $value),
			'date'    => $this->isDate(value: $value),
			default   => $this->isText(value: $value),
		};
	}//end isOfType()

	/**
	 * Whether a value is a whole number or text of one.
	 *
	 * @param mixed $value The supplied value.
	 *
	 * @return bool
	 */
	private function isInteger(mixed $value): bool {
		return is_int($value) === true || (is_string($value) === true && preg_match('/^-?\\d+$/', $value) === 1);
	}//end isInteger()

	/**
	 * Whether a value is a boolean or its text form.
	 *
	 * @param mixed $value The supplied value.
	 *
	 * @return bool
	 */
	private function isBoolean(mixed $value): bool {
		return is_bool($value) === true || in_array(needle: $value, haystack: ['true', 'false', '1', '0'], strict: true);
	}//end isBoolean()

	/**
	 * Whether a value is a date as `YYYY-MM-DD`.
	 *
	 * @param mixed $value The supplied value.
	 *
	 * @return bool
	 */
	private function isDate(mixed $value): bool {
		return is_string($value) === true && preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $value) === 1;
	}//end isDate()

	/**
	 * Whether a value is text or a whole number.
	 *
	 * @param mixed $value The supplied value.
	 *
	 * @return bool
	 */
	private function isText(mixed $value): bool {
		return is_string($value) === true || is_int($value) === true;
	}//end isText()

	/**
	 * A data source or section with the markers in its filters, and in its roll-up's filters, replaced.
	 *
	 * @param mixed                $entry The data source or section.
	 * @param array{bound: array<string, mixed>, unset: array<int, string>, expressions: ReportExpressionParameters} $scope The binding scope.
	 *
	 * @return mixed The entry, unchanged when it has no filters.
	 */
	private function withFilters(mixed $entry, array $scope): mixed {
		if (is_array($entry) === true && is_array($entry['filters'] ?? null) === true) {
			$entry['filters'] = $this->replace(node: $entry['filters'], scope: $scope);
		}

		if (is_array($entry) === true && is_array($entry['rollUp']['filters'] ?? null) === true) {
			$entry['rollUp']['filters'] = $this->replace(node: $entry['rollUp']['filters'], scope: $scope);
		}

		return $this->withLookupFilters(entry: $entry, scope: $scope);
	}//end withFilters()

	/**
	 * The entry with the markers in each declared lookup's own `filters` replaced.
	 *
	 * @param mixed                $entry The section.
	 * @param array<string, mixed> $scope The typed values, the unset optional parameters and the expression binder.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function withLookupFilters(mixed $entry, array $scope): mixed {
		if (is_array($entry) === false || is_array($entry['lookups'] ?? null) === false) {
			return $entry;
		}

		foreach ($entry['lookups'] as $name => $lookup) {
			if (is_array($lookup['filters'] ?? null) === true) {
				$entry['lookups'][$name]['filters'] = $this->replace(node: $lookup['filters'], scope: $scope);
			}
		}

		return $entry;
	}//end withLookupFilters()

	/**
	 * Replace every marker in a filter tree.
	 *
	 * @param array<mixed, mixed>  $node  The filter tree.
	 * @param array{bound: array<string, mixed>, unset: array<int, string>, expressions: ReportExpressionParameters} $scope The binding scope.
	 *
	 * @return array<mixed, mixed> The tree, without the entries of an unset optional parameter.
	 *
	 * @throws InvalidArgumentException When a marker names an undeclared parameter.
	 */
	private function replace(array $node, array $scope): array {
		foreach ($node as $key => $value) {
			if (is_array($value) === false) {
				continue;
			}

			if ($this->isUnsetMarker(value: $value, unset: $scope['unset']) === true) {
				unset($node[$key]);
				continue;
			}

			$node[$key] = $this->replaceValue(value: $value, scope: $scope);
		}

		return $node;
	}//end replace()

	/**
	 * Whether a filter value is a marker for an optional parameter that has no value.
	 *
	 * @param array<mixed, mixed> $value The filter value.
	 * @param array<int, string>  $unset The optional parameters without a value.
	 *
	 * @return bool
	 */
	private function isUnsetMarker(array $value, array $unset): bool {
		return array_keys($value) === [self::MARKER] && in_array(needle: (string)$value[self::MARKER], haystack: $unset, strict: true) === true;
	}//end isUnsetMarker()

	/**
	 * A filter value that is a marker as its parameter's value, else the value with its own markers replaced.
	 *
	 * @param array<mixed, mixed>  $value The filter value.
	 * @param array{bound: array<string, mixed>, unset: array<int, string>, expressions: ReportExpressionParameters} $scope The binding scope.
	 *
	 * @return mixed
	 *
	 * @throws InvalidArgumentException When a marker names an undeclared parameter.
	 */
	private function replaceValue(array $value, array $scope): mixed {
		if (array_keys($value) !== [self::MARKER]) {
			return $this->replace(node: $value, scope: $scope);
		}

		$name  = (string)$value[self::MARKER];
		$bound = $scope['bound'];
		if (array_key_exists($name, $bound) === false) {
			throw new InvalidArgumentException(sprintf('Parameter `%s` is used in a filter but has no value or default.', $name));
		}

		return $bound[$name];
	}//end replaceValue()
}//end class
