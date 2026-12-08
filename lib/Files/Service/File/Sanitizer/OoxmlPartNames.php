<?php

/**
 * OoxmlPartNames: part-name arithmetic inside an OOXML package.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\File\Sanitizer
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Sanitizer;

/**
 * The relationships part of a part, and a relationship target resolved against its source.
 *
 * Stateless string arithmetic, kept apart from the package that holds the parts.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File\Sanitizer
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */
final class OoxmlPartNames {

	/**
	 * The relationships file of a part (`xl/_rels/workbook.xml.rels` for `xl/workbook.xml`).
	 *
	 * @param string $part The source part name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public static function relsName(string $part): string {
		$directory = dirname($part);
		$prefix    = '';
		// The package itself is the part '' and dirname('') is '', not '.': its relationships live in `_rels/.rels`.
		if ($directory !== '.' && $directory !== '') {
			$prefix = $directory . '/';
		}

		return $prefix . '_rels/' . basename($part) . '.rels';
	}//end relsName()

	/**
	 * A relationship target as a part name: relative to the source's folder, or absolute from the root.
	 *
	 * @param string $source The source part name.
	 * @param string $target The relationship's Target.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public static function resolve(string $source, string $target): string {
		if (str_starts_with($target, '/') === true) {
			return ltrim($target, '/');
		}

		$directory = dirname($source);
		$segments  = [];
		if ($directory !== '.' && $directory !== '') {
			$segments = explode('/', $directory);
		}

		foreach (explode('/', $target) as $segment) {
			if ($segment === '..') {
				array_pop($segments);
			} elseif ($segment !== '.' && $segment !== '') {
				$segments[] = $segment;
			}
		}

		return implode('/', $segments);
	}//end resolve()
}//end class
