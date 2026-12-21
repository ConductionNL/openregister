<?php

/**
 * OpenRegister schema migration params
 *
 * The query and body parameters the schema migration endpoints read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCP\IRequest;

/**
 * The schema migration endpoints' request parameters.
 */
final class SchemaMigrationParams {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The proposed definition a revalidation runs against, or null for the current one.
	 *
	 * @return array<string, mixed>|null The proposed definition.
	 */
	public function proposedDefinition(): ?array {
		$proposed = $this->request->getParam('proposedDefinition');
		if (is_array($proposed) === false) {
			return null;
		}

		return $proposed;
	}//end proposedDefinition()

	/**
	 * How many objects a migration preview samples.
	 *
	 * @return int The sample size.
	 */
	public function sampleSize(): int {
		return (int)($this->request->getParam('sample') ?? SchemaMigrationServiceInterface::DEFAULT_PREVIEW_SAMPLE);
	}//end sampleSize()

	/**
	 * The options a migration run is started with; none when the caller sent no array.
	 *
	 * @return array<string, mixed> The options.
	 */
	public function migrationOptions(): array {
		$options = $this->request->getParam('options');
		if (is_array($options) === false) {
			return [];
		}

		return $options;
	}//end migrationOptions()

	/**
	 * Read an optional integer query parameter.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return int|null The value, or null when absent.
	 */
	public function intParam(string $name): ?int {
		$value = $this->request->getParam($name);
		if ($value === null || is_numeric($value) === false) {
			return null;
		}

		return (int)$value;
	}//end intParam()
}//end class
