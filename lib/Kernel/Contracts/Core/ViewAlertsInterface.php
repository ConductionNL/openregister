<?php

/**
 * Core port: read the count alert a saved view declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\ViewAlertInterface;

/**
 * What a caller outside Core asks of view alerts (core.md section 3.2).
 *
 * Implemented by Service/View/ViewAlertDeclarations over Service/View/ViewAlert. The
 * constants are literals equal to ViewAlert's.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ViewAlertsInterface {

	/**
	 * The count is at or above the threshold.
	 */
	public const GTE = 'gte';

	/**
	 * The count is at or below the threshold.
	 */
	public const LTE = 'lte';

	/**
	 * The prefix of a recipient that names a user.
	 */
	public const USER_PREFIX = 'user:';

	/**
	 * The alert waits for its line to be crossed.
	 */
	public const ARMED = 'armed';

	/**
	 * The alert fired and waits for the count to fall back.
	 */
	public const FIRED = 'fired';

	/**
	 * The shortest interval, in seconds, between two evaluations.
	 */
	public const MIN_EVERY = 300;

	/**
	 * The alert a request body declares: null to leave it, [] to clear it, else the declaration.
	 *
	 * @param array<string, mixed> $body The request body.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws \OCA\OpenRegister\Exception\InvalidViewAlertException When `alert` is neither empty nor an object.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function declaredIn(array $body): ?array;

	/**
	 * Read a declared alert, refusing anything that is not one; null when none is declared.
	 *
	 * @param mixed $raw The declared block.
	 *
	 * @return ViewAlertInterface|null
	 *
	 * @throws \OCA\OpenRegister\Exception\InvalidViewAlertException When a declared alert does not read, naming the field.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function parse(mixed $raw): ?ViewAlertInterface;

	/**
	 * The canonical stored form of a declared alert, refusing anything that is not one; null when none is declared.
	 *
	 * @param mixed $raw The declared block.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws \OCA\OpenRegister\Exception\InvalidViewAlertException When a declared alert does not read, naming the field.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function canonical(mixed $raw): ?array;
}//end interface
