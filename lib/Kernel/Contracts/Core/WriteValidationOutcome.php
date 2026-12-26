<?php
/**
 * WriteValidationOutcome: what one write validator decided about one object write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-the-validator-is-an-adapter-of-the-magic-engines-write-path-req-shv-017
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The verdict of one write validator on one write.
 *
 * Entries use the same shape as JSON Schema error entries (`property`,
 * `keyword`, `message`), so a refusal answers with the existing 422 body.
 */
final class WriteValidationOutcome {

	/**
	 * Whether the write must be refused; only refusal() sets it.
	 *
	 * @var boolean
	 */
	private bool $refuse = false;

	/**
	 * Build an outcome; use accept(), record() or refusal().
	 *
	 * @param array<int, array<string, mixed>> $entries  The findings, empty when there are none.
	 * @param array<string, mixed>|null        $metadata The block to store under the validator's key, or null to store none.
	 */
	private function __construct(
		public readonly array $entries,
		public readonly ?array $metadata,
	) {
	}//end __construct()

	/**
	 * An outcome that accepts the write and stores nothing.
	 *
	 * @return self
	 */
	public static function accept(): self {
		return self::record(entries: [], metadata: null);
	}//end accept()

	/**
	 * An outcome that lets the write through, with findings (warnings) and metadata to store.
	 *
	 * @param array<int, array<string, mixed>> $entries  The findings.
	 * @param array<string, mixed>|null        $metadata The block to store, or null.
	 *
	 * @return self
	 */
	public static function record(array $entries, ?array $metadata): self {
		return new self(entries: $entries, metadata: $metadata);
	}//end record()

	/**
	 * An outcome that refuses the write.
	 *
	 * @param array<int, array<string, mixed>> $entries  The findings the refusal answers with.
	 * @param array<string, mixed>|null        $metadata The block a caller may still read, or null.
	 *
	 * @return self
	 */
	public static function refusal(array $entries, ?array $metadata=null): self {
		$outcome         = new self(entries: $entries, metadata: $metadata);
		$outcome->refuse = true;
		return $outcome;
	}//end refusal()

	/**
	 * Whether the write must be refused.
	 *
	 * @return boolean True for an outcome built by refusal().
	 */
	public function refuses(): bool {
		return $this->refuse;
	}//end refuses()
}//end class
