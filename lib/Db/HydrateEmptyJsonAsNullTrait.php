<?php

/**
 * OpenRegister HydrateEmptyJsonAsNullTrait
 *
 * Hydrates an entity from an array, storing an empty array in a json field as null.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * Hydrates the using entity from an array through its setters.
 *
 * An empty array given for a json field (see getJsonFields()) is stored as
 * null. Only keys in their exact spelling are hydrated (see HydrationKey).
 */
trait HydrateEmptyJsonAsNullTrait {

	/**
	 * Hydrate the entity with data from an array
	 *
	 * @param array<string, mixed> $object The data array to hydrate from
	 *
	 * @return static Returns $this for method chaining
	 *
	 * @spec exclude shared entity plumbing, not a capability of its own
	 */
	public function hydrate(array $object): static {
		$jsonFields = $this->getJsonFields();

		foreach ($object as $key => $value) {
			if (HydrationKey::admits(entity: $this, key: $key) === false) {
				continue;
			}

			if (in_array($key, $jsonFields, true) === true && $value === []) {
				$value = null;
			}

			$this->applyHydratedField(key: (string)$key, value: $value);
		}

		return $this;
	}//end hydrate()

	/**
	 * Set one admitted field through its setter, silently ignoring a value the setter refuses.
	 *
	 * Its name must not start with "set": HydrationKey admits any key whose set<Key> method exists,
	 * so a helper called setHydrated() would admit a body key `hydrated` and be called with one argument.
	 *
	 * @param string $key   The field name, already admitted.
	 * @param mixed  $value The value.
	 *
	 * @return void
	 */
	private function applyHydratedField(string $key, mixed $value): void {
		$method = 'set' . ucfirst($key);

		try {
			$this->$method($value);
		} catch (\Exception $exception) {
			// Silently ignore invalid properties.
		}
	}//end applyHydratedField()
}//end trait
