<?php

/**
 * The RS* and PS* signature algorithms a pinned JWT check may use.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Consumer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/authorization-service-public-hardened/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Consumer;

use Jose\Component\Signature\Algorithm\PS256;
use Jose\Component\Signature\Algorithm\PS384;
use Jose\Component\Signature\Algorithm\PS512;
use Jose\Component\Signature\Algorithm\RS256;
use Jose\Component\Signature\Algorithm\RS384;
use Jose\Component\Signature\Algorithm\RS512;
use Jose\Component\Signature\Algorithm\SignatureAlgorithm;

/**
 * Maps a pinned RS* or PS* name to its verifier algorithm; any other name has none.
 *
 * @spec openspec/changes/authorization-service-public-hardened/specs/auth-system/spec.md
 */
class RsaSignatureAlgorithms {

	/**
	 * The verifier algorithm for an RS* or PS* name, or null.
	 *
	 * @param string $algorithm The pinned algorithm.
	 *
	 * @return SignatureAlgorithm|null
	 *
	 * @spec openspec/changes/authorization-service-public-hardened/specs/auth-system/spec.md
	 */
	public function named(string $algorithm): ?SignatureAlgorithm {
		return match ($algorithm) {
			'RS256' => new RS256(),
			'RS384' => new RS384(),
			'RS512' => new RS512(),
			'PS256' => new PS256(),
			'PS384' => new PS384(),
			'PS512' => new PS512(),
			default => null,
		};
	}//end named()
}//end class
