<?php

/**
 * ChunkedUploadRefusalTest
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use Exception;
use OCA\OpenRegister\Controller\ChunkedUploadController;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\ObjectFileAccessDeniedException;
use OCA\OpenRegister\Files\Controller\Support\FileActionRefusal;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * How a refused upload is answered: each refusal with its own status, any other failure not at all.
 */
final class ChunkedUploadRefusalTest extends TestCase {

	/**
	 * Call one of the controller's private refusal mappers.
	 *
	 * @param string    $method The mapper.
	 * @param Exception $e      The failure.
	 *
	 * @return JSONResponse|null
	 */
	private static function refusal(string $method, Exception $e): ?JSONResponse {
		return (new ReflectionMethod(ChunkedUploadController::class, $method))->invoke(null, $e);
	}//end refusal()

	/**
	 * An unreadable object is 404, an unchangeable one 403, a signed-out caller 401.
	 *
	 * @return void
	 */
	public function testAccessRefusalsAnswerTheirOwnStatus(): void {
		$unreadable = self::refusal(method: 'accessRefusal', e: new ObjectFileAccessDeniedException(httpStatus: ObjectFileAccessDeniedException::NOT_READABLE));
		$unchangeable = self::refusal(method: 'accessRefusal', e: new ObjectFileAccessDeniedException(httpStatus: ObjectFileAccessDeniedException::NOT_CHANGEABLE));
		$signedOut = self::refusal(method: 'accessRefusal', e: new NotAuthorizedException('Sign in first'));

		$this->assertSame(404, $unreadable?->getStatus());
		$this->assertSame(['error' => 'Object not found'], $unreadable?->getData());
		$this->assertSame(403, $unchangeable?->getStatus());
		$this->assertSame(401, $signedOut?->getStatus());
		$this->assertSame(['error' => 'Sign in first'], $signedOut?->getData());
	}//end testAccessRefusalsAnswerTheirOwnStatus()

	/**
	 * A file action refusal answers its own code and message.
	 *
	 * @return void
	 */
	public function testAFileActionRefusalAnswersItsOwnCode(): void {
		$response = self::refusal(method: 'writeRefusal', e: new FileActionRefusal('Locked by a review', 423));

		$this->assertSame(423, $response?->getStatus());
		$this->assertSame(['error' => 'Locked by a review'], $response?->getData());
	}//end testAFileActionRefusalAnswersItsOwnCode()

	/**
	 * Any other failure is no refusal: neither mapper answers it, so the caller logs it and answers 400.
	 *
	 * @return void
	 */
	public function testAnyOtherFailureIsNoRefusal(): void {
		$this->assertNull(self::refusal(method: 'accessRefusal', e: new Exception('disk full')));
		$this->assertNull(self::refusal(method: 'writeRefusal', e: new Exception('disk full')));
	}//end testAnyOtherFailureIsNoRefusal()
}//end class
