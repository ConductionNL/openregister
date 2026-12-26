<?php

/**
 * How many existing objects break an identity a schema update declares.
 *
 * A schema that gains an identity over data that already breaks it answers 409
 * on the affected keys. The save is not refused for it (the data is the
 * maintainer's to fix), but it warns with the count, so the maintainer learns
 * of the duplicates when declaring the identity rather than from a failing
 * lookup later.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-composite-identity/tasks.md#task-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * Counts the existing objects that break a newly declared identity.
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-composite-identity/tasks.md#task-1.2
 */
class IdentityBreachCounter {

	/**
	 * The most objects read to count breaches; a larger schema reports "at least".
	 *
	 * @var int
	 */
	public const SCAN_CAP = 10000;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Reads the schema's existing objects.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The warning for an identity the update declares and existing objects break, or null.
	 *
	 * Only a newly declared identity, or one over other properties than
	 * before, is counted: an unchanged identity was already enforced on every
	 * write. Every object of the schema counts, whoever may read it, because a
	 * duplicate the maintainer cannot see still breaks the key.
	 *
	 * @param Schema     $schema                The schema as saved.
	 * @param array|null $priorConfig The schema's configuration before the update.
	 *
	 * @return array{identity: string, breaches: int, capped: bool, message: string}|null The warning, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-05-modelling-composite-identity/tasks.md#task-1.2
	 */
	public function warningFor(Schema $schema, array|null $priorConfig): array|null {
		$evaluator = new UniqueConstraintEvaluator();
		$identity  = $evaluator->identity(configuration: $schema->getConfiguration());
		if ($identity === null || self::isUnchanged(evaluator: $evaluator, identity: $identity, priorConfig: $priorConfig) === true) {
			return null;
		}

		$objects  = $this->objectsOf(schema: $schema);
		$breaches = self::breaches(evaluator: $evaluator, identity: $identity, objects: $objects);
		if ($breaches === 0) {
			return null;
		}

		return self::warning(name: $identity['name'], breaches: $breaches, capped: count($objects) >= self::SCAN_CAP);
	}//end warningFor()

	/**
	 * Whether the prior configuration declared an identity over the same properties.
	 *
	 * @param UniqueConstraintEvaluator                                      $evaluator   The evaluator.
	 * @param array{name:string,properties:array<int,string>,action:string} $identity    The declared identity.
	 * @param array|null                                                     $priorConfig The configuration before the update.
	 *
	 * @return bool True when the identity was already enforced.
	 */
	private static function isUnchanged(UniqueConstraintEvaluator $evaluator, array $identity, ?array $priorConfig): bool {
		$before = $evaluator->identity(configuration: $priorConfig);
		return $before !== null && $before['properties'] === $identity['properties'];
	}//end isUnchanged()

	/**
	 * Up to SCAN_CAP objects of the schema, whoever may read them.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<int|string, mixed> The objects.
	 */
	private function objectsOf(Schema $schema): array {
		return $this->objectService->findAll(
			config: ['filters' => ['schema' => $schema->getId()], 'limit' => self::SCAN_CAP],
			_rbac: false,
			_multitenancy: false
		);
	}//end objectsOf()

	/**
	 * The warning for a number of breaches under one identity.
	 *
	 * @param string $name     The identity name.
	 * @param int    $breaches The number of breaches.
	 * @param bool   $capped   Whether the scan stopped at SCAN_CAP.
	 *
	 * @return array{identity: string, breaches: int, capped: bool, message: string} The warning.
	 */
	private static function warning(string $name, int $breaches, bool $capped): array {
		return [
			'identity' => $name,
			'breaches' => $breaches,
			'capped' => $capped,
			'message' => self::message(name: $name, breaches: $breaches, capped: $capped),
		];
	}//end warning()

	/**
	 * The maintainer-facing message of a warning; a capped scan says "At least".
	 *
	 * @param string $name     The identity name.
	 * @param int    $breaches The number of breaches.
	 * @param bool   $capped   Whether the scan stopped at SCAN_CAP.
	 *
	 * @return string The message.
	 */
	private static function message(string $name, int $breaches, bool $capped): string {
		$prefix = '';
		if ($capped === true) {
			$prefix = 'At least ';
		}

		return sprintf(
			'%s%d existing object(s) share a key under the identity "%s". A lookup by such a key answers 409 until the duplicates are made unique.',
			$prefix,
			$breaches,
			$name
		);
	}//end message()

	/**
	 * The objects beyond the first per key: two objects with one key are one breach.
	 *
	 * An object without every identity value has no key and breaks nothing.
	 *
	 * @param UniqueConstraintEvaluator                                      $evaluator The evaluator.
	 * @param array{name:string,properties:array<int,string>,action:string} $identity  The identity.
	 * @param array<int|string, mixed>                                        $objects   The schema's objects, rendered or as entities.
	 *
	 * @return int The number of breaches.
	 */
	private static function breaches(UniqueConstraintEvaluator $evaluator, array $identity, array $objects): int {
		$seen     = [];
		$breaches = 0;
		foreach ($objects as $object) {
			$key = $evaluator->keyOf(identity: $identity, object: self::dataOf(object: $object));
			if ($key === null) {
				continue;
			}

			$breaches  += (int)isset($seen[$key]);
			$seen[$key] = true;
		}

		return $breaches;
	}//end breaches()

	/**
	 * An object's data, from a rendered array or an entity.
	 *
	 * @param mixed $object The object.
	 *
	 * @return array<string, mixed>
	 */
	private static function dataOf(mixed $object): array {
		if (is_object($object) === true && method_exists($object, 'getObject') === true) {
			return (array)$object->getObject();
		}

		if (is_array($object) === true) {
			return $object;
		}

		return [];
	}//end dataOf()
}//end class
