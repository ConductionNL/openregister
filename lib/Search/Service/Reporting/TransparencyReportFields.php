<?php

/**
 * TransparencyReportFields — the property names a Woo report reads.
 *
 * Configuration, not procedure: the defaults are the Woo register's own
 * names (`categorie`, `publicatiedatum`, `wettelijke_deadline`, `titel`),
 * and a request may name others (`categoryField`, `publishedField`,
 * `deadlineField`, `titleField`). A metadata column is named `@self.<x>`.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * The field names of a Woo report.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
final class TransparencyReportFields {
	/**
	 * Constructor.
	 *
	 * @param string $category  The information category.
	 * @param string $published The publication date.
	 * @param string $deadline  The statutory deadline.
	 * @param string $title     The title.
	 */
	public function __construct(
		public readonly string $category='categorie',
		public readonly string $published='publicatiedatum',
		public readonly string $deadline='wettelijke_deadline',
		public readonly string $title='titel',
	) {
	}//end __construct()

	/**
	 * The field names from request parameters, the defaults where none is given.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When a name is not a property name or `@self.<column>`.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public static function fromParams(array $params): self {
		$defaults = new self();
		$names = [];
		$params2fields = ['categoryField' => 'category', 'publishedField' => 'published', 'deadlineField' => 'deadline', 'titleField' => 'title'];
		foreach ($params2fields as $param => $field) {
			$name = trim((string)($params[$param] ?? ''));
			if ($name === '') {
				$name = $defaults->$field;
			}

			$names[$field] = self::checkedName(param: $param, name: $name);
		}

		return new self(category: $names['category'], published: $names['published'], deadline: $names['deadline'], title: $names['title']);
	}//end fromParams()

	/**
	 * A field name, refused unless it is a property name or `@self.<column>`.
	 *
	 * @param string $param The parameter it came from, for the refusal.
	 * @param string $name  The name.
	 *
	 * @return string The name.
	 *
	 * @throws InvalidArgumentException When the name is neither.
	 */
	private static function checkedName(string $param, string $name): string {
		if (preg_match('/^(@self\.)?[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
			throw new InvalidArgumentException('`'.$param.'` must be a property name or @self.<column>');
		}

		return $name;
	}//end checkedName()

	/**
	 * The fields the report reads.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function read(): array {
		return array_values(array_unique([$this->category, $this->published, $this->deadline, $this->title]));
	}//end read()
}//end class
