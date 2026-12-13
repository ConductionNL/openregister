<?php

/**
 * The class and reason a cascade restore gives one existing object, and the reference it would put back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

/**
 * A verdict on one object the delete acted on, before it is named the way the caller may see it.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class CascadeVerdict {
	/**
	 * Constructor.
	 *
	 * @param string      $class    One of {@see CascadeRestoreService::CLASSES}.
	 * @param string      $reason   Why.
	 * @param string|null $property The reference property, for a survivor.
	 * @param mixed       $relinkTo The value a relink writes.
	 */
	public function __construct(
		public readonly string $class,
		public readonly string $reason,
		public readonly ?string $property=null,
		public readonly mixed $relinkTo=null,
	) {
	}//end __construct()
}//end class
