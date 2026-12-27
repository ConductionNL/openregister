<?php

/**
 * The object sharing endpoint as a port: resolve the route's object, run an operation, answer its refusal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-star-an-object-without-changing-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use Closure;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Lets a controller outside Core resolve an object and run an operation on it
 * with the same 404 and refusal answers as the Core sharing controllers.
 */
interface ObjectSharingEndpointInterface {

	/**
	 * Resolve the target object, or the 404 to answer.
	 *
	 * @param ObjectRef $ref The register, schema and object uuid the route names.
	 *
	 * @return ObjectEntity|JSONResponse The object, or the response to return.
	 */
	public function resolve(ObjectRef $ref): ObjectEntity|JSONResponse;

	/**
	 * Run an operation and return its result, or the refusal as a response.
	 *
	 * @param Closure $operation The operation; it never returns a JSONResponse itself.
	 * @param string  $context   Short label for the log line.
	 *
	 * @return mixed The operation's result, or the JSONResponse to return.
	 */
	public function run(Closure $operation, string $context): mixed;
}//end interface
