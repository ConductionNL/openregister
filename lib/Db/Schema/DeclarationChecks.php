<?php

/**
 * DeclarationChecks: the checks a schema configuration save asks other areas for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

use OCA\OpenRegister\Kernel\Contracts\Core\CalendarDateDeclarationCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ShaclShapesBodyCheckInterface;

/**
 * The calendar date check (Processes) and the shacl slice body check (the
 * schema import's RDF parser), carried together through the configuration
 * rules so each constructor takes one bundle instead of one parameter per
 * check. A missing check means the rule checks the block's shape only.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class DeclarationChecks
{

	/**
	 * Constructor.
	 *
	 * @param CalendarDateDeclarationCheckInterface|null $calendarDates The check of a calendar-provider block's declared dates.
	 * @param ShaclShapesBodyCheckInterface|null         $shapesBodies  The check that a shacl slice body parses.
	 */
	public function __construct(
		private readonly ?CalendarDateDeclarationCheckInterface $calendarDates=null,
		private readonly ?ShaclShapesBodyCheckInterface $shapesBodies=null,
	) {
	}//end __construct()

	/**
	 * The calendar date check, when bound.
	 *
	 * @return CalendarDateDeclarationCheckInterface|null The check.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function calendarDates(): ?CalendarDateDeclarationCheckInterface {
		return $this->calendarDates;
	}//end calendarDates()

	/**
	 * The shacl slice body check, when bound.
	 *
	 * @return ShaclShapesBodyCheckInterface|null The check.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function shapesBodies(): ?ShaclShapesBodyCheckInterface {
		return $this->shapesBodies;
	}//end shapesBodies()
}//end class
