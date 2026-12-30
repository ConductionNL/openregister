<?php

/**
 * WordDocumentReplacementTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use Exception;
use OCA\OpenRegister\Files\Service\File\DocumentReplacement;
use OCA\OpenRegister\Files\Service\File\WordDocumentReplacement;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests how a Word document's words are replaced and how a failure is reported.
 */
class WordDocumentReplacementTest extends TestCase {

	/**
	 * A source that cannot be opened is logged and rethrown as a Word replacement failure, nothing written.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedAndWrappedInTheWordReplacementException(): void {
		$node = $this->createMock(originalClassName: File::class);
		$node->method('fopen')->willReturn(false);
		$node->expects($this->never())->method('getParent');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains(string: 'Failed to replace words in Word document'));
		$cleared = 0;
		$words   = new WordDocumentReplacement(
			removeExistingOutput: function () use (&$cleared): void {
				$cleared++;
			},
			logger: $logger
		);

		try {
			$words->replace(job: new DocumentReplacement(node: $node, replacements: ['Jan' => 'X'], outputName: 'a_anonymized.docx'));
			$this->fail(message: 'A source that cannot be opened must fail.');
		} catch (Exception $e) {
			$this->assertSame(expected: 'Failed to replace words in Word document: Failed to open the document for processing', actual: $e->getMessage());
			$this->assertNotNull(actual: $e->getPrevious());
			$this->assertSame(expected: 0, actual: $cleared);
		}
	}//end testAFailureIsLoggedAndWrappedInTheWordReplacementException()

}//end class
