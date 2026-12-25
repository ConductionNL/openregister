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
	public static function bind(array $template, array $values): array {
		$bound = self::resolve(declared: self::declared(template: $template), values: $values);

		$dataSource = ($template['dataSource'] ?? null);
		if (is_array($dataSource) === true && is_array($dataSource['filters'] ?? null) === true) {
			$template['dataSource']['filters'] = self::replace(node: $dataSource['filters'], bound: $bound);
		}

		$sections = ($template['sections'] ?? null);
		if (is_array($sections) === true) {
			foreach ($sections as $index => $section) {
				if (is_array($section) === true && is_array($section['filters'] ?? null) === true) {
					$template['sections'][$index]['filters'] = self::replace(node: $section['filters'], bound: $bound);
				}
			}
		}

		return $template;
	}//end bind()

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
	public static function declared(array $template): array {
		$list = ($template['parameters'] ?? []);
		if (is_array($list) === false) {
			throw new InvalidArgumentException('A template\'s `parameters` MUST be a list.');
		}

		$declared = [];
		foreach ($list as $parameter) {
			$name = '';
			if (is_array($parameter) === true) {
				$name = (string)($parameter['name'] ?? '');
			}

			if ($name === '') {
				throw new InvalidArgumentException('Every template parameter MUST have a `name`.');
			}

			$type = (string)($parameter['type'] ?? 'string');
			if (in_array(needle: $type, haystack: self::TYPES, strict: true) === false) {
				throw new InvalidArgumentException(
					sprintf('Parameter `%s` MUST have a type of: %s', $name, implode(', ', self::TYPES))
				);
			}

			$parameter['type'] = $type;
			$declared[$name] = $parameter;
		}

		return $declared;
	}//end declared()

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
	private static function resolve(array $declared, array $values): array {
		foreach (array_keys($values) as $name) {
			if (isset($declared[(string)$name]) === false) {
				throw new InvalidArgumentException(sprintf('Parameter `%s` is not declared by the template.', (string)$name));
			}
		}

		$bound = [];
		foreach ($declared as $name => $parameter) {
			$value = ($values[$name] ?? $parameter['default'] ?? null);
			if ($value === null || $value === '') {
				if (($parameter['required'] ?? false) === true) {
					throw new InvalidArgumentException(sprintf('Parameter `%s` is required.', $name));
				}

				continue;
			}

			$bound[$name] = self::typed(name: $name, type: $parameter['type'], value: $value);
		}

		return $bound;
	}//end resolve()

	/**
	 * A value as its declared type.
	 *
	 * @param string $name  The parameter name, for the message.
	 * @param string $type  The declared type.
	 * @param mixed  $value The supplied value.
	 *
	 * @return mixed
	 *
	 * @throws InvalidArgumentException When the value is not of the type.
	 */
	private static function typed(string $name, string $type, mixed $value): mixed {
		$ok = match ($type) {
			'integer' => is_int($value) === true || (is_string($value) === true && preg_match('/^-?\d+$/', $value) === 1),
			'number'  => is_int($value) === true || is_float($value) === true || is_numeric($value) === true,
			'boolean' => is_bool($value) === true || in_array(needle: $value, haystack: ['true', 'false', '1', '0'], strict: true),
			'date'    => is_string($value) === true && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1,
			default   => is_string($value) === true || is_int($value) === true,
		};
		if ($ok === false) {
			throw new InvalidArgumentException(sprintf('Parameter `%s` MUST be of type %s.', $name, $type));
		}

		return match ($type) {
			'integer' => (int)$value,
			'number'  => $value + 0,
			'boolean' => in_array(needle: $value, haystack: [true, 'true', '1'], strict: true),
			default   => (string)$value,
		};
	}//end typed()

	/**
	 * Replace every marker in a filter tree.
	 *
	 * @param array<mixed, mixed>  $node  The filter tree.
	 * @param array<string, mixed> $bound The typed values.
	 *
	 * @return array<mixed, mixed>
	 *
	 * @throws InvalidArgumentException When a marker names an undeclared parameter.
	 */
	private static function replace(array $node, array $bound): array {
		foreach ($node as $key => $value) {
			if (is_array($value) === false) {
				continue;
			}

			if (array_keys($value) === [self::MARKER]) {
				$node[$key] = self::lookup(name: (string)$value[self::MARKER], bound: $bound);
				continue;
			}

			$node[$key] = self::replace(node: $value, bound: $bound);
		}

		return $node;
	}//end replace()

	/**
	 * The value of the parameter a marker names.
	 *
	 * @param string               $name  The parameter name.
	 * @param array<string, mixed> $bound The typed values.
	 *
	 * @return mixed
	 *
	 * @throws InvalidArgumentException When the template does not declare it.
	 */
	private static function lookup(string $name, array $bound): mixed {
		if (array_key_exists($name, $bound) === false) {
			throw new InvalidArgumentException(sprintf('Parameter `%s` is used in a filter but has no value or default.', $name));
		}

		return $bound[$name];
	}//end lookup()
}//end class
