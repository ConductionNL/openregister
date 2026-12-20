<?php

/**
 * ConfigurationExportHeader - the `info` and `x-openregister` blocks of an export
 *
 * Split out of ExportHandler: what an exported configuration, register or
 * array says about itself.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\Register;

/**
 * Builds the header of an OpenAPI export.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ConfigurationExportHeader {
	/**
	 * The `info` and `x-openregister` blocks of an export.
	 *
	 * Standard OAS properties (title, description, version) go in `info`.
	 * OpenRegister metadata goes in the `x-openregister` extension
	 * (https://swagger.io/docs/specification/v3_0/openapi-extensions/);
	 * instance-specific or automatically managed properties (autoUpdate,
	 * notificationGroups, owner, organisation, registers, schemas, objects,
	 * views, agents, sources, applications) are left out.
	 *
	 * @param array|Configuration|Register $input The export input.
	 *
	 * @return array{info: array<string, mixed>, x-openregister: mixed}
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function of(array|Configuration|Register $input): array {
		if ($input instanceof Configuration) {
			return $this->configurationHeader(configuration: $input);
		}

		if ($input instanceof Register) {
			return [
				'info' => $this->entityInfo(entity: $input),
				'x-openregister' => ['type' => 'register'],
			];
		}

		return $this->arrayHeader(input: $input);
	}//end of()

	/**
	 * The header of a configuration export: its OAS info and its OpenRegister metadata.
	 *
	 * @param Configuration $configuration The configuration.
	 *
	 * @return array{info: array<string, mixed>, x-openregister: array<string, mixed>}
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function configurationHeader(Configuration $configuration): array {
		return [
			'info' => $this->entityInfo(entity: $configuration),
			'x-openregister' => [
				'type' => $configuration->getType(),
				'app' => $configuration->getApp(),
				'sourceType' => $configuration->getSourceType(),
				'sourceUrl' => $configuration->getSourceUrl(),
				'openregister' => $configuration->getOpenregister(),
				'github' => $this->githubSource(configuration: $configuration),
			],
		];
	}//end configurationHeader()

	/**
	 * The GitHub location a configuration is kept at.
	 *
	 * @param Configuration $configuration The configuration.
	 *
	 * @return array{repo: mixed, branch: mixed, path: mixed}
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function githubSource(Configuration $configuration): array {
		return [
			'repo' => $configuration->getGithubRepo(),
			'branch' => $configuration->getGithubBranch(),
			'path' => $configuration->getGithubPath(),
		];
	}//end githubSource()

	/**
	 * The OAS `info` block of a configuration or register: title, description and version.
	 *
	 * @param Configuration|Register $entity The exported entity.
	 *
	 * @return array{title: mixed, description: mixed, version: mixed}
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function entityInfo(Configuration|Register $entity): array {
		return [
			'title' => $entity->getTitle(),
			'description' => $entity->getDescription(),
			'version' => $entity->getVersion(),
		];
	}//end entityInfo()

	/**
	 * The header of an array export, with defaults for what the array leaves out.
	 *
	 * @param array<string, mixed> $input The export input.
	 *
	 * @return array{info: array<string, mixed>, x-openregister: mixed}
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function arrayHeader(array $input): array {
		return [
			'info' => [
				'title' => $input['title'] ?? 'Default Title',
				'description' => $input['description'] ?? 'Default Description',
				'version' => $input['version'] ?? '1.0.0',
			],
			'x-openregister' => $input['x-openregister'] ?? $this->arrayExtension(input: $input),
		];
	}//end arrayHeader()

	/**
	 * The `x-openregister` block of an array export that declares none.
	 *
	 * @param array<string, mixed> $input The export input.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function arrayExtension(array $input): array {
		return [
			'title' => $input['title'] ?? null,
			'description' => $input['description'] ?? null,
			'type' => $input['type'] ?? null,
			'app' => $input['app'] ?? null,
			'version' => $input['version'] ?? '1.0.0',
		];
	}//end arrayExtension()
}//end class
