<?php

/**
 * The record an anonymisation is planned for.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

/**
 * One record as an anonymisation sees it: the record (its uuid and payload)
 * and where its profile comes from (its schema's archival annotation and the
 * name the profile goes by in the report).
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class AnonymisationSubject {
	/**
	 * Hold the record and its profile source.
	 *
	 * @param AnonymisationRecord        $record  The record: its uuid and properties.
	 * @param AnonymisationProfileSource $profile Its schema's archival annotation and the profile's name.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function __construct(
		public readonly AnonymisationRecord $record,
		public readonly AnonymisationProfileSource $profile,
	) {
	}//end __construct()
}//end class
