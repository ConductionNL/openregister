<?php

/**
 * PHP's `??` over two compiled expressions: the right one when the left is null.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Twig
 * @package  OCA\OpenRegister\Twig
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Twig;

use Twig\Compiler;
use Twig\Node\Expression\Binary\AbstractBinary;

/**
 * `(left) ?? (right)`.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
 */
final class MappingNullCoalesceBinary extends AbstractBinary {

	/**
	 * The PHP operator.
	 *
	 * @param Compiler $compiler The compiler.
	 *
	 * @return Compiler The compiler.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function operator(Compiler $compiler): Compiler {
		return $compiler->raw('??');
	}//end operator()
}//end class
