<?php

/**
 * Sample file for the dependency reader pin: group use, a bare name in its own namespace, and a port
 * another component owns under lib/Kernel/Contracts/ (an allowed edge).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace Fx\Alpha;

use Fx\Kernel\{Contracts\Clock as KernelClock, Contracts\Missing};
use Fx\Kernel\Contracts\Beta\PolicyPort;

final class Service {
	public function __construct(private KernelClock $clock, private Policy $policy, private PolicyPort $port) {
	}
}
