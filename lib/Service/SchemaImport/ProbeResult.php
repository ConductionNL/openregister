<?php

/**
 * OpenRegister Schema Import — ProbeResult value object.
 *
 * What testing a provider found: whether it answered, a sentence an
 * administrator can act on, and details such as the API version or the
 * number of entries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category ValueObject
 * @package  OCA\OpenRegister\Service\SchemaImport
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

namespace OCA\OpenRegister\Service\SchemaImport;

/**
 * The result of probing a provider. A probe never writes.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */
final class ProbeResult {
	/**
	 * Optional record keys and their defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = ['detail' => []];

	/**
	 * Whether the provider answered with what its kind expects.
	 *
	 * @var bool
	 */
	public readonly bool $reachable;

	/**
	 * A sentence an administrator can act on.
	 *
	 * @var string
	 */
	public readonly string $message;

	/**
	 * Details such as the API version or the number of entries; never a secret.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $detail;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record The fields by name: reachable, message, detail (detail optional).
	 */
	public function __construct(array $record) {
		$record = $record + self::DEFAULTS;
		$this->reachable = $record['reachable'];
		$this->message = $record['message'];
		$this->detail = $record['detail'];
	}//end __construct()

	/**
	 * The probe result as the API answers it.
	 *
	 * @return array<string, mixed> reachable, message and detail.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function toArray(): array {
		return [
			'reachable' => $this->reachable,
			'message' => $this->message,
			'detail' => $this->detail,
		];
	}//end toArray()
}//end class
