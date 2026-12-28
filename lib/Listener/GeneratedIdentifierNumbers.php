<?php

/**
 * GeneratedIdentifierNumbers: the number one declared property gets from its counter.
 *
 * Split out of GeneratedIdentifierIssuer, which decides for which properties
 * a number is drawn and refuses the write when none can be; this class draws
 * it: it reads the counter, skips reserved values, keys a random sequence,
 * splits a partitioned counter and pushes the counter past a supplied value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Core\RunningNumbersInterface;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclarationInterface;
use OCA\OpenRegister\Service\Schemas\SequenceDraw;
use OCP\IConfig;
use RuntimeException;

/**
 * Draws the number of one declared property of an object that is being created.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class GeneratedIdentifierNumbers {

	/**
	 * Constructor.
	 *
	 * @param RunningNumbersInterface $sequences Reserves a number, atomically.
	 * @param IConfig|null            $config    The instance secret that keys a random sequence.
	 */
	public function __construct(
		private readonly RunningNumbersInterface $sequences,
		private readonly ?IConfig $config=null,
	) {
	}//end __construct()

	/**
	 * The number one empty property gets, or null when a value was supplied.
	 *
	 * A create or import that brought its own value keeps it, and pushes the
	 * counter past it so the next create cannot collide with what was just
	 * imported.
	 *
	 * @param GeneratedIdentifierIssueRun $run   The write, its declarations, data and moment.
	 * @param string                      $field The declared property.
	 *
	 * @return string|null The rendered identifier, or null when the supplied value is kept.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	public function numberFor(GeneratedIdentifierIssueRun $run, string $field): ?string {
		$declaration = $run->declarations[$field];
		$partition   = $this->partitionOf(declaration: $declaration, data: $run->data);
		$counter     = new GeneratedIdentifierCounter(declaration: $declaration, partition: $partition);
		$supplied    = (string)($run->data[$field] ?? '');
		if ($supplied !== '') {
			$this->advancePast(counter: $counter, value: $supplied);
			return null;
		}

		return $this->firstUnreserved(counter: $counter, moment: $run->now);

	}//end numberFor()

	/**
	 * Take numbers from the counter until one renders to a value that is not reserved.
	 *
	 * A skipped number is spent, never handed out later, so a reserved value
	 * stays unissued for good. A reserved pattern that matches every value would
	 * spin forever; after MAX_RESERVED_SKIPS the issue fails and the create is refused.
	 *
	 * @param GeneratedIdentifierCounter $counter The counter to take from, with the identifier's declaration.
	 * @param DateTimeImmutable          $moment  The moment of the create, which picks the counter's period.
	 *
	 * @return string The first unreserved value.
	 *
	 * @throws RuntimeException When every value tried is reserved.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	private function firstUnreserved(GeneratedIdentifierCounter $counter, DateTimeImmutable $moment): string {
		$declaration = $counter->declaration;
		$scope       = $counter->scopeKey(period: $declaration->periodAt(moment: $moment));
		for ($tried = 0; $tried <= GeneratedIdentifierDeclarationInterface::MAX_RESERVED_SKIPS; $tried++) {
			$draw  = new SequenceDraw(value: $this->sequences->reserveNext($scope), randomKey: $this->randomKey(declaration: $declaration));
			$value = $declaration->render(draw: $draw, moment: $moment);
			if ($declaration->isReserved(value: $value) === false) {
				return $value;
			}
		}

		throw new RuntimeException(sprintf('every value of sequence "%s" tried was reserved', $declaration->sequence()));
	}//end firstUnreserved()

	/**
	 * The permutation key of a random sequence: the instance secret narrowed to
	 * the sequence's name, so two sequences never share a code order.
	 *
	 * @param GeneratedIdentifierDeclarationInterface $declaration The identifier's declaration.
	 *
	 * @return string|null The key, or null for a counter.
	 *
	 * @throws RuntimeException When the instance has no secret to key a random sequence with.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-sequence-may-be-random-rather-than-counted-req-gid-004
	 */
	private function randomKey(GeneratedIdentifierDeclarationInterface $declaration): ?string {
		if ($declaration->isRandom() === false) {
			return null;
		}

		$secret = (string)($this->config?->getSystemValueString('secret', '') ?? '');
		if ($secret === '') {
			throw new RuntimeException('the instance has no secret to key a random sequence');
		}

		return hash_hmac('sha256', 'openregister-generated-identifier:'.$declaration->sequence(), $secret);
	}//end randomKey()

	/**
	 * Push a counter past a value somebody else supplied.
	 *
	 * A value that does not parse against the format is left alone rather than
	 * refused. An instance that numbered its cases by hand before the
	 * annotation existed still has to be importable, and its old numbers are
	 * not this counter's to reason about.
	 *
	 * @param GeneratedIdentifierCounter $counter The counter of the property's declaration.
	 * @param string                     $value   The value that was supplied.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
	 */
	private function advancePast(GeneratedIdentifierCounter $counter, string $value): void {
		$parsed = $counter->declaration->parse(value: $value);
		if ($parsed === null) {
			return;
		}

		$this->sequences->advanceTo(
			$counter->scopeKey(period: $parsed['period']),
			reserved: $parsed['sequence']
		);

	}//end advancePast()

	/**
	 * The value of the object's partition property, or '' when the sequence has
	 * none or the object leaves it empty.
	 *
	 * Only a text or number value splits the counter; anything else (a list, an
	 * object) is not a value two objects can sensibly share, and counts as empty.
	 *
	 * @param GeneratedIdentifierDeclarationInterface $declaration The property's declaration.
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return string The partition value.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-sequence-may-count-separately-per-value-of-a-property
	 */
	private function partitionOf(GeneratedIdentifierDeclarationInterface $declaration, array $data): string {
		$property = $declaration->getPartitionBy();
		if ($property === null) {
			return '';
		}

		$value = ($data[$property] ?? null);
		if (is_string($value) === true || is_int($value) === true) {
			return trim((string)$value);
		}

		return '';

	}//end partitionOf()
}//end class
