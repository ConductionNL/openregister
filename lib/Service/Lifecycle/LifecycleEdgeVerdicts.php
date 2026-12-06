<?php

/**
 * OpenRegister lifecycle edge verdicts.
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
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Marks the edges-mode moves whose guard refuses the reader as blocked, with the guard's message.
 *
 * In provider mode the app published each move with `blocked` and the reason
 * itself. In edges mode OpenRegister lists the edges, so it asks each edge's
 * `requires` guard the question the save path will ask, and a list reader
 * sees a refused move disabled with its reason before the click. A guard that
 * cannot be resolved or throws leaves the move as listed: the save path still
 * refuses it, and the list never hides a move on a broken guard.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class LifecycleEdgeVerdicts {
	/**
	 * Constructor.
	 *
	 * @param LifecycleGuardRegistryInterface $guards Resolves a `requires` tag to its guard.
	 * @param LoggerInterface                 $logger Logs a guard that could not be asked.
	 */
	public function __construct(
		private readonly LifecycleGuardRegistryInterface $guards,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The listed moves, each one its guard refuses marked `blocked` with the guard's message as `description`.
	 *
	 * @param list<array<string, mixed>> $available The moves as listed.
	 * @param array<string, mixed>       $object    The object payload at its current state.
	 * @param string                     $userId    The reader, '' when no user is signed in.
	 *
	 * @return list<array<string, mixed>> The moves, refused ones blocked.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function mark(array $available, array $object, string $userId): array {
		$marked = [];
		foreach ($available as $item) {
			$marked[] = $this->markOne(item: $item, object: $object, userId: $userId);
		}

		return $marked;
	}//end mark()

	/**
	 * One move, blocked when its guard refuses the reader.
	 *
	 * @param array<string, mixed> $item   The move as listed.
	 * @param array<string, mixed> $object The object payload.
	 * @param string               $userId The reader.
	 *
	 * @return array<string, mixed>
	 */
	private function markOne(array $item, array $object, string $userId): array {
		$requires = trim((string)($item['requires'] ?? ''));
		if ($requires === '') {
			return $item;
		}

		try {
			$result = $this->guards->resolve($requires)->check(
				object: $object,
				action: (string)($item['action'] ?? ''),
				userId: $userId
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[LifecycleEdgeVerdicts] Guard could not be asked for a listed move; the move stays as listed.',
				context: ['requires' => $requires, 'action' => $item['action'] ?? null, 'exception' => $e->getMessage()]
			);
			return $item;
		}

		if ($result->isAllowed() === true) {
			return $item;
		}

		$item['blocked'] = true;
		$message         = trim((string)$result->getMessage());
		if ($message !== '') {
			$item['description'] = $message;
		}

		return $item;
	}//end markOne()
}//end class
