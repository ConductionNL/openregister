<?php

/**
 * OpenRegister LifecycleProviderMove
 *
 * Runs a lifecycle action through the app provider that owns it, and reads the
 * object back afterwards. Moved unchanged out of TransitionEngine.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\LifecycleProviderException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionProviderInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Runs a provider-owned action, reads the object back, and lists the actions a provider offers.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleProviderMove {
	/**
	 * Constructor.
	 *
	 * @param LifecycleActionProviderRegistry $registry      Resolves the provider for a tag.
	 * @param ObjectOperationsInterface       $objectService Reads the object back after the provider ran.
	 * @param IUserSession                    $userSession   The acting user handed to the provider.
	 * @param LoggerInterface                 $logger        Logs a provider failure.
	 */
	public function __construct(
		private readonly LifecycleActionProviderRegistry $registry,
		private readonly ObjectOperationsInterface $objectService,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Run the action through the provider registered for the tag.
	 *
	 * @param string            $tag     The provider tag.
	 * @param TransitionRequest $request The object, the action and its data.
	 *
	 * @return array<string, mixed> The provider's report.
	 *
	 * @throws RuntimeException When the provider refuses (passed through as is).
	 * @throws LifecycleProviderException When the provider fails in any other way.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function execute(string $tag, TransitionRequest $request): array {
		$provider = $this->registry->resolve(tag: $tag);

		try {
			return $this->runProvider(provider: $provider, request: $request);
		} catch (RuntimeException $e) {
			// THE APP SPEAKING, in the vocabulary the interface documents, so
			// nothing is wrapped and nothing is reclassified. An ordinary
			// RuntimeException is a refusal and reaches the caller as 422 with
			// the provider's own sentence; a LifecycleProviderException is a
			// declared breakage and reaches it as 502. Both are already the
			// type the controller maps, and rewriting either would turn "the
			// deadline has passed" into "the upstream is down" or the reverse.
			throw $e;
		} catch (Throwable $e) {
			// ANYTHING ELSE IS NOT A REFUSAL. A TypeError or an Error means
			// the provider failed in a way it never planned for, and reporting
			// that as 422 would tell a handler the move was considered and
			// declined when it was never considered at all.
			$this->logFailure(call: ['tag' => $tag, 'request' => $request], failure: $e);
			throw new LifecycleProviderException(
				message: sprintf('Lifecycle provider "%s" could not apply action "%s".', $tag, $request->action),
				code: 0,
				previous: $e
			);
		}//end try
	}//end execute()

	/**
	 * Read the object back after the provider ran, so the answer is what is stored.
	 *
	 * @param string            $tag     The provider tag.
	 * @param TransitionRequest $request The object, the action and its data.
	 *
	 * @return ObjectEntity The stored object.
	 *
	 * @throws LifecycleProviderException When the object cannot be read back.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function reRead(string $tag, TransitionRequest $request): ObjectEntity {
		$objectId = (string)$request->object->getUuid();

		// Re-read rather than trust the report: what the client is answered
		// with is the stored object, including whatever the provider's own
		// side effects stamped onto it.
		$saved = (new WriteCause())->asLookup(fn () => $this->objectService->find(
			id: $objectId,
			_rbac: ($request->asSystem === false),
			_multitenancy: ($request->asSystem === false)
		));
		if ($saved === null) {
			throw $this->unreadable(tag: $tag, request: $request);
		}

		return $saved;
	}//end reRead()

	/**
	 * The raw entries a provider offers on an object, for the engine to publish.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $tag    The provider tag.
	 *
	 * @return array<int|string, mixed> The provider's entries, unpublished.
	 *
	 * @throws LifecycleProviderException When the provider fails to list them.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function listActions(ObjectEntity $object, string $tag): array {
		$provider = $this->registry->resolve(tag: $tag);
		$userId = (string)($this->userSession->getUser()?->getUID() ?? '');

		try {
			return $provider->availableActions(
				object: $object->getObject(),
				userId: $userId
			);
		} catch (Throwable $e) {
			throw $this->listingFailure(call: ['tag' => $tag, 'object' => $object], failure: $e);
		}
	}//end listActions()

	/**
	 * Hand the action to the provider as the acting user.
	 *
	 * @param LifecycleActionProviderInterface $provider The provider.
	 * @param TransitionRequest                $request  The object, the action and its data.
	 *
	 * @return array<string, mixed> The provider's report.
	 */
	private function runProvider(LifecycleActionProviderInterface $provider, TransitionRequest $request): array {
		$actingUser = $this->userSession->getUser();

		return $provider->execute(
			object: $request->object->getObject(),
			userId: (string)($actingUser?->getUID() ?? ''),
			action: $request->action,
			data: $request->data
		);
	}//end runProvider()

	/**
	 * Log a provider failure that is not a refusal.
	 *
	 * @param array{tag: string, request: TransitionRequest} $call    The tag and the request.
	 * @param Throwable                                      $failure What went wrong.
	 *
	 * @return void
	 */
	private function logFailure(array $call, Throwable $failure): void {
		$this->logger->error(
			sprintf(
				'Lifecycle provider "%s" failed to apply action "%s" to object "%s": %s',
				$call['tag'],
				$call['request']->action,
				(string)$call['request']->object->getUuid(),
				$failure->getMessage()
			),
			['exception' => $failure]
		);
	}//end logFailure()

	/**
	 * Log and build the error for an object that cannot be read back.
	 *
	 * @param string            $tag     The provider tag.
	 * @param TransitionRequest $request The object, the action and its data.
	 *
	 * @return LifecycleProviderException The error to throw.
	 */
	private function unreadable(string $tag, TransitionRequest $request): LifecycleProviderException {
		$this->logger->error(
			sprintf(
				'Lifecycle provider "%s" applied action "%s" but object "%s" could not be re-read.',
				$tag,
				$request->action,
				(string)$request->object->getUuid()
			)
		);
		return new LifecycleProviderException(
			message: sprintf('Lifecycle provider "%s" applied action "%s" but the object could not be read back.', $tag, $request->action)
		);
	}//end unreadable()

	/**
	 * Log a provider that failed to list the actions it offers on an object, and wrap what it threw.
	 *
	 * @param array{tag: string, object: ObjectEntity} $call    The provider's tag and the object it was asked about.
	 * @param Throwable                                $failure What it threw.
	 *
	 * @return LifecycleProviderException The exception to throw, with the failure as its previous.
	 */
	private function listingFailure(array $call, Throwable $failure): LifecycleProviderException {
		$this->logger->error(
			sprintf(
				'Lifecycle provider "%s" failed to list actions for object "%s": %s',
				$call['tag'],
				(string)$call['object']->getUuid(),
				$failure->getMessage()
			),
			['exception' => $failure]
		);

		return new LifecycleProviderException(
			message: sprintf('Lifecycle provider "%s" could not list available actions.', $call['tag']),
			previous: $failure
		);
	}//end listingFailure()
}//end class
