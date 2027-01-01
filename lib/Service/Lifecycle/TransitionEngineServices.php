<?php

/**
 * Everything the transition engine is built from, wired by DI autowiring.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;

/**
 * Everything the transition engine is built from, wired by DI autowiring.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class TransitionEngineServices {
	/**
	 * Bundle the services.
	 *
	 * @param TransitionSubjects                      $subjects          The object service and the schema catalog.
	 * @param TransitionDispatch                      $dispatch          The event dispatcher, the write boundary and the action providers.
	 * @param TransitionPlatform                      $platform          The caller's session, the app config and the logger.
	 * @param ObjectAccessInterface                   $permissionHandler The access guard every transition passes.
	 * @param StringTypedValuesRestorerInterface|null $stringTypes       Puts decoded string-typed values back as text before the save.
	 */
	public function __construct(
		public readonly TransitionSubjects $subjects,
		public readonly TransitionDispatch $dispatch,
		public readonly TransitionPlatform $platform,
		public readonly ObjectAccessInterface $permissionHandler,
		public readonly ?StringTypedValuesRestorerInterface $stringTypes=null,
	) {
	}//end __construct()
}//end class
