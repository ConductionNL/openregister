<?php

/**
 * OpenRegister DBAL source keys
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Dbal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dbal;

/**
 * The two fixed keys a DBAL virtual register is known by: the object-source provider id its
 * schemas are bound to, and the separator of a synthesised composite-primary-key id.
 *
 * They live here, not on DatabaseIntrospectionService, so the object-source classes that only
 * need these values do not depend on the introspection service.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class DbalSourceKeys {

	/**
	 * The object-source provider id every introspected schema is bound to.
	 *
	 * @var string
	 */
	public const PROVIDER_ID = 'dbal-source';

	/**
	 * Separator joining the parts of a synthesised composite-primary-key id.
	 *
	 * @var string
	 */
	public const COMPOSITE_ID_SEPARATOR = '::';

	/**
	 * Constants only; never instantiated.
	 */
	private function __construct() {
	}//end __construct()
}//end class
