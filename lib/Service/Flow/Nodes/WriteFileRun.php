<?php

/**
 * Runs a write-file step: plan every item, then write as the acting user.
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

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use RuntimeException;

/**
 * Runs a write-file step: plan every item, then write as the acting user.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
class WriteFileRun {

	/**
	 * Plans the writes.
	 *
	 * @var WriteFilePlanner
	 */
	private readonly WriteFilePlanner $planner;

	/**
	 * Does the writes.
	 *
	 * @var WriteFileWriter
	 */
	private readonly WriteFileWriter $writer;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface        $objects      Runs as the acting user.
	 * @param IUserManager                     $userManager  Resolves the acting user.
	 * @param IL10N                            $l10n         Localiser for the refusals.
	 * @param ObjectUpdateRightsInterface      $rights       Whether the acting user may change the object.
	 * @param ObjectFileWriterInterface        $files        Writes the file.
	 * @param UploadMalwareCheckInterface|null $malwareCheck Scans the bytes before the write.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly IUserManager $userManager,
		private readonly IL10N $l10n,
		ObjectUpdateRightsInterface $rights,
		ObjectFileWriterInterface $files,
		?UploadMalwareCheckInterface $malwareCheck=null,
	) {
		$this->planner = new WriteFilePlanner(l10n: $l10n);
		$this->writer  = new WriteFileWriter(objects: $objects, rights: $rights, files: $files, l10n: $l10n, malwareCheck: $malwareCheck);
	}//end __construct()

	/**
	 * Refuse a config that could never write.
	 *
	 * @param array<string, mixed> $config The node config.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the file name is missing or the encoding unknown.
	 */
	public function validateConfig(array $config): void {
		if (trim((string)($config['fileName'] ?? '')) === '') {
			throw new InvalidArgumentException('A write-file step needs a "fileName".');
		}

		$encoding = ($config['encoding'] ?? 'text');
		if ($encoding !== '' && in_array($encoding, ['text', 'base64'], true) === false) {
			throw new InvalidArgumentException('A write-file step\'s "encoding" must be "text" or "base64".');
		}
	}//end validateConfig()

	/**
	 * Write one file per item.
	 *
	 * @param FlowNodeCall $call The items, config and run context.
	 *
	 * @return array<int, array<string, mixed>> The items, each with `writtenFile`.
	 *
	 * @throws RuntimeException When any write cannot be done.
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		if ($items === []) {
			return $items;
		}

		$writes = $this->planner->planAll(items: $items, config: $call->config);
		$actor  = $this->actingUser(context: $call->context);

		return $this->objects->runAs($actor, fn (): array => $this->writer->writeAll(items: $items, writes: $writes, actor: $actor));
	}//end execute()

	/**
	 * The user the run acts as.
	 *
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return IUser
	 *
	 * @throws RuntimeException When the run acts as nobody, or as a disabled or unknown account.
	 */
	private function actingUser(array $context): IUser {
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
