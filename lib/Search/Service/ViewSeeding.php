<?php

/**
 * ViewSeeding: writes a saved view from declared data under a chosen uuid.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Kernel\Contracts\Search\ViewSeedInterface;
use OCA\OpenRegister\Kernel\Contracts\ViewInterface;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use Throwable;

/**
 * Turns declared view fields into a view edit and writes it through the view service and store.
 *
 * Split out of the example-set view rows, which keep checking the declared
 * fields and choosing the account the write runs as.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */
final class ViewSeeding implements ViewSeedInterface {

	/**
	 * Constructor.
	 *
	 * @param ViewService         $service Creates and revises a view, validating its presentation and alert.
	 * @param ViewMapperInterface $mapper  The view store.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ViewService $service,
		private readonly ViewMapperInterface $mapper,
	) {
	}//end __construct()

	/**
	 * Create the view the data declares and store it under the uuid.
	 *
	 * @param string               $uuid The uuid the view is stored under.
	 * @param array<string, mixed> $data The declared view fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	#[\Override]
	public function seed(string $uuid, array $data): void {
		$view = $this->service->create(edit: $this->viewEdit(data: $data));
		$view->setUuid($uuid);
		$this->mapper->update($view);
	}//end seed()

	/**
	 * Revise the view under the uuid to what the data declares.
	 *
	 * @param string               $uuid The view's uuid.
	 * @param array<string, mixed> $data The declared view fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	#[\Override]
	public function reseed(string $uuid, array $data): void {
		$this->service->revise(id: $uuid, edit: $this->viewEdit(data: $data));
	}//end reseed()

	/**
	 * The view under the uuid, read without access or organisation checks.
	 *
	 * @param string $uuid The view's uuid.
	 *
	 * @return ViewInterface|null The stored view, or null when there is none.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	#[\Override]
	public function stored(string $uuid): ?ViewInterface {
		try {
			return $this->mapper->find(id: $uuid, _rbac: false, _multitenancy: false);
		} catch (Throwable) {
			return null;
		}
	}//end stored()

	/**
	 * Delete the view under the uuid.
	 *
	 * @param string $uuid The view's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	#[\Override]
	public function remove(string $uuid): void {
		$this->mapper->delete($this->mapper->find(id: $uuid, _rbac: false, _multitenancy: false));
	}//end remove()

	/**
	 * The view edit the declared fields describe.
	 *
	 * @param array<string, mixed> $data The declared view fields.
	 *
	 * @return ViewEdit The edit.
	 */
	private function viewEdit(array $data): ViewEdit {
		return new ViewEdit(
			definition: new ViewDefinition(
				name: (string) $data['name'],
				description: (string) ($data['description'] ?? ''),
				query: (array) ($data['query'] ?? []),
				presentation: $this->optional(data: $data, field: 'presentation')
			),
			audience: $this->audience(data: $data),
			alert: $this->optional(data: $data, field: 'alert')
		);
	}//end viewEdit()

	/**
	 * Who the declared view is for: its owner, whether it is public, and who it is shared with.
	 *
	 * A seeded view is never anyone's default.
	 *
	 * @param array<string, mixed> $data The declared view fields.
	 *
	 * @return ViewAudience The audience.
	 */
	private function audience(array $data): ViewAudience {
		return new ViewAudience(
			owner: (string) $data['owner'],
			isPublic: ($data['isPublic'] ?? false) === true,
			isDefault: false,
			sharedWith: $this->shares(declared: ($data['sharedWith'] ?? []))
		);
	}//end audience()

	/**
	 * An optional structured field of the view, or null when it is not declared.
	 *
	 * @param array<string, mixed> $data  The filled view fields.
	 * @param string               $field The field.
	 *
	 * @return array<mixed>|null
	 */
	private function optional(array $data, string $field): ?array {
		if (isset($data[$field]) === false) {
			return null;
		}

		return (array) $data[$field];
	}//end optional()

	/**
	 * The declared shares as the view stores them: `{user|group, mode}`.
	 *
	 * @param array<int, array<string, mixed>> $declared The checked shares.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function shares(array $declared): array {
		$out = [];
		foreach ($declared as $share) {
			$target = 'group';
			if (isset($share['user']) === true) {
				$target = 'user';
			}

			$out[]  = [$target => (string) $share[$target], 'mode' => (string) ($share['mode'] ?? 'read')];
		}

		return $out;
	}//end shares()
}//end class
