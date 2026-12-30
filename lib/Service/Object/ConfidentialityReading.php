<?php

/**
 * OpenRegister ConfidentialityReading
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-the-resolved-classification-must-be-exposed-on-render-as-selfconfidentiality
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Db\Schema;

/**
 * What an object's confidentiality is judged on: its schema, its stored data
 * and the moment a release is measured against (the time of reading, unless
 * set with at()).
 *
 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-the-resolved-classification-must-be-exposed-on-render-as-selfconfidentiality
 */
final class ConfidentialityReading
{

	/**
	 * The moment a release is measured against.
	 *
	 * @var DateTimeInterface
	 */
	public DateTimeInterface $now;

	/**
	 * Read the object's confidentiality now.
	 *
	 * @param Schema|null          $schema The object's schema.
	 * @param array<string, mixed> $stored The stored object data, before any projection.
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-the-resolved-classification-must-be-exposed-on-render-as-selfconfidentiality
	 */
	public function __construct(
		public readonly ?Schema $schema,
		public readonly array $stored,
	) {
		$this->now = new DateTimeImmutable();
	}//end __construct()

	/**
	 * The same reading, measured against another moment.
	 *
	 * @param DateTimeInterface $now The moment a release is measured against.
	 *
	 * @return self The reading at that moment.
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-the-resolved-classification-must-be-exposed-on-render-as-selfconfidentiality
	 */
	public function at(DateTimeInterface $now): self {
		$reading      = clone $this;
		$reading->now = $now;

		return $reading;
	}//end at()
}//end class
