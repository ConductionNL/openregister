<?php

/**
 * Hands a response or exception through OpenRegister's controller middlewares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use Exception;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * What Nextcloud's dispatcher does after an action, for an action the app runs itself.
 *
 * A request that answers several actions inside one HTTP request (a batch of
 * list reads) hands each action's exception and response through the app's
 * middlewares the way the dispatcher would, so each answer is shaped like the
 * answer of the action's own request.
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
interface ControllerMiddlewareReplayInterface {

	/**
	 * The response the middlewares make of an action's exception, or null when none answers it.
	 *
	 * The middlewares are asked in reverse registration order; the first that
	 * returns a response answers, one that throws hands its exception on.
	 *
	 * @param Controller $controller The action's controller.
	 * @param string     $methodName The action.
	 * @param Exception  $exception  What the action threw.
	 *
	 * @return Response|null The response, or null when the exception was not answered.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function afterException(Controller $controller, string $methodName, Exception $exception): ?Response;

	/**
	 * The response after every middleware's afterController(), in reverse registration order.
	 *
	 * @param Controller $controller The action's controller.
	 * @param string     $methodName The action.
	 * @param Response   $response   The action's response.
	 *
	 * @return Response The shaped response.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function afterController(Controller $controller, string $methodName, Response $response): Response;

	/**
	 * Why actions of this request cannot be answered inside it, or null.
	 *
	 * A middleware that reads the request itself to shape an answer (the
	 * portal subject header) would shape every inner action from the outer
	 * request; such a request sends its actions one by one.
	 *
	 * @param IRequest $request The outer request.
	 *
	 * @return string|null What keeps the actions out, or null.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function refusesInnerActions(IRequest $request): ?string;
}//end interface
