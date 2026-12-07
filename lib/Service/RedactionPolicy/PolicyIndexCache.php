<?php

/**
 * PolicyIndexCache: the policy index, read from its source once until invalidated.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\RedactionPolicy;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * Holds the policy index so a run reads the term rules once, not once per
 * detected entity. A change to a termRule object invalidates it.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */
class PolicyIndexCache {

	/**
	 * The index, once built.
	 *
	 * @var PolicyIndex|null
	 */
	private ?PolicyIndex $index = null;

	/**
	 * The detectionPattern objects, once read, each carrying its `slug` at the top level.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private ?array $patterns = null;

	/**
	 * Constructor.
	 *
	 * @param TermRuleSourceInterface              $source        The termRule objects.
	 * @param ClockInterface                       $clock         The moment the time bounds are read against.
	 * @param DetectionPatternSourceInterface|null $patternSource The detectionPattern objects; none without it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	public function __construct(
		private readonly TermRuleSourceInterface $source,
		private readonly ClockInterface $clock,
		private readonly ?DetectionPatternSourceInterface $patternSource=null,
	) {
	}//end __construct()

	/**
	 * The index, read from the source on first use.
	 *
	 * @return PolicyIndex
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PolicyIndex::fromObjects() is the index's named constructor.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	public function index(): PolicyIndex {
		if ($this->index === null) {
			$this->index = PolicyIndex::fromObjects(
				objects: $this->source->termRuleObjects(),
				now: DateTimeImmutable::createFromInterface($this->clock->now())
			);
		}

		return $this->index;
	}//end index()

	/**
	 * The detectionPattern objects, read from the source on first use, each with
	 * its `slug` lifted from `@self` so the runner can name the pattern.
	 *
	 * A failed read propagates, as for the term rules: a missing pattern is a
	 * missed redaction, not an empty policy.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-an-officers-own-pattern-runs-beside-the-model-req-rpd-004
	 */
	public function patterns(): array {
		if ($this->patterns === null) {
			$patterns = [];
			foreach (($this->patternSource?->detectionPatternObjects() ?? []) as $object) {
				$patterns[] = self::withSlug(object: $object);
			}

			$this->patterns = $patterns;
		}

		return $this->patterns;
	}//end patterns()

	/**
	 * The object with its `slug` (and `uuid`) at the top level when only `@self` carries them.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return array<string, mixed>
	 */
	private static function withSlug(array $object): array {
		$self = ($object['@self'] ?? []);
		if (is_array($self) === false) {
			return $object;
		}

		foreach (['slug', 'uuid'] as $key) {
			if (isset($object[$key]) === false && is_string($self[$key] ?? null) === true) {
				$object[$key] = $self[$key];
			}
		}

		return $object;
	}//end withSlug()

	/**
	 * Whether an index is held, so a listener can skip work while there is nothing to drop.
	 *
	 * @return bool True once index() has built one and until invalidate().
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	public function isBuilt(): bool {
		return $this->index !== null || $this->patterns !== null;
	}//end isBuilt()

	/**
	 * Drop the index, so the next use reads the source again.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	public function invalidate(): void {
		$this->index    = null;
		$this->patterns = null;
	}//end invalidate()
}//end class
