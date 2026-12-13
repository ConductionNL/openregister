<?php

/**
 * OpenRegister ConfigurationMatrixCopy
 *
 * Which matrix a copy takes, from where onto where, at which layer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ConfigurationDeployment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ConfigurationDeployment;

/**
 * The address of a matrix copy: the key prefix naming the matrix, its source and
 * target, and the layer both live at.
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 */
final class ConfigurationMatrixCopy {

	/**
	 * The layer both addresses live at; the subject layer when none was named.
	 *
	 * @var string
	 */
	public readonly string $layer;

	/**
	 * Name the copy.
	 *
	 * @param string      $prefix  The key prefix naming the matrix.
	 * @param string      $fromRef The subject or bundle to copy from.
	 * @param string      $toRef   The subject or bundle to copy onto.
	 * @param string|null $layer   The layer both addresses live at; the subject layer when null.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function __construct(
		public readonly string $prefix,
		public readonly string $fromRef,
		public readonly string $toRef,
		?string $layer = null,
	) {
		$this->layer = ($layer ?? ConfigurationLayer::SUBJECT);
	}//end __construct()
}//end class
