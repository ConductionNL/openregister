<?php

/**
 * The write step of the flow node `openregister.write-file`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Checks the acting user may change the object, scans the bytes as every upload
 * is scanned, writes the file onto the object and records the scan verdict on it.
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
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use RuntimeException;
use Throwable;

/**
 * Writes one planned file onto an object as the acting user.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class FlowFileWrite {

	/**
	 * Localiser.
	 *
	 * @var IL10N
	 */
	private readonly IL10N $l10n;

	/**
	 * Constructor.
	 *
	 * @param ObjectUpdateRightsInterface      $rights       Whether the acting user may change the object.
	 * @param FlowFileStore                    $store        Scans the bytes and writes the file.
	 * @param IUserManager                     $userManager  Resolves the acting user.
	 * @param FlowNodePresentation             $presentation Localiser.
	 */
	public function __construct(
		private readonly ObjectUpdateRightsInterface $rights,
		private readonly FlowFileStore $store,
		private readonly IUserManager $userManager,
		FlowNodePresentation $presentation,
	) {
		$this->l10n = $presentation->l10n;
	}//end __construct()

	/**
	 * Do the planned writes and report each file on its item.
	 *
	 * @param array<int, mixed>                                                               $items  The items.
	 * @param array<int|string, array{uuid: string, name: string, content: string, share: bool}> $writes The planned writes.
	 * @param IUser                                                                           $actor  The acting user.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function writeAll(array $items, array $writes, IUser $actor): array {
		foreach ($writes as $index => $write) {
			$json = (array)($items[$index][FlowItems::JSON] ?? []);
			$json[WriteFileNode::OUTPUT_KEY] = $this->write(write: $write, actor: $actor);
			$items[$index][FlowItems::JSON] = $json;
		}

		return $items;
	}//end writeAll()

	/**
	 * Write one file, after checking the acting user may change the object.
	 *
	 * @param array{uuid: string, name: string, content: string, share: bool} $write The planned write.
	 * @param IUser                                                           $actor The acting user.
	 *
	 * @return array{id: int, name: string}
	 *
	 * @throws RuntimeException When the object cannot be found or changed, or the write fails.
	 */
	public function write(array $write, IUser $actor): array {
		$this->assertMayWrite(uuid: $write['uuid'], actor: $actor);

		return $this->store->write(write: $write);
	}//end write()

	/**
	 * Refuse when the acting user may not change the object; a failing rights check counts as no right.
	 *
	 * @param string $uuid  The object's uuid.
	 * @param IUser  $actor The acting user.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the acting user may not change the object.
	 */
	private function assertMayWrite(string $uuid, IUser $actor): void {
		try {
			$mayWrite = $this->rights->mayUpdateObject(uuid: $uuid, userId: $actor->getUID());
		} catch (Throwable $e) {
			$mayWrite = false;
		}

		if ($mayWrite === false) {
			throw new RuntimeException($this->l10n->t('This flow run may not change object %s, so it cannot write a file on it.', [$uuid]));
		}
	}//end assertMayWrite()

	/**
	 * The user the run acts as.
	 *
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return IUser
	 *
	 * @throws RuntimeException When the run acts as nobody, or as a disabled or unknown account.
	 */
	public function actingUser(array $context): IUser {
		$uid = self::actingUid(context: $context);
		if ($uid === '') {
			throw new RuntimeException(
				$this->l10n->t('This flow run acts as nobody, so a write-file step cannot write anything. Set who the flow runs as.')
			);
		}

		$user = $this->userManager->get($uid);
		if ($user === null || $user->isEnabled() === false) {
			throw new RuntimeException($this->l10n->t('This flow run acts as "%s", which is not an enabled user account.', [$uid]));
		}

		return $user;
	}//end actingUser()

	/**
	 * The uid the run acts as: `runAs`, else `triggeredBy`.
	 *
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return string The uid, or '' when the run acts as nobody.
	 */
	private static function actingUid(array $context): string {
		foreach (['runAs', 'triggeredBy'] as $key) {
			$uid = trim((string)($context[$key] ?? ''));
			if ($uid !== '') {
				return $uid;
			}
		}

		return '';
	}//end actingUid()
}//end class
