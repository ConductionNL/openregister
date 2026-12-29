<?php

/**
 * Checks that the acting user of a write-file step may change the target object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCP\IL10N;
use OCP\IUser;
use RuntimeException;
use Throwable;

/**
 * Checks that the acting user of a write-file step may change the target object.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class WriteFileRights {
	/**
	 * Constructor.
	 *
	 * @param ObjectUpdateRightsInterface $rights Answers whether a user may update an object.
	 * @param IL10N                       $l10n   Translates the refusal.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly ObjectUpdateRightsInterface $rights,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Refuse when the acting user may not change the object.
	 *
	 * @param string $uuid  The object's uuid.
	 * @param IUser  $actor The acting user.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the user may not change the object.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
	 */
	public function assertMayWrite(string $uuid, IUser $actor): void {
		if ($this->mayUpdate(uuid: $uuid, actor: $actor) === false) {
			throw new RuntimeException($this->l10n->t('This flow run may not change object %s, so it cannot write a file on it.', [$uuid]));
		}
	}//end assertMayWrite()

	/**
	 * Whether the acting user may change the object; a failing rights check counts as no right.
	 *
	 * @param string $uuid  The object's uuid.
	 * @param IUser  $actor The acting user.
	 *
	 * @return bool
	 */
	private function mayUpdate(string $uuid, IUser $actor): bool {
		try {
			return $this->rights->mayUpdateObject(uuid: $uuid, userId: $actor->getUID()) !== false;
		} catch (Throwable $e) {
			return false;
		}
	}//end mayUpdate()
}//end class
