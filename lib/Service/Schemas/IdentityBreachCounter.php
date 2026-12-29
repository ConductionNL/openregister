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
	 * Reads the declared identity and an object's key under it; stateless.
	 *
	 * @var UniqueConstraintEvaluator
	 */
	private readonly UniqueConstraintEvaluator $evaluator;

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
		$this->evaluator = new UniqueConstraintEvaluator();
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
		$identity = $this->evaluator->identity(configuration: $schema->getConfiguration());
		if ($identity === null || $this->isUnchanged(identity: $identity, priorConfig: $priorConfig) === true) {
			return null;
		}

		$objects  = $this->objectsOf(schema: $schema);
		$breaches = $this->breaches(identity: $identity, objects: $objects);
		if ($breaches === 0) {
			return null;
		}

		return self::withMessage(
			warning: ['identity' => $identity['name'], 'breaches' => $breaches, 'capped' => count($objects) >= self::SCAN_CAP]
		);
	}//end warningFor()

	/**
	 * Whether the prior configuration declared an identity over the same properties.
	 *
	 * @param array{name:string,properties:array<int,string>,action:string} $identity    The declared identity.
	 * @param array|null                                                     $priorConfig The configuration before the update.
	 *
	 * @return bool True when the identity was already enforced.
	 */
	private function isUnchanged(array $identity, ?array $priorConfig): bool {
		$before = $this->evaluator->identity(configuration: $priorConfig);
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
	 * The warning with its message.
	 *
	 * @param array{identity: string, breaches: int, capped: bool} $warning The identity name, the number of breaches,
	 *                                                                and whether the scan stopped at SCAN_CAP.
	 *
	 * @return array{identity: string, breaches: int, capped: bool, message: string} The warning.
	 */
	private static function withMessage(array $warning): array {
		return $warning + ['message' => self::message(warning: $warning)];
	}//end withMessage()

	/**
	 * The maintainer-facing message of a warning; a capped scan says "At least".
	 *
	 * @param array{identity: string, breaches: int, capped: bool} $warning The identity name, the number of breaches,
	 *                                                                and whether the scan stopped at SCAN_CAP.
	 *
	 * @return string The message.
	 */
	private static function message(array $warning): string {
		$prefix = '';
		if ($warning['capped'] === true) {
			$prefix = 'At least ';
		}

		return sprintf(
			'%s%d existing object(s) share a key under the identity "%s". A lookup by such a key answers 409 until the duplicates are made unique.',
			$prefix,
			$warning['breaches'],
			$warning['identity']
		);
	}//end message()

	/**
	 * The objects beyond the first per key: two objects with one key are one breach.
	 *
	 * An object without every identity value has no key and breaks nothing.
	 *
	 * @param array{name:string,properties:array<int,string>,action:string} $identity The identity.
	 * @param array<int|string, mixed>                                        $objects  The schema's objects, rendered or as entities.
	 *
	 * @return int The number of breaches.
	 */
	private function breaches(array $identity, array $objects): int {
		$seen     = [];
		$breaches = 0;
		foreach ($objects as $object) {
			$key = $this->evaluator->keyOf(identity: $identity, object: self::dataOf(object: $object));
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
