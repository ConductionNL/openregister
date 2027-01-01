<?php

/**
 * OfficialsDirectory
 *
 * Reads the organisation's register of officials from the configured source (REQ-DKP-001).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-detected-person-gets-a-capacity-suggestion-with-its-source-req-dkp-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The officials, as `{name, capacity}` pairs, from an OfficialsSource.
 *
 * OfficialsReader reads the groups or the schema the source names. A source
 * that cannot be read gives no officials, so capacity falls back to role
 * words, and the failure is logged.
 *
 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-detected-person-gets-a-capacity-suggestion-with-its-source-req-dkp-001
 */
class OfficialsDirectory {

	/**
	 * The most objects a schema source is read for, per detection run.
	 *
	 * @var integer
	 */
	public const LIMIT = OfficialsReader::LIMIT;

	/**
	 * Constructor.
	 *
	 * @param OfficialsReader $reader Reads the officials of a groups or a schema source.
	 * @param LoggerInterface $logger Logs a source that cannot be read.
	 */
	public function __construct(
		private readonly OfficialsReader $reader,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The officials a source lists.
	 *
	 * @param array<string, mixed>|null $source The normalised source (OfficialsSource::normalise()), or null.
	 *
	 * @return list<array{name: string, capacity: string}> The officials.
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-detected-person-gets-a-capacity-suggestion-with-its-source-req-dkp-001
	 */
	public function officials(?array $source): array {
		if ($source === null) {
			return [];
		}

		try {
			return $this->reader->read(source: $source);
		} catch (Throwable $error) {
			$this->logger->warning(
				message: '[OfficialsDirectory] The officials source could not be read; capacity falls back to role words',
				context: ['type' => $source['type'] ?? null, 'error' => $error->getMessage()]
			);
			return [];
		}
	}//end officials()
}//end class
