<?php

/**
 * OpenRegister Previewed Object
 *
 * The object a reference card previews: the parsed reference that names it
 * and its serialised data.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference;

/**
 * A previewed object: its parsed reference and its serialised data.
 *
 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
 */
final class PreviewedObject {

	/**
	 * Constructor.
	 *
	 * @param array{registerId: int, schemaId: int, uuid: string} $parsed     The parsed reference.
	 * @param array<string, mixed>                                $objectData The serialised object.
	 */
	public function __construct(
		public readonly array $parsed,
		public readonly array $objectData,
	) {
	}//end __construct()
}//end class
