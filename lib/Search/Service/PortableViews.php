<?php

/**
 * PortableViews: Search's answer to PortableViewsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Kernel\Contracts\Search\PortableViewsInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;

/**
 * Reads a view row into its portable fields and stores exported fields as a private view.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
final class PortableViews implements PortableViewsInterface {

	/**
	 * Constructor.
	 *
	 * @param ViewMapperInterface $views Stores a restored view.
	 */
	public function __construct(
		private readonly ViewMapperInterface $views,
	) {

	}//end __construct()

	/**
	 * The fields of a stored view row that leave with the user.
	 *
	 * @param array<string, mixed> $row A row of the views table.
	 *
	 * @return array{name: string, description: string|null, isDefault: bool, query: array<mixed>, presentation: array<mixed>|null}
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	#[\Override]
	public function fields(array $row): array {
		$view = (new View())->withRow(row: $row);
		return [
			'name' => (string)$view->getName(),
			'description' => $view->getDescription(),
			'isDefault' => $view->getIsDefault() === true,
			'query' => ($view->getQuery() ?? []),
			'presentation' => $view->getPresentation(),
		];
	}//end fields()

	/**
	 * Store the fields of an exported view as a view only its owner sees.
	 *
	 * @param array<string, mixed> $fields The view's name, description, isDefault, query and presentation.
	 * @param string               $owner  The user the view belongs to on this instance.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	#[\Override]
	public function restorePrivate(array $fields, string $owner): void {
		$view = new View();
		$view->setName((string)($fields['name'] ?? ''));
		$view->setDescription(self::stringOrNull(value: ($fields['description'] ?? null)));
		$view->setOwner($owner);
		$view->setIsPublic(false);
		$view->setIsDefault(($fields['isDefault'] ?? false) === true);
		$view->setQuery(self::arrayOrNull(value: ($fields['query'] ?? null)) ?? []);
		$view->setPresentation(self::arrayOrNull(value: ($fields['presentation'] ?? null)));
		$this->views->insert($view);
	}//end restorePrivate()

	/**
	 * A string, or null for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function stringOrNull(mixed $value): ?string {
		if (is_string($value) === true) {
			return $value;
		}

		return null;
	}//end stringOrNull()

	/**
	 * An array, or null for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed>|null
	 */
	private static function arrayOrNull(mixed $value): ?array {
		if (is_array($value) === true) {
			return $value;
		}

		return null;
	}//end arrayOrNull()
}//end class
