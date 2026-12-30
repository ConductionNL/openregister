<?php

/**
 * One number drawn from a generated identifier's sequence.
 *
 * A counter sequence renders the number itself. A random sequence renders the
 * number through a keyed permutation, so the draw carries that key with it.
 * Keeping the two together lets a declaration render a draw with the moment it
 * was taken, and nothing else.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-sequence-may-be-random-rather-than-counted-req-gid-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use LogicException;

/**
 * A sequence value and, for a random sequence, the key it is rendered with.
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-sequence-may-be-random-rather-than-counted-req-gid-004
 */
final class SequenceDraw
{

	/**
	 * Constructor.
	 *
	 * @param int         $value     The number taken from the counter.
	 * @param string|null $randomKey The permutation key; required for a random sequence.
	 */
	public function __construct(
		public readonly int $value,
		public readonly ?string $randomKey=null,
	) {
	}//end __construct()

	/**
	 * The key a random sequence renders this draw with; it cannot be missing.
	 *
	 * @return string The key.
	 *
	 * @throws LogicException When it is missing or empty.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-sequence-may-be-random-rather-than-counted-req-gid-004
	 */
	public function requiredKey(): string {
		if ($this->randomKey === null || $this->randomKey === '') {
			throw new LogicException('A random sequence is rendered with its key.');
		}

		return $this->randomKey;
	}//end requiredKey()
}//end class
