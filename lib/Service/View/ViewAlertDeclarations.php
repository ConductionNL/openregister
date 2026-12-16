<?php

/**
 * ViewAlertDeclarations: the one Core class behind ViewAlertsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\View
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\View;

use OCA\OpenRegister\Kernel\Contracts\Core\ViewAlertsInterface;
use OCA\OpenRegister\Kernel\Contracts\ViewAlertInterface;

/**
 * Reads view alert declarations through ViewAlert's own static readers, so the
 * refusals, and the field each one names, stay ViewAlert's.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class ViewAlertDeclarations implements ViewAlertsInterface {

	/**
	 * The alert a request body declares: null to leave it, [] to clear it, else the declaration.
	 *
	 * @param array<string, mixed> $body The request body.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function declaredIn(array $body): ?array {
		return ViewAlert::declaredIn(body: $body);
	}//end declaredIn()

	/**
	 * Read a declared alert, refusing anything that is not one; null when none is declared.
	 *
	 * @param mixed $raw The declared block.
	 *
	 * @return ViewAlertInterface|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function parse(mixed $raw): ?ViewAlertInterface {
		return ViewAlert::parse(raw: $raw);
	}//end parse()

	/**
	 * The canonical stored form of a declared alert; null when none is declared.
	 *
	 * @param mixed $raw The declared block.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function canonical(mixed $raw): ?array {
		return ViewAlert::parse(raw: $raw)?->jsonSerialize();
	}//end canonical()
}//end class
