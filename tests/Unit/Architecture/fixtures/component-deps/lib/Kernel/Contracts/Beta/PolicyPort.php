<?php

/**
 * Sample file for the dependency reader pin: a port Beta owns under lib/Kernel/Contracts/.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace Fx\Kernel\Contracts\Beta;

interface PolicyPort {
	public function allows(): bool;
}
