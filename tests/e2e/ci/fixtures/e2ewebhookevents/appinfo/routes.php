<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

return [
	'routes' => [
		['name' => 'fire#deliver', 'url' => '/parcels/{parcel}/delivered', 'verb' => 'POST'],
	],
];
