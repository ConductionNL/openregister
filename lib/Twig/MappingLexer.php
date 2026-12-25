<?php

/**
 * The lexer of mapping templates: Twig's, with unknown escapes kept ({@see MappingTemplateEscapes}).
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

use Twig\Lexer;
use Twig\Source;
use Twig\TokenStream;

/**
 * Tokenizes a mapping template after keeping its unknown escapes.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) MappingTemplateEscapes is a stateless rewrite of its argument.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
 */
final class MappingLexer extends Lexer {

	/**
	 * Tokenize the source with every unknown escape in its strings kept.
	 *
	 * @param Source $source The template source.
	 *
	 * @return TokenStream The tokens.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function tokenize(Source $source): TokenStream {
		$kept = new Source(code: MappingTemplateEscapes::keepUnknown(code: $source->getCode()), name: $source->getName(), path: $source->getPath());

		return parent::tokenize(source: $kept);
	}//end tokenize()
}//end class
