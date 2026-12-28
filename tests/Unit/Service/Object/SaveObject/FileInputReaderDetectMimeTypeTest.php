<?php

/**
 * Direct tests for FileInputReader::detectMimeType: the MIME type sniffed from content.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\SaveObject\FileInputReader;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyLog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\FileInputReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\FilePropertyLog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\FileInputReader::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FileInputReaderDetectMimeTypeTest extends TestCase {

	/**
	 * The type comes from the content itself, not from any name.
	 *
	 * @return void
	 */
	public function testTheTypeIsSniffedFromTheContent(): void {
		$reader = new FileInputReader(new FilePropertyLog(new NullLogger()));
		$png    = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

		$this->assertSame('image/png', $reader->detectMimeType($png));
		$this->assertSame('application/pdf', $reader->detectMimeType("%PDF-1.4\n%\xE2\xE3\xCF\xD3\n1 0 obj\n<<>>\nendobj\n"));
		$this->assertSame('text/plain', $reader->detectMimeType('Gewoon een notitie over de aanvraag.'));
	}//end testTheTypeIsSniffedFromTheContent()

	/**
	 * Empty content is reported as empty, never as a guessed type.
	 *
	 * @return void
	 */
	public function testEmptyContentIsReportedAsEmpty(): void {
		$reader = new FileInputReader(new FilePropertyLog(new NullLogger()));

		$this->assertSame('application/x-empty', $reader->detectMimeType(''));
	}//end testEmptyContentIsReportedAsEmpty()
}//end class
