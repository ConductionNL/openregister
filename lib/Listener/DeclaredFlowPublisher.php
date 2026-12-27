<?php

/**
 * Publishes the versions of an imported declared flow.
 *
 * Never raises: a flow must not abort a schema import.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Service\Flow\FlowVersionServiceInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Publishes version 1 of a first import, and the next version of a changed shipped flow.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */
class DeclaredFlowPublisher {
	/**
	 * What a flow that could not be published is said to leave in place, by publish kind:
	 * the message up to the flow uuid, and the sentence after the error.
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const UNPUBLISHED = [
		'versionOne' => [
			'[SchemaFlowImport] Imported flow "',
			'. It exists as a draft and will not back a run until it is published.',
		],
		'shippedUpdate' => [
			'[SchemaFlowImport] The updated declaration of flow "',
			'. The previous version keeps serving.',
		],
	];

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface         $logger    Records what was published, and what could not be.
	 * @param ContainerInterface|null $container Resolves the version service; absent, nothing is published.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?ContainerInterface $container = null,
	) {

	}//end __construct()

	/**
	 * Publish a changed declaration as the flow's next version.
	 *
	 * Runs walk the PUBLISHED version, so an app upgrade that fixed a shipped
	 * flow but only rewrote its head changed nothing that ran. The rules for
	 * when an upgrade may publish live in
	 * {@see FlowVersionServiceInterface::publishShippedUpdate()}.
	 *
	 * Never raises, for the same reason as {@see self::publishVersionOne()}:
	 * a flow must not abort a schema import. A refusal leaves the published
	 * version serving and the shipped graph on the head.
	 *
	 * @param Flow $flow The updated flow.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shipped-flow-update-is-published/specs/flow-definition-versioning/spec.md#requirement-a-changed-shipped-flow-is-published-as-the-next-version
	 */
	public function publishShippedUpdate(Flow $flow): void {
		if ($this->container === null) {
			return;
		}

		try {
			$version = $this->container->get(FlowVersionServiceInterface::class)->publishShippedUpdate(flow: $flow);
			$this->logPublishedUpdate(flow: $flow, version: $version);
		} catch (Throwable $e) {
			$this->warnUnpublished(flow: $flow, wording: self::unpublishedWording(kind: 'shippedUpdate', error: $e));
		}

	}//end publishShippedUpdate()

	/**
	 * Say which version a shipped update was published as; nothing when it was not published.
	 *
	 * @param Flow $flow The updated flow.
	 * @param FlowVersion|null $version The published version, or null.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shipped-flow-update-is-published/specs/flow-definition-versioning/spec.md#requirement-a-changed-shipped-flow-is-published-as-the-next-version
	 */
	private function logPublishedUpdate(Flow $flow, ?FlowVersion $version): void {
		if ($version !== null) {
			$this->logger->info(
				message: '[SchemaFlowImport] Published the updated declaration of flow "' . $flow->getUuid()
					. '" as version ' . (string) $version->getVersion() . '.'
			);
		}
	}//end logPublishedUpdate()

	/**
	 * Warn that a flow could not be published, and what that leaves in place.
	 *
	 * @param Flow                       $flow    The flow.
	 * @param array{0: string, 1: string} $wording The message up to the flow uuid, and after it,
	 *                                            from {@see self::unpublishedWording()}.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	private function warnUnpublished(Flow $flow, array $wording): void {
		$this->logger->warning(
			message: $wording[0] . $flow->getUuid() . $wording[1],
			context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => $flow->getUuid()]
		);
	}//end warnUnpublished()

	/**
	 * The unpublished warning around the flow uuid: what precedes it, and the
	 * error plus what the failure leaves in place after it.
	 *
	 * @param string    $kind  A key of UNPUBLISHED.
	 * @param Throwable $error What went wrong.
	 *
	 * @return array{0: string, 1: string} The message up to the flow uuid, and after it.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	private static function unpublishedWording(string $kind, Throwable $error): array {
		[$prefix, $consequence] = self::UNPUBLISHED[$kind];
		return [$prefix, '" could not be published: ' . $error->getMessage() . $consequence];
	}//end unpublishedWording()

	/**
	 * Publish version 1 of a freshly imported flow.
	 *
	 * 🔴 A SHIPPED FLOW MUST NOT ARRIVE AS AN UNRUNNABLE DRAFT. Since
	 * versioning, `FlowRunService::queue()` refuses any flow with no published
	 * version. An app that declares a flow in `x-openregister-flows` is
	 * shipping a finished process, not a work in progress — leaving it a draft
	 * would mean adopting it (enabling it) still ran nothing, with no error to
	 * explain why.
	 *
	 * Published, but still DISABLED and unowned: publishing answers "which
	 * graph would run", adoption answers "may it run at all". They are separate
	 * questions and this changes only the first.
	 *
	 * Never raises. A failure here leaves the flow importable and unpublished,
	 * which an operator can fix by publishing it; throwing would abort a schema
	 * import over a flow.
	 *
	 * @param Flow $flow The freshly inserted flow.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function publishVersionOne(Flow $flow): void {
		if ($this->container === null) {
			return;
		}

		try {
			$this->container->get(FlowVersionServiceInterface::class)->publish(flow: $flow);
		} catch (Throwable $e) {
			$this->warnUnpublished(flow: $flow, wording: self::unpublishedWording(kind: 'versionOne', error: $e));
		}

	}//end publishVersionOne()
}//end class
