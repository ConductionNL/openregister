<?php

/**
 * OpenRegister Example Set Write
 *
 * One object an example set saves, and how it is saved.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-second-install-writes-nothing-req-exs-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * The data an example set writes and the save options it writes them with: the table, the uuid of an update, the owner.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-second-install-writes-nothing-req-exs-005
 */
final class ExampleSetWrite {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $data    The object's data.
	 * @param ObjectSaveOptions    $options Where and as whom it is saved.
	 */
	public function __construct(
		public readonly array $data,
		public readonly ObjectSaveOptions $options,
	) {
	}//end __construct()
}//end class
