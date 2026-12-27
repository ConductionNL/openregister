<?php

/**
 * CallerNotice: whether the caller hears that an object it owned went to someone else.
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

/**
 * Whether a handover tells a caller who was the previous owner, in place of a boolean flag.
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */
enum CallerNotice {
	/**
	 * The previous owner hears of the handover, also when that is the caller.
	 */
	case Send;

	/**
	 * A caller who was the previous owner gets no notice; any other previous owner still does.
	 */
	case Skip;
}//end enum
