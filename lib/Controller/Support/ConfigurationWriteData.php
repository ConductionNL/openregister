<?php

/**
 * OpenRegister ConfigurationWriteData
 *
 * The data a configuration is created or updated from, shaped from the request parameters.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Symfony\Component\Uid\Uuid;

/**
 * Strips internal and immutable keys, adds a UUID on create, and keeps isLocal
 * consistent with the sourceType, for ConfigurationsController's create and update.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ConfigurationWriteData {

	/**
	 * Source types whose configurations are local (isLocal = true).
	 *
	 * @var string[]
	 */
	private const LOCAL_SOURCE_TYPES = ['local', 'manual'];

	/**
	 * Source types whose configurations are external (isLocal = false).
	 *
	 * @var string[]
	 */
	private const REMOTE_SOURCE_TYPES = ['github', 'gitlab', 'url'];

	/**
	 * The data a new configuration is created from: the request parameters
	 * without internal keys, with a UUID, a sourceType and a matching isLocal.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4() is a standard utility pattern
	 *
	 * @return array<string, mixed> The configuration data.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function forCreate(array $params): array {
		$data = $this->withoutInternalParams(params: $params);

		// Ensure we have a UUID.
		if (isset($data['uuid']) === false) {
			$data['uuid'] = Uuid::v4();
		}

		// Set default values for new local configurations.
		// If sourceType is not provided, assume it's a local configuration.
		if ($this->hasNoSourceType(data: $data) === true) {
			$data['sourceType'] = 'local';
		}

		return $this->withNewIsLocal(data: $data);
	}//end forCreate()

	/**
	 * Whether the configuration data carries no usable sourceType.
	 *
	 * @param array<string, mixed> $data The configuration data.
	 *
	 * @return bool True when sourceType is missing, null or empty.
	 */
	private function hasNoSourceType(array $data): bool {
		return isset($data['sourceType']) === false || $data['sourceType'] === '';
	}//end hasNoSourceType()

	/**
	 * Set isLocal on new configuration data from its sourceType (enforce consistency).
	 *
	 * Local configurations: sourceType === 'local' or 'manual' → isLocal = true.
	 * External configurations: sourceType === 'github', 'gitlab', or 'url' → isLocal = false.
	 * Fallback: if sourceType is something else and isLocal not set, default to true.
	 *
	 * @param array<string, mixed> $data The configuration data.
	 *
	 * @return array<string, mixed> The data with isLocal set.
	 */
	private function withNewIsLocal(array $data): array {
		$isLocal = $this->isLocalForSourceType(sourceType: $data['sourceType']);
		if ($isLocal !== null) {
			$data['isLocal'] = $isLocal;
		} elseif (isset($data['isLocal']) === false) {
			$data['isLocal'] = true;
		}

		return $data;
	}//end withNewIsLocal()

	/**
	 * Whether a sourceType is a local one, a remote one, or neither.
	 *
	 * @param mixed $sourceType The sourceType value.
	 *
	 * @return bool|null True for a local source, false for a remote one, null otherwise.
	 */
	private function isLocalForSourceType(mixed $sourceType): ?bool {
		if (in_array($sourceType, self::LOCAL_SOURCE_TYPES, true) === true) {
			return true;
		}

		if (in_array($sourceType, self::REMOTE_SOURCE_TYPES, true) === true) {
			return false;
		}

		return null;
	}//end isLocalForSourceType()

	/**
	 * The request parameters without internal (`_`-prefixed) keys and the data attribute.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The remaining parameters.
	 */
	private function withoutInternalParams(array $params): array {
		foreach (array_keys($params) as $key) {
			if (str_starts_with($key, '_') === true || $key === 'data') {
				unset($params[$key]);
			}
		}

		return $params;
	}//end withoutInternalParams()

	/**
	 * The data a configuration is updated with: the request parameters without
	 * internal keys and immutable fields, with isLocal matching a known sourceType.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The configuration data.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function forUpdate(array $params): array {
		$data = $this->withoutInternalParams(params: $params);

		// Remove immutable fields to prevent tampering.
		unset($data['id']);
		unset($data['organisation']);
		unset($data['owner']);
		unset($data['created']);

		// Enforce consistency between sourceType and isLocal.
		if (($data['sourceType'] ?? null) !== null) {
			$isLocal = $this->isLocalForSourceType(sourceType: $data['sourceType']);
			if ($isLocal !== null) {
				$data['isLocal'] = $isLocal;
			}
		}

		return $data;
	}//end forUpdate()
}//end class
