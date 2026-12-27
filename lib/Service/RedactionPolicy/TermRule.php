<?php

/**
 * TermRule: one always or never-redact rule, read from a termRule object.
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
use Exception;

/**
 * A term rule as the matcher reads it.
 *
 * Built only for a rule that can match now: active, inside its time bounds,
 * with a uuid and at least one well-formed match rule of a known type.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 *
 * @psalm-type TermRuleFields = array{uuid: string, list: string, entityType?: string|null,
 *     matchRules?: array<int, array{type: string, value: string}>, bases?: array<int, string>,
 *     requestRef?: string|null, slug?: string|null, layer?: string}
 * @phpstan-type TermRuleFields array{uuid: string, list: string, entityType?: string|null,
 *     matchRules?: array<int, array{type: string, value: string}>, bases?: array<int, string>,
 *     requestRef?: string|null, slug?: string|null, layer?: string}
 */
final class TermRule {

	public const LIST_ALWAYS = 'always';
	public const LIST_NEVER = 'never';

	/**
	 * The match types a rule may use.
	 *
	 * @var array<int, string>
	 */
	public const MATCH_TYPES = ['exact', 'normalized', 'bsn', 'kvk'];

	/**
	 * The object's uuid.
	 *
	 * @var string
	 */
	public readonly string $uuid;

	/**
	 * always or never.
	 *
	 * @var string
	 */
	public readonly string $list;

	/**
	 * The entity type, or null for any.
	 *
	 * @var string|null
	 */
	public readonly ?string $entityType;

	/**
	 * The match rules.
	 *
	 * @var array<int, array{type: string, value: string}>
	 */
	public readonly array $matchRules;

	/**
	 * The ground identifiers.
	 *
	 * @var array<int, string>
	 */
	public readonly array $bases;

	/**
	 * For a request-scoped rule: its request.
	 *
	 * @var string|null
	 */
	public readonly ?string $requestRef;

	/**
	 * The object's slug.
	 *
	 * @var string|null
	 */
	public readonly ?string $slug;

	/**
	 * base or local.
	 *
	 * @var string
	 */
	public readonly string $layer;

	/**
	 * Constructor.
	 *
	 * @param TermRuleFields $rule The rule's fields:
	 *     uuid and list are required; no entity type covers any, no request scopes it to the
	 *     organisation, and the layer is local unless it says base.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	public function __construct(array $rule) {
		$this->uuid       = $rule['uuid'];
		$this->list       = $rule['list'];
		$this->entityType = ($rule['entityType'] ?? null);
		$this->matchRules = ($rule['matchRules'] ?? []);
		$this->bases      = ($rule['bases'] ?? []);
		$this->requestRef = ($rule['requestRef'] ?? null);
		$this->slug       = ($rule['slug'] ?? null);
		$this->layer      = ($rule['layer'] ?? 'local');
	}//end __construct()

	/**
	 * The rule a termRule object holds, or null when it cannot match at this moment.
	 *
	 * @param array<string, mixed> $object The object (with `@self` or top-level uuid/slug).
	 * @param DateTimeImmutable    $now    The moment matched at.
	 *
	 * @return self|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	public static function fromObject(array $object, DateTimeImmutable $now): ?self {
		$matchRules = self::wellFormed(matchRules: ($object['matchRules'] ?? null));
		if (self::isComplete(object: $object, matchRules: $matchRules) === false
			|| self::isLive(object: $object, now: $now) === false
		) {
			return null;
		}

		$requestRef = self::requestRef(object: $object);
		if ($requestRef === '') {
			// A request-scoped rule without a request applies to no call.
			return null;
		}

		return new self(self::fields(object: $object, resolved: ['matchRules' => $matchRules, 'requestRef' => $requestRef]));
	}//end fromObject()

	/**
	 * The constructor fields of a complete, live rule: read from the object, plus those already resolved.
	 *
	 * @param array<string, mixed> $object   The object.
	 * @param array<string, mixed> $resolved The well-formed `matchRules` and the `requestRef`.
	 *
	 * @return TermRuleFields
	 */
	private static function fields(array $object, array $resolved): array {
		return [
			'uuid'       => self::identity(object: $object, key: 'uuid'),
			'list'       => ($object['list'] ?? null),
			'entityType' => self::entityType(object: $object),
			'bases'      => self::bases(object: $object),
			'slug'       => self::identity(object: $object, key: 'slug'),
			'layer'      => (string) ($object['layer'] ?? 'local'),
		] + $resolved;
	}//end fields()

	/**
	 * Whether a rule names an identity, a known list and at least one usable match rule.
	 *
	 * @param array<string, mixed>                           $object     The object, for its uuid and stored list.
	 * @param array<int, array{type: string, value: string}> $matchRules The well-formed match rules.
	 *
	 * @return bool
	 */
	private static function isComplete(array $object, array $matchRules): bool {
		return self::identity(object: $object, key: 'uuid') !== null
			&& in_array(($object['list'] ?? null), [self::LIST_ALWAYS, self::LIST_NEVER], true) === true
			&& $matchRules !== [];
	}//end isComplete()

	/**
	 * Whether a rule is active and inside its validity window at this moment.
	 *
	 * @param array<string, mixed> $object The object.
	 * @param DateTimeImmutable    $now    The moment.
	 *
	 * @return bool
	 */
	private static function isLive(array $object, DateTimeImmutable $now): bool {
		return ($object['active'] ?? true) === true && self::isOpen(object: $object, now: $now) === true;
	}//end isLive()

	/**
	 * The base layers a rule names, as strings.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return array<int, string>
	 */
	private static function bases(array $object): array {
		return array_values(array_map('strval', array_filter((array) ($object['bases'] ?? []), 'is_scalar')));
	}//end bases()

	/**
	 * Whether the rule applies to a call for this request (null: no request).
	 *
	 * @param string|null $requestRef The call's policyContext.requestRef.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-002
	 */
	public function appliesTo(?string $requestRef): bool {
		return $this->requestRef === null || $this->requestRef === $requestRef;
	}//end appliesTo()

	/**
	 * Whether the rule covers a detected entity type.
	 *
	 * @param string $entityType The detected type.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	public function covers(string $entityType): bool {
		return $this->entityType === null || strcasecmp($this->entityType, $entityType) === 0;
	}//end covers()

	/**
	 * The entity type a rule covers: null (any) when it names none or OTHER.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return string|null
	 */
	private static function entityType(array $object): ?string {
		$entityType = trim((string) ($object['entityType'] ?? ''));
		if ($entityType === '' || $entityType === 'OTHER') {
			return null;
		}

		return $entityType;
	}//end entityType()

	/**
	 * The request a rule is scoped to: null for an organisation-wide rule,
	 * empty for a request-scoped rule that names no request.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return string|null
	 */
	private static function requestRef(array $object): ?string {
		if (($object['scope'] ?? 'organisation') !== 'request') {
			return null;
		}

		return (string) ($object['requestRef'] ?? '');
	}//end requestRef()

	/**
	 * The uuid or slug of an object, from `@self` first, else the top level.
	 *
	 * @param array<string, mixed> $object The object.
	 * @param string               $key    uuid or slug.
	 *
	 * @return string|null
	 */
	private static function identity(array $object, string $key): ?string {
		$self  = (array) ($object['@self'] ?? []);
		$value = ($self[$key] ?? $object[$key] ?? null);
		if ($key === 'uuid') {
			$value = ($self['uuid'] ?? $self['id'] ?? $object['uuid'] ?? $object['id'] ?? null);
		}

		if (is_scalar($value) === false || (string) $value === '') {
			return null;
		}

		return (string) $value;
	}//end identity()

	/**
	 * The well-formed match rules of a known type.
	 *
	 * @param mixed $matchRules The stored match rules.
	 *
	 * @return array<int, array{type: string, value: string}>
	 */
	private static function wellFormed(mixed $matchRules): array {
		$rules = [];
		foreach ((array) $matchRules as $rule) {
			if (self::isWellFormed(rule: $rule) === true) {
				$rules[] = ['type' => (string) $rule['type'], 'value' => (string) $rule['value']];
			}
		}

		return $rules;
	}//end wellFormed()

	/**
	 * Whether one stored match rule has a known type and a non-empty scalar value.
	 *
	 * @param mixed $rule The stored match rule.
	 *
	 * @return bool
	 */
	private static function isWellFormed(mixed $rule): bool {
		if (is_array($rule) === false || in_array(($rule['type'] ?? null), self::MATCH_TYPES, true) === false) {
			return false;
		}

		return is_scalar($rule['value'] ?? null) === true && (string) $rule['value'] !== '';
	}//end isWellFormed()

	/**
	 * Whether now falls inside the rule's validFrom and validUntil (an unreadable bound closes it).
	 *
	 * @param array<string, mixed> $object The object.
	 * @param DateTimeImmutable    $now    The moment.
	 *
	 * @return bool
	 */
	private static function isOpen(array $object, DateTimeImmutable $now): bool {
		try {
			return self::startsLater(object: $object, now: $now) === false
				&& self::endedBefore(object: $object, now: $now) === false;
		} catch (Exception) {
			return false;
		}
	}//end isOpen()

	/**
	 * Whether the rule's validFrom lies after now (none: it does not).
	 *
	 * @param array<string, mixed> $object The object.
	 * @param DateTimeImmutable    $now    The moment.
	 *
	 * @return bool
	 *
	 * @throws Exception When validFrom is unreadable.
	 */
	private static function startsLater(array $object, DateTimeImmutable $now): bool {
		$from = (string) ($object['validFrom'] ?? '');
		return $from !== '' && new DateTimeImmutable($from) > $now;
	}//end startsLater()

	/**
	 * Whether the rule's validUntil lies before now (none: it does not).
	 *
	 * @param array<string, mixed> $object The object.
	 * @param DateTimeImmutable    $now    The moment.
	 *
	 * @return bool
	 *
	 * @throws Exception When validUntil is unreadable.
	 */
	private static function endedBefore(array $object, DateTimeImmutable $now): bool {
		$until = (string) ($object['validUntil'] ?? '');
		return $until !== '' && new DateTimeImmutable($until) < $now;
	}//end endedBefore()
}//end class
