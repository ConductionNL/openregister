<?php

/**
 * The Registers page's own list read, carried as initial state on its render.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/frontend-app-bootstrap/spec.md#requirement-a-list-page-renders-from-the-list-its-page-carries
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Controller\RegistersController;
use OCA\OpenRegister\Kernel\Contracts\RegisterListBootReadInterface;
use OCP\AppFramework\Services\IInitialState;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Puts what GET /api/registers?_extend[]=schemas&_extend[]=@self.stats answers
 * the signed-in user into the Registers page as `registers_list`, so the
 * register store's first list read takes it and the cards render in the app's
 * mount instead of after the read answers behind the page's boot work.
 *
 * The answer is built by RegistersController::listAnswer, the method the list
 * endpoint itself answers with, so both carry the same registers. The
 * controller is resolved only when a Registers page renders, never on other
 * pages. A guest gets nothing, and a read that fails is left out: the page then
 * reads the endpoint as before.
 *
 * @spec openspec/specs/frontend-app-bootstrap/spec.md#requirement-a-list-page-renders-from-the-list-its-page-carries
 */
class RegisterListBootRead implements RegisterListBootReadInterface {
	/**
	 * The initial-state key the register store reads.
	 */
	public const STATE_KEY = 'registers_list';

	/**
	 * The `_extend` the register store's list read sends.
	 */
	public const EXTEND = ['schemas', '@self.stats'];

	/**
	 * Constructor.
	 *
	 * @param IInitialState        $initialState The page's initial state.
	 * @param IUserSession         $userSession  The current session.
	 * @param ContainerInterface   $container    Resolves the registers controller when the page renders.
	 * @param LoggerInterface|null $logger       Where a failed read is logged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/frontend-app-bootstrap/spec.md#requirement-a-list-page-renders-from-the-list-its-page-carries
	 */
	public function __construct(
		private readonly IInitialState $initialState,
		private readonly IUserSession $userSession,
		private readonly ContainerInterface $container,
		private readonly ?LoggerInterface $logger=null,
	) {
	}//end __construct()

	/**
	 * Provide the register list for the signed-in user. Nothing for a guest.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/frontend-app-bootstrap/spec.md#requirement-a-list-page-renders-from-the-list-its-page-carries
	 */
	public function provide(): void {
		if ($this->userSession->getUser() === null) {
			return;
		}

		try {
			$controller = $this->container->get(RegistersController::class);
			$answer = $controller->listAnswer(params: ['_extend' => self::EXTEND]);
			$this->initialState->provideInitialState(self::STATE_KEY, $answer);
		} catch (Throwable $e) {
			$this->logger?->warning(
				message: '[RegisterListBootRead] register list left out of the page; the page reads it itself',
				context: ['exception' => $e->getMessage()]
			);
		}
	}//end provide()
}//end class
