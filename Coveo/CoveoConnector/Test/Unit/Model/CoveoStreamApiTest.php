<?php
/**
 * Unit tests for CoveoStreamApi
 * Tests API client without making real HTTP calls
 */
namespace Coveo\CoveoConnector\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Coveo\CoveoConnector\Model\CoveoStreamApi;
use Coveo\CoveoConnector\Api\Constants;
use Coveo\CoveoConnector\Helper\Email\EmailHelper;
use Coveo\CoveoConnector\Helper\Config\ConfigHelper;
use Coveo\CoveoConnector\Helper\Product\ProductCollectionHelper;
use Coveo\CoveoConnector\Logger\Logger as CoveoLogger;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Filesystem;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;

class CoveoStreamApiTest extends TestCase
{
    /**
     * @var CoveoStreamApi
     */
    private $streamApi;

    /**
     * @var EmailHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $emailHelperMock;

    /**
     * @var ConfigHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $configHelperMock;

    /**
     * @var ProductCollectionHelper|\PHPUnit\Framework\MockObject\MockObject
     */
    private $productCollectionHelperMock;

    /**
     * @var Curl|\PHPUnit\Framework\MockObject\MockObject
     */
    private $curlMock;

    /**
     * @var CoveoLogger|\PHPUnit\Framework\MockObject\MockObject
     */
    private $loggerMock;

    /**
     * @var Filesystem|\PHPUnit\Framework\MockObject\MockObject
     */
    private $filesystemMock;

    protected function setUp(): void
    {
        $this->emailHelperMock = $this->createMock(EmailHelper::class);
        $this->configHelperMock = $this->createMock(ConfigHelper::class);
        $this->productCollectionHelperMock = $this->createMock(ProductCollectionHelper::class);
        $this->curlMock = $this->createMock(Curl::class);
        $this->loggerMock = $this->createMock(CoveoLogger::class);
        $this->filesystemMock = $this->createMock(Filesystem::class);

        $objectManager = new ObjectManager($this);
        $this->streamApi = $objectManager->getObject(
            CoveoStreamApi::class,
            [
                'emailHelper' => $this->emailHelperMock,
                'configHelper' => $this->configHelperMock,
                'curl' => $this->curlMock,
                'coveoLogger' => $this->loggerMock,
                'filesystem' => $this->filesystemMock,
                'productCollectionHelper' => $this->productCollectionHelperMock
            ]
        );
    }

    /**
     * Test getOpenStream returns response body on success
     */
    public function testGetOpenStreamReturnsBodyOnSuccess()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $sourceId = 'test-source-id';
        $expectedResponse = '{"streamId":"abc123","uploadUri":"https://upload.url"}';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->emailHelperMock
            ->expects($this->never())
            ->method('sendEmail');

        $this->curlMock
            ->expects($this->once())
            ->method('setHeaders')
            ->with([
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $apiKey
            ]);

        $this->curlMock
            ->expects($this->once())
            ->method('setTimeout')
            ->with(300);

        $this->curlMock
            ->expects($this->once())
            ->method('post')
            ->with(
                $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/open',
                '{}'
            );

        $this->curlMock
            ->expects($this->once())
            ->method('getStatus')
            ->willReturn(201);

        $this->curlMock
            ->expects($this->once())
            ->method('getBody')
            ->willReturn($expectedResponse);

        $result = $this->streamApi->getOpenStream($apiUrl, $apiKey, $organizationId, $sourceId);

        $this->assertEquals($expectedResponse, $result);
    }

    /**
     * Test getOpenStream returns false on HTTP error
     */
    public function testGetOpenStreamReturnsFalseOnHttpError()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $sourceId = 'test-source-id';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->emailHelperMock
            ->expects($this->never())
            ->method('sendEmail');

        $this->curlMock
            ->method('getStatus')
            ->willReturn(401);

        $this->curlMock
            ->method('getBody')
            ->willReturn('{"error":"Unauthorized"}');

        $result = $this->streamApi->getOpenStream($apiUrl, $apiKey, $organizationId, $sourceId);

        $this->assertFalse($result);
    }

    /**
     * Test getOpenStream logs debug information when debug mode is enabled
     */
    public function testGetOpenStreamLogsInDebugMode()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key-12345';
        $organizationId = 'test-org-id';
        $sourceId = 'test-source-id';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(1);

        $expectedLogPatterns = [
            'Open Stream - Request URL',
            'Open Stream - API KEY'
        ];
        $logCallIndex = 0;

        $this->loggerMock
            ->expects($this->atLeast(3))
            ->method('info')
            ->willReturnCallback(function ($message) use (&$logCallIndex, $expectedLogPatterns) {
                if ($logCallIndex < count($expectedLogPatterns)) {
                    \PHPUnit\Framework\Assert::assertStringContainsString(
                        $expectedLogPatterns[$logCallIndex],
                        $message,
                        "Log message at index {$logCallIndex} should contain expected pattern"
                    );
                    $logCallIndex++;
                }
            });

        $this->curlMock
            ->method('getStatus')
            ->willReturn(201);

        $this->curlMock
            ->method('getBody')
            ->willReturn('{"streamId":"test"}');

        $this->streamApi->getOpenStream($apiUrl, $apiKey, $organizationId, $sourceId);
    }

    /**
     * Test getOpenStream handles exceptions and logs errors
     */
    public function testGetOpenStreamHandlesException()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $sourceId = 'test-source-id';
        $exceptionMessage = 'Connection timeout';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->curlMock
            ->method('post')
            ->willThrowException(new \Exception($exceptionMessage));

        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with($this->stringContains($exceptionMessage));

        $this->emailHelperMock
            ->expects($this->once())
            ->method('sendEmail')
            ->with($exceptionMessage, Constants::ERROR, null);

        $result = $this->streamApi->getOpenStream($apiUrl, $apiKey, $organizationId, $sourceId);

        $this->assertFalse($result);
    }

    /**
     * Test getAddUpdateStream returns true on empty response body (success)
     */
    public function testGetAddUpdateStreamReturnsTrueOnEmptyResponse()
    {
        $apiUrl = 'https://upload.url/path';
        $apiKey = 'test-api-key';
        $jsonData = '{"AddOrUpdate":[{"documentId":"123","data":{"title":"Test"}}]}';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        // resetCurlState() calls setOption twice, then the method calls it twice more
        $expectedSetOptionCalls = [
            [CURLOPT_CUSTOMREQUEST, null],   // resetCurlState
            [CURLOPT_POSTFIELDS, null],      // resetCurlState
            [CURLOPT_CUSTOMREQUEST, 'PUT'],  // actual PUT setup
            [CURLOPT_POSTFIELDS, $jsonData]  // actual PUT data
        ];
        $setOptionCallIndex = 0;

        $this->curlMock
            ->expects($this->exactly(4))
            ->method('setOption')
            ->willReturnCallback(function ($option, $value) use (&$setOptionCallIndex, $expectedSetOptionCalls) {
                \PHPUnit\Framework\Assert::assertLessThan(
                    count($expectedSetOptionCalls),
                    $setOptionCallIndex,
                    'setOption called more times than expected'
                );
                [$expectedOption, $expectedValue] = $expectedSetOptionCalls[$setOptionCallIndex++];
                \PHPUnit\Framework\Assert::assertSame($expectedOption, $option);
                \PHPUnit\Framework\Assert::assertSame($expectedValue, $value);
            });

        $this->curlMock
            ->expects($this->once())
            ->method('setHeaders')
            ->with([
                'Content-Type' => 'application/octet-stream',
                'x-amz-server-side-encryption' => 'AES256'
            ]);

        $this->curlMock
            ->expects($this->once())
            ->method('setTimeout')
            ->with(300);

        $this->curlMock
            ->method('getStatus')
            ->willReturn(200);

        $this->curlMock
            ->method('getBody')
            ->willReturn(''); // Empty response = success

        $result = $this->streamApi->getAddUpdateStream($apiUrl, $apiKey, $jsonData);

        $this->assertTrue($result);
    }

    /**
     * Test getAddUpdateStream returns false on HTTP error
     */
    public function testGetAddUpdateStreamReturnsFalseOnError()
    {
        $apiUrl = 'https://upload.url/path';
        $apiKey = 'test-api-key';
        $jsonData = '{"AddOrUpdate":[{"documentId":"123"}]}';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        // Mock filesystem for saveRequestToFile
        $directoryWriteMock = $this->createMock(\Magento\Framework\Filesystem\Directory\WriteInterface::class);
        $directoryWriteMock
            ->method('isDirectory')
            ->willReturn(true);

        $directoryWriteMock
            ->method('writeFile')
            ->willReturn(true);

        $directoryWriteMock
            ->method('getAbsolutePath')
            ->willReturn('/var/www/html/var/coveo_requests/add_update_stream_2024-01-01_120000_001_status403.json');

        $this->filesystemMock
            ->method('getDirectoryWrite')
            ->willReturn($directoryWriteMock);

        $this->curlMock
            ->method('getStatus')
            ->willReturn(403);

        $this->curlMock
            ->method('getBody')
            ->willReturn('{"error":"Forbidden"}');

        // Now error log should be called since saveRequestToFile returns a path
        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with($this->stringContains('Error response (HTTP 403)'));

        $result = $this->streamApi->getAddUpdateStream($apiUrl, $apiKey, $jsonData);

        $this->assertFalse($result);
    }

    /**
     * Test getAddUpdateStream saves request file in debug mode on success
     */
    public function testGetAddUpdateStreamSavesFileInDebugModeOnSuccess()
    {
        $apiUrl = 'https://upload.url/path';
        $apiKey = 'test-api-key';
        $jsonData = '{"AddOrUpdate":[{"documentId":"123","data":{"title":"Test"}}]}';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(1); // Debug mode enabled

        // Mock filesystem for saveRequestToFile
        $directoryWriteMock = $this->createMock(\Magento\Framework\Filesystem\Directory\WriteInterface::class);
        $directoryWriteMock
            ->expects($this->once())
            ->method('isDirectory')
            ->willReturn(true);

        $directoryWriteMock
            ->expects($this->once())
            ->method('writeFile')
            ->willReturn(true);

        $directoryWriteMock
            ->expects($this->once())
            ->method('getAbsolutePath')
            ->willReturn('/var/www/html/var/coveo_requests/add_update_stream_2024-01-01_120000_001_status200.json');

        $this->filesystemMock
            ->method('getDirectoryWrite')
            ->willReturn($directoryWriteMock);

        // Mock curl methods
        $this->curlMock
            ->method('setHeaders')
            ->willReturn(null);

        $this->curlMock
            ->method('setTimeout')
            ->willReturn(null);

        $this->curlMock
            ->method('setOption')
            ->willReturn(null);

        $this->curlMock
            ->method('get')
            ->willReturn(null);

        $this->curlMock
            ->method('getStatus')
            ->willReturn(200);

        $this->curlMock
            ->method('getBody')
            ->willReturn(''); // Empty response = success

        // Should log debug info and file save info in debug mode
        // We verify at least one call contains the file save message
        $this->loggerMock
            ->expects($this->atLeastOnce())
            ->method('info')
            ->willReturnCallback(function ($message) {
                // Allow any info message, test verifies method is called
                return null;
            });

        $result = $this->streamApi->getAddUpdateStream($apiUrl, $apiKey, $jsonData);

        $this->assertTrue($result);
    }

    /**
     * Test getAddUpdateStream handles exception
     */
    public function testGetAddUpdateStreamHandlesException()
    {
        $apiUrl = 'https://upload.url/path';
        $apiKey = 'test-api-key';
        $jsonData = '{"AddOrUpdate":[]}';
        $exceptionMessage = 'Network error';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        // Mock filesystem for exception handler that tries to save file
        $directoryWriteMock = $this->createMock(\Magento\Framework\Filesystem\Directory\WriteInterface::class);
        $directoryWriteMock
            ->method('isDirectory')
            ->willReturn(true);

        $this->filesystemMock
            ->method('getDirectoryWrite')
            ->willReturn($directoryWriteMock);

        $this->curlMock
            ->method('get')
            ->willThrowException(new \Exception($exceptionMessage));

        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with($this->stringContains($exceptionMessage));

        $this->emailHelperMock
            ->expects($this->once())
            ->method('sendEmail')
            ->with($exceptionMessage, Constants::ERROR, null);

        $result = $this->streamApi->getAddUpdateStream($apiUrl, $apiKey, $jsonData);

        $this->assertFalse($result);
    }

    /**
     * Test getCloseStream returns true on success
     */
    public function testGetCloseStreamReturnsTrueOnSuccess()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $sourceId = 'test-source-id';
        $streamId = 'stream-123';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        // resetCurlState() calls setOption twice, then the method calls it once more
        $expectedSetOptionCalls = [
            [CURLOPT_CUSTOMREQUEST, null],  // resetCurlState
            [CURLOPT_POSTFIELDS, null],     // resetCurlState
            [CURLOPT_CUSTOMREQUEST, 'POST'] // actual POST setup
        ];
        $setOptionCallIndex = 0;

        $this->curlMock
            ->expects($this->exactly(3))
            ->method('setOption')
            ->willReturnCallback(function ($option, $value) use (&$setOptionCallIndex, $expectedSetOptionCalls) {
                \PHPUnit\Framework\Assert::assertSame(
                    $expectedSetOptionCalls[$setOptionCallIndex][0],
                    $option,
                    'Unexpected CURLOPT option passed to setOption()'
                );
                \PHPUnit\Framework\Assert::assertSame(
                    $expectedSetOptionCalls[$setOptionCallIndex][1],
                    $value,
                    'Unexpected CURLOPT value passed to setOption()'
                );
                $setOptionCallIndex++;
            });

        $this->curlMock
            ->expects($this->once())
            ->method('setHeaders')
            ->with([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json'
            ]);

        $this->curlMock
            ->expects($this->once())
            ->method('setTimeout')
            ->with(300);

        $this->curlMock
            ->expects($this->once())
            ->method('get')
            ->with($apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/' . $streamId . '/close');

        $this->curlMock
            ->method('getStatus')
            ->willReturn(200);

        $this->curlMock
            ->method('getBody')
            ->willReturn('{"status":"success"}');

        $result = $this->streamApi->getCloseStream($apiUrl, $apiKey, $organizationId, $sourceId, $streamId);

        $this->assertTrue($result);
    }

    /**
     * Test getCloseStream returns true on 202 Accepted status
     */
    public function testGetCloseStreamAccepts202Status()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $sourceId = 'test-source-id';
        $streamId = 'stream-123';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->curlMock
            ->method('getStatus')
            ->willReturn(202);

        $result = $this->streamApi->getCloseStream($apiUrl, $apiKey, $organizationId, $sourceId, $streamId);

        $this->assertTrue($result);
    }

    /**
     * Test getCloseStream returns false on error
     */
    public function testGetCloseStreamReturnsFalseOnError()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $sourceId = 'test-source-id';
        $streamId = 'stream-123';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(1);

        $this->curlMock
            ->method('getStatus')
            ->willReturn(400);

        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with($this->stringContains('Failed with status: 400'));

        $result = $this->streamApi->getCloseStream($apiUrl, $apiKey, $organizationId, $sourceId, $streamId);

        $this->assertFalse($result);
    }

    /**
     * Test getCloseStream handles exception
     */
    public function testGetCloseStreamHandlesException()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $sourceId = 'test-source-id';
        $streamId = 'stream-123';
        $exceptionMessage = 'Connection timeout';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->curlMock
            ->method('get')
            ->willThrowException(new \Exception($exceptionMessage));

        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with($this->stringContains($exceptionMessage));

        $this->emailHelperMock
            ->expects($this->once())
            ->method('sendEmail')
            ->with($exceptionMessage, Constants::ERROR, null);

        $result = $this->streamApi->getCloseStream($apiUrl, $apiKey, $organizationId, $sourceId, $streamId);

        $this->assertFalse($result);
    }

    /**
     * Test getChunkForStream returns response body on success
     */
    public function testGetChunkForStreamReturnsBodyOnSuccess()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $sourceId = 'test-source-id';
        $streamId = 'stream-123';
        $expectedResponse = '{"uploadUri":"https://upload.url/chunk"}';
        $expectedUrl = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/' . $streamId . '/chunk';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        // resetCurlState() calls setOption twice, then the method calls it once more
        $expectedSetOptionCalls = [
            [CURLOPT_CUSTOMREQUEST, null],  // resetCurlState
            [CURLOPT_POSTFIELDS, null],     // resetCurlState
            [CURLOPT_CUSTOMREQUEST, 'POST'] // actual POST setup
        ];
        $setOptionCallIndex = 0;

        $this->curlMock
            ->expects($this->exactly(3))
            ->method('setOption')
            ->willReturnCallback(function ($option, $value) use (&$setOptionCallIndex, $expectedSetOptionCalls) {
                \PHPUnit\Framework\Assert::assertSame(
                    $expectedSetOptionCalls[$setOptionCallIndex][0],
                    $option
                );
                \PHPUnit\Framework\Assert::assertSame(
                    $expectedSetOptionCalls[$setOptionCallIndex][1],
                    $value
                );
                $setOptionCallIndex++;
            });

        $this->curlMock
            ->expects($this->once())
            ->method('setHeaders')
            ->with([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json'
            ]);

        $this->curlMock
            ->expects($this->once())
            ->method('setTimeout')
            ->with(300);

        $this->curlMock
            ->expects($this->once())
            ->method('get')
            ->with($expectedUrl);

        $this->curlMock
            ->method('getStatus')
            ->willReturn(200);

        $this->curlMock
            ->method('getBody')
            ->willReturn($expectedResponse);

        $result = $this->streamApi->getChunkForStream($apiUrl, $apiKey, $organizationId, $sourceId, $streamId);

        $this->assertEquals($expectedResponse, $result);
    }

    /**
     * Test getChunkForStream returns body even on non-200 status (for rate limiting)
     */
    public function testGetChunkForStreamReturnsBodyOnRateLimitError()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $sourceId = 'test-source-id';
        $streamId = 'stream-123';
        $errorResponse = '{"errorCode":"TooManyRequests","message":"Rate limit exceeded"}';
        $expectedUrl = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/' . $streamId . '/chunk';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->curlMock
            ->expects($this->once())
            ->method('setHeaders')
            ->with([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json'
            ]);

        $this->curlMock
            ->expects($this->once())
            ->method('setTimeout')
            ->with(300);

        $this->curlMock
            ->expects($this->once())
            ->method('get')
            ->with($expectedUrl);

        $this->curlMock
            ->method('getStatus')
            ->willReturn(429);

        $this->curlMock
            ->method('getBody')
            ->willReturn($errorResponse);

        // Should return the error response so caller can handle it
        $result = $this->streamApi->getChunkForStream($apiUrl, $apiKey, $organizationId, $sourceId, $streamId);

        $this->assertEquals($errorResponse, $result);
    }

    /**
     * Test getChunkForStream returns false on empty response with error status
     */
    public function testGetChunkForStreamReturnsFalseOnEmptyErrorResponse()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $sourceId = 'test-source-id';
        $streamId = 'stream-123';
        $expectedUrl = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/' . $streamId . '/chunk';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(1);

        $this->curlMock
            ->expects($this->once())
            ->method('setHeaders')
            ->with([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json'
            ]);

        $this->curlMock
            ->expects($this->once())
            ->method('setTimeout')
            ->with(300);

        $this->curlMock
            ->expects($this->once())
            ->method('get')
            ->with($expectedUrl);

        $this->curlMock
            ->method('getStatus')
            ->willReturn(500);

        $this->curlMock
            ->method('getBody')
            ->willReturn('');

        $this->loggerMock
            ->expects($this->atLeastOnce())
            ->method('error');

        $result = $this->streamApi->getChunkForStream($apiUrl, $apiKey, $organizationId, $sourceId, $streamId);

        $this->assertFalse($result);
    }

    /**
     * Test getChunkForStream handles exception and sends email
     */
    public function testGetChunkForStreamHandlesException()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $sourceId = 'test-source-id';
        $streamId = 'stream-123';
        $exceptionMessage = 'Connection timeout';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->curlMock
            ->method('get')
            ->willThrowException(new \Exception($exceptionMessage));

        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with($this->stringContains($exceptionMessage));

        $this->emailHelperMock
            ->expects($this->once())
            ->method('sendEmail')
            ->with($exceptionMessage, Constants::ERROR, null);

        $result = $this->streamApi->getChunkForStream($apiUrl, $apiKey, $organizationId, $sourceId, $streamId);

        $this->assertFalse($result);
    }

    // ==========================================
    // getOpenFileContainer Tests
    // ==========================================

    /**
     * Test getOpenFileContainer returns response body on success
     */
    public function testGetOpenFileContainerReturnsResponseOnSuccess()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $expectedUrl = $apiUrl . 'organizations/' . $organizationId . '/files?useVirtualHostedStyleUrl=true';
        $expectedResponse = '{"uploadUri":"https://s3.amazonaws.com/upload","fileId":"file-123"}';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->configHelperMock
            ->method('getEnableEmailDelta')
            ->willReturn(0);

        $this->curlMock
            ->expects($this->once())
            ->method('setHeaders')
            ->with([
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $apiKey
            ]);

        $this->curlMock
            ->expects($this->once())
            ->method('setTimeout')
            ->with(300);

        $this->curlMock
            ->expects($this->once())
            ->method('post')
            ->with($expectedUrl, '[]');

        $this->curlMock
            ->method('getBody')
            ->willReturn($expectedResponse);

        $this->curlMock
            ->method('getStatus')
            ->willReturn(200);

        $result = $this->streamApi->getOpenFileContainer($apiUrl, $apiKey, $organizationId);

        $this->assertEquals($expectedResponse, $result);
    }

    /**
     * Test getOpenFileContainer sends success email when delta email is enabled
     */
    public function testGetOpenFileContainerSendsEmailWhenDeltaEnabled()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $expectedResponse = '{"uploadUri":"https://s3.amazonaws.com/upload","fileId":"file-123"}';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->configHelperMock
            ->method('getEnableEmailDelta')
            ->willReturn(1);

        $this->curlMock
            ->method('getBody')
            ->willReturn($expectedResponse);

        $this->curlMock
            ->method('getStatus')
            ->willReturn(200);

        // Should send success email when EnableEmailDelta is 1
        $this->emailHelperMock
            ->expects($this->once())
            ->method('sendEmail')
            ->with('Open File Container : ' . $expectedResponse, Constants::SUCCESS, null);

        $result = $this->streamApi->getOpenFileContainer($apiUrl, $apiKey, $organizationId);

        $this->assertEquals($expectedResponse, $result);
    }

    /**
     * Test getOpenFileContainer handles exception and sends error email
     */
    public function testGetOpenFileContainerHandlesException()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $exceptionMessage = 'Network error';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->configHelperMock
            ->method('getEnableEmailDelta')
            ->willReturn(0);

        $this->curlMock
            ->method('post')
            ->willThrowException(new \Exception($exceptionMessage));

        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with($exceptionMessage);

        $this->emailHelperMock
            ->expects($this->once())
            ->method('sendEmail')
            ->with($exceptionMessage, Constants::ERROR, null);

        $result = $this->streamApi->getOpenFileContainer($apiUrl, $apiKey, $organizationId);

        $this->assertNull($result);
    }

    // ==========================================
    // getFileUpdateContainer Tests
    // ==========================================

    /**
     * Test getFileUpdateContainer returns true on empty response (success)
     */
    public function testGetFileUpdateContainerReturnsTrueOnEmptyResponse()
    {
        $apiUrl = 'https://s3.amazonaws.com/upload-url';
        $jsonData = '{"addOrUpdate":[{"documentId":"doc1"}]}';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->curlMock
            ->expects($this->once())
            ->method('setHeaders')
            ->with([
                'Content-Type' => 'application/octet-stream',
                'x-amz-server-side-encryption' => 'AES256'
            ]);

        $this->curlMock
            ->expects($this->once())
            ->method('setTimeout')
            ->with(300);

        $this->curlMock
            ->expects($this->once())
            ->method('get')
            ->with($apiUrl);

        $this->curlMock
            ->method('getBody')
            ->willReturn('');

        $this->curlMock
            ->method('getStatus')
            ->willReturn(200);

        $result = $this->streamApi->getFileUpdateContainer($apiUrl, $jsonData);

        $this->assertTrue($result);
    }

    /**
     * Test getFileUpdateContainer returns false on non-empty response
     */
    public function testGetFileUpdateContainerReturnsFalseOnNonEmptyResponse()
    {
        $apiUrl = 'https://s3.amazonaws.com/upload-url';
        $jsonData = '{"addOrUpdate":[{"documentId":"doc1"}]}';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->curlMock
            ->method('getBody')
            ->willReturn('{"error":"some error"}');

        $this->curlMock
            ->method('getStatus')
            ->willReturn(200);

        $result = $this->streamApi->getFileUpdateContainer($apiUrl, $jsonData);

        $this->assertFalse($result);
    }

    /**
     * Test getFileUpdateContainer returns true on error status with empty body
     * 
     * Note: The implementation considers empty body as success regardless of HTTP status.
     * S3 returns empty body on success, so this is the expected behavior for the 
     * File Container upload endpoint. The status code is logged separately if file save works.
     */
    public function testGetFileUpdateContainerReturnsTrueOnErrorStatusWithEmptyBody()
    {
        $apiUrl = 'https://s3.amazonaws.com/upload-url';
        $jsonData = '{"addOrUpdate":[{"documentId":"doc1"}]}';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->curlMock
            ->method('getBody')
            ->willReturn('');

        $this->curlMock
            ->method('getStatus')
            ->willReturn(500);

        // Mock filesystem for saveRequestToFile call (status >= 400 triggers save)
        $directoryWriteMock = $this->createMock(\Magento\Framework\Filesystem\Directory\WriteInterface::class);
        $directoryWriteMock->method('isDirectory')->willReturn(true);
        $directoryWriteMock->method('getAbsolutePath')->willReturn('/var/www/html/var/coveo_requests/test.json');
        $this->filesystemMock
            ->method('getDirectoryWrite')
            ->willReturn($directoryWriteMock);

        // Error log is called when file is saved for error status
        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with($this->stringContains('Error response (HTTP 500)'));

        // Implementation returns true if body is empty, regardless of HTTP status
        $result = $this->streamApi->getFileUpdateContainer($apiUrl, $jsonData);

        $this->assertTrue($result);
    }

    /**
     * Test getFileUpdateContainer handles exception and sends error email
     */
    public function testGetFileUpdateContainerHandlesException()
    {
        $apiUrl = 'https://s3.amazonaws.com/upload-url';
        $jsonData = '{"addOrUpdate":[{"documentId":"doc1"}]}';
        $exceptionMessage = 'Upload failed';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->curlMock
            ->method('get')
            ->willThrowException(new \Exception($exceptionMessage));

        // Mock filesystem for saveRequestToFile call in exception handler
        $directoryWriteMock = $this->createMock(\Magento\Framework\Filesystem\Directory\WriteInterface::class);
        $directoryWriteMock->method('isDirectory')->willReturn(true);
        $this->filesystemMock
            ->method('getDirectoryWrite')
            ->willReturn($directoryWriteMock);

        $this->loggerMock
            ->expects($this->atLeastOnce())
            ->method('error');

        $this->emailHelperMock
            ->expects($this->once())
            ->method('sendEmail')
            ->with($exceptionMessage, Constants::ERROR, null);

        $result = $this->streamApi->getFileUpdateContainer($apiUrl, $jsonData);

        $this->assertFalse($result);
    }

    // ==========================================
    // getCloseFileContainer Tests
    // ==========================================

    /**
     * Test getCloseFileContainer returns response body on success
     */
    public function testGetCloseFileContainerReturnsResponseOnSuccess()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $fileId = 'file-123';
        $sourceId = 'source-456';
        $expectedUrl = $apiUrl . 'organizations/' . $organizationId . '/sources/' . $sourceId . '/stream/update?fileId=' . $fileId;
        $expectedResponse = '{"orderingId":"order-789"}';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->configHelperMock
            ->method('getEnableEmailDelta')
            ->willReturn(0);

        $this->curlMock
            ->expects($this->once())
            ->method('setHeaders')
            ->with([
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $apiKey
            ]);

        $this->curlMock
            ->expects($this->once())
            ->method('setTimeout')
            ->with(300);

        $this->curlMock
            ->expects($this->once())
            ->method('get')
            ->with($expectedUrl);

        $this->curlMock
            ->method('getBody')
            ->willReturn($expectedResponse);

        $result = $this->streamApi->getCloseFileContainer($apiUrl, $apiKey, $organizationId, $fileId, $sourceId);

        $this->assertEquals($expectedResponse, $result);
    }

    /**
     * Test getCloseFileContainer sends success email when delta email is enabled
     */
    public function testGetCloseFileContainerSendsEmailWhenDeltaEnabled()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $fileId = 'file-123';
        $sourceId = 'source-456';
        $expectedResponse = '{"orderingId":"order-789"}';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->configHelperMock
            ->method('getEnableEmailDelta')
            ->willReturn(1);

        $this->curlMock
            ->method('getBody')
            ->willReturn($expectedResponse);

        // Should send success email when EnableEmailDelta is 1
        $this->emailHelperMock
            ->expects($this->once())
            ->method('sendEmail')
            ->with('Delta sync done successfully.', Constants::SUCCESS, null);

        $result = $this->streamApi->getCloseFileContainer($apiUrl, $apiKey, $organizationId, $fileId, $sourceId);

        $this->assertEquals($expectedResponse, $result);
    }

    /**
     * Test getCloseFileContainer handles exception and sends error email
     */
    public function testGetCloseFileContainerHandlesException()
    {
        $apiUrl = 'https://api.cloud.coveo.com/push/v1/';
        $apiKey = 'test-api-key';
        $organizationId = 'test-org-id';
        $fileId = 'file-123';
        $sourceId = 'source-456';
        $exceptionMessage = 'Close failed';

        $this->productCollectionHelperMock
            ->method('getDebugMode')
            ->willReturn(0);

        $this->configHelperMock
            ->method('getEnableEmailDelta')
            ->willReturn(0);

        $this->curlMock
            ->method('get')
            ->willThrowException(new \Exception($exceptionMessage));

        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with($exceptionMessage);

        $this->emailHelperMock
            ->expects($this->once())
            ->method('sendEmail')
            ->with($exceptionMessage, Constants::ERROR, null);

        $result = $this->streamApi->getCloseFileContainer($apiUrl, $apiKey, $organizationId, $fileId, $sourceId);

        $this->assertNull($result);
    }
}
