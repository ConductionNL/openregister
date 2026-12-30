<?php

/**
 * OpenRegister system-owned properties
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
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\WriteRuleRefusedException;

/**
 * The properties a schema marks `x-openregister-system-owned: true`, and what an API client's write does to them.
 *
 * A system-owned property is written by the backend only: a flow, a transition,
 * a job, a cascade. An API client, an administrator included, may not set it on
 * create nor change it on update; sending back the value it already has is not a
 * change. `readOnly` could not say this (it also refused the transition that
 * owns the field) and property authorization could not either (an administrator
 * bypasses it). Decision (#2644/#3596, 8 Dec 2026).
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-system-owned-property-is-written-only-by-the-backend
 */
final class SystemOwnedProperties {

	/**
	 * The schema keyword.
	 */
	public const KEYWORD = 'x-openregister-system-owned';

	/**
	 * The names of the schema's system-owned properties.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-system-owned-property-is-written-only-by-the-backend
	 */
	public function of(Schema $schema): array {
		$names = [];
		foreach ($schema->getProperties() as $name => $property) {
			if (is_array($property) === true && ($property[self::KEYWORD] ?? null) === true) {
				$names[] = (string) $name;
			}
		}

		return $names;
	}//end of()

	/**
	 * The violations of an API client's write.
	 *
	 * @param Schema                    $schema  The schema.
	 * @param array<string, mixed>      $payload What the client sent.
	 * @param array<string, mixed>|null $stored  The stored object on an update; null on a create.
	 *
	 * @return list<array{property: string, rule: string, message: string}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-system-owned-property-is-written-only-by-the-backend
	 */
	public function violations(Schema $schema, array $payload, array|null $stored): array {
		$violations = [];
		foreach ($this->of(schema: $schema) as $name) {
			if (array_key_exists($name, $payload) === false) {
				continue;
			}

			if (self::changes(sent: $payload[$name], before: self::before(stored: $stored, name: $name)) === true) {
				$violations[] = self::violation(name: $name);
			}
		}

		return $violations;
	}//end violations()

	/**
	 * The refusal of a client write to one system-owned property.
	 *
	 * @param string $name The property.
	 *
	 * @return array{property: string, rule: string, message: string}
	 */
	private static function violation(string $name): array {
		return [
			'property' => $name,
			'rule'     => WriteRuleRefusedException::RULE_SYSTEM_OWNED,
			'message'  => "'$name' is system-owned: only the backend writes it, so a client cannot set or change it.",
		];
	}//end violation()

	/**
	 * Whether a sent value sets (on a create) or changes (on an update) the property.
	 *
	 * @param mixed       $sent   The value the client sent.
	 * @param list<mixed> $before Empty on a create; on an update, the one stored value.
	 *
	 * @return bool
	 */
	private static function changes(mixed $sent, array $before): bool {
		if ($before === []) {
			return $sent !== null;
		}

		return $sent != $before[0];
	}//end changes()

	/**
	 * The property's value before the write: empty on a create, else the one stored value.
	 *
	 * @param array<string, mixed>|null $stored The stored object on an update; null on a create.
	 * @param string                    $name   The property.
	 *
	 * @return list<mixed>
	 */
	private static function before(array|null $stored, string $name): array {
		if ($stored === null) {
			return [];
		}

		return [$stored[$name] ?? null];
	}//end before()
}//end class
