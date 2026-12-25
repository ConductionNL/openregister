<?php

/**
 * OpenRegister Schema Import — EasyRdf's Turtle parser with a line counter that survives unread().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Rdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Rdf;

use EasyRdf\Parser\Turtle;

/**
 * Workaround for sweetrdf/easyrdf 1.19.0: Turtle::unread() puts a line feed back without
 * lowering the line counter, so every token that ends at a line break moves the reported
 * line one further. A missing "." at the end of line 41 was reported on line 43. Parsing is
 * unchanged; only the position in a parse error is corrected.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class PositionedTurtleParser extends Turtle {

	/**
	 * Steps back over characters and keeps line and column in step with the byte position.
	 *
	 * @param mixed $chars The characters to restore (-1 at the end of the input).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	#[\Override]
	protected function unread($chars) {
		parent::unread(chars: $chars);
		if (is_string($chars) === false || str_contains($chars, "\n") === false) {
			return;
		}

		$this->line  -= substr_count($chars, "\n");
		$lineStart    = $this->lineStart();
		$this->column = mb_strlen(substr($this->data, $lineStart, $this->bytePos - $lineStart), 'UTF-8') + 1;
	}//end unread()

	/**
	 * The byte offset where the line holding the current position starts.
	 *
	 * @return int The offset.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function lineStart(): int {
		if ($this->bytePos <= 0) {
			return 0;
		}

		$before = strrpos($this->data, "\n", $this->bytePos - strlen($this->data) - 1);
		if ($before === false) {
			return 0;
		}

		return $before + 1;
	}//end lineStart()

}//end class
