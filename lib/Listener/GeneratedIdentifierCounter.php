<?php

/**
 * OpenRegister generated identifier counter
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclarationInterface;

/**
 * One named counter a generated identifier draws from: its declaration and the partition value that splits it.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-sequence-may-count-separately-per-value-of-a-property
 */
final readonly class GeneratedIdentifierCounter {

	/**
	 * The longest scope key the scope_key column holds.
	 *
	 * @var int
	 */
	public const SCOPE_KEY_LENGTH = 64;

	/**
	 * Constructor.
	 *
	 * @param GeneratedIdentifierDeclarationInterface $declaration The property's declaration.
	 * @param string                                  $partition   The value that splits the counter, '' for none.
	 */
	public function __construct(
		public GeneratedIdentifierDeclarationInterface $declaration,
		public string $partition='',
	) {
	}//end __construct()

	/**
	 * The scope key this counter draws from in one period.
	 *
	 * A named sequence is stored at register 0 and schema 0, a pair no register
	 * and no schema can carry, so a NAMED counter can never collide with one
	 * the `sequence` calculation node scopes to a real (register, schema). That
	 * sentinel is also what lets two schemas share a counter by naming it,
	 * which a per-schema scope cannot express.
	 *
	 * A partitioned counter adds the partition value, encoded so that no value
	 * can read as another sequence's name or period. An empty partition value
	 * draws from the unpartitioned counter, the one the sequence had before it
	 * was partitioned. A key that would not fit the scope_key column
	 * (SCOPE_KEY_LENGTH) carries a hash of the sequence and partition instead.
	 *
	 * @param string $period The period keying the counter.
	 *
	 * @return string The scope key.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-two-schemas-may-share-one-sequence
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-sequence-may-count-separately-per-value-of-a-property
	 */
	public function scopeKey(string $period): string {
		if ($this->partition === '') {
			return 'gen:'.$this->declaration->sequence().'|'.$period;
		}

		$key = 'gen:'.$this->declaration->sequence().'@'.rawurlencode($this->partition).'|'.$period;
		if (strlen($key) <= self::SCOPE_KEY_LENGTH) {
			return $key;
		}

		// Too long for the scope_key column: the sequence and partition are
		// hashed together, so a long value (a uuid, a full name) still gets a
		// counter of its own, the same one on every write, and the period
		// still ends the key.
		return 'gen:#'.sha1($this->declaration->sequence().'@'.$this->partition).'|'.$period;
	}//end scopeKey()
}//end class
