<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Tests;

use Http\Mock\Client as MockClient;
use Sevj\HubSpot\HubSpot;
use Sevj\HubSpot\Runtime\Auth\NoAuth;
use Sevj\HubSpot\Runtime\File;

final class RequestBodiesTest extends TestCase
{
    public function testUploadSendsMultipartWithFileAndJsonOptions(): void
    {
        $this->queue(201, ['id' => '1', 'createdAt' => '2026-11-02T10:00:00Z', 'updatedAt' => '2026-11-02T10:00:00Z', 'archived' => false]);
        $path = tempnam(sys_get_temp_dir(), 'hs');
        file_put_contents($path, "col1,col2\n1,2\n");

        try {
            $this->hubspot->latest()->files()->files()->upload(
                file: File::fromPath($path, 'data.csv', 'text/csv'),
                folderPath: '/imports',
                options: ['access' => 'PRIVATE'],
            );
        } catch (\Sevj\HubSpot\Runtime\Exception\HydrationException) {
            // The fake response is minimal; only the request matters here.
        } finally {
            unlink($path);
        }

        $request = $this->lastRequest();
        self::assertMatchesRegularExpression('#^multipart/form-data; boundary=(\S+)$#', $request->getHeaderLine('Content-Type'));
        preg_match('#boundary=(\S+)#', $request->getHeaderLine('Content-Type'), $m);
        $body = (string) $request->getBody();

        self::assertStringContainsString("--{$m[1]}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"data.csv\"\r\nContent-Type: text/csv\r\n\r\ncol1,col2\n1,2\n\r\n", $body);
        self::assertStringContainsString("Content-Disposition: form-data; name=\"folderPath\"\r\n\r\n/imports\r\n", $body);
        self::assertStringContainsString("Content-Disposition: form-data; name=\"options\"\r\nContent-Type: application/json\r\n\r\n{\"access\":\"PRIVATE\"}\r\n", $body);
        self::assertStringNotContainsString('name="fileName"', $body, 'unset fields are not sent');
        self::assertStringEndsWith("--{$m[1]}--\r\n", $body);
    }

    public function testImportAcceptsSeveralFiles(): void
    {
        $this->queue(200, []);

        try {
            $this->hubspot->latest()->crm()->imports()->create(
                files: [File::fromString('a', 'contacts.csv', 'text/csv'), File::fromString('b', 'companies.csv', 'text/csv')],
                importRequest: ['name' => 'Import'],
            );
        } catch (\Sevj\HubSpot\Runtime\Exception\HydrationException) {
        }

        $body = (string) $this->lastRequest()->getBody();
        self::assertSame(2, substr_count($body, 'name="files"'));
        self::assertStringContainsString('filename="companies.csv"', $body);
    }

    public function testOauthTokenIsFormEncodedWithoutBearer(): void
    {
        $http = new MockClient();
        $http->addResponse(new \Nyholm\Psr7\Response(200, [], '{}'));
        $oauth = HubSpot::client(new NoAuth(), $http)->latest()->auth()->oauth();

        try {
            $oauth->createToken(grantType: 'refresh_token', refreshToken: 'r/t', clientId: 'id', clientSecret: 's');
        } catch (\Sevj\HubSpot\Runtime\Exception\HydrationException) {
        }

        $request = $http->getLastRequest();
        self::assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
        self::assertSame('client_id=id&client_secret=s&grant_type=refresh_token&refresh_token=r%2Ft', (string) $request->getBody());
        self::assertFalse($request->hasHeader('Authorization'));
    }

    public function testSourceCodePathKeepsItsSlashes(): void
    {
        $this->queue(200, []);

        try {
            $this->hubspot->latest()->cms()->sourceCode()->validateContent('draft', 'my theme/templates/page.html', file: File::fromString('<html>', 'page.html', 'text/html'));
        } catch (\Sevj\HubSpot\Runtime\Exception\HydrationException) {
        }

        self::assertSame('/cms/source-code/2026-09/draft/validate/my%20theme/templates/page.html', $this->lastRequest()->getUri()->getPath());
    }

    public function testTextPlainBody(): void
    {
        $this->queue(200, []);

        try {
            $this->hubspot->latest()->automation()->actionsV4()->createFunction(123, 'def', 'PRE_ACTION_EXECUTION', 'exports.main = () => {}');
        } catch (\Sevj\HubSpot\Runtime\Exception\HydrationException) {
        }

        $request = $this->lastRequest();
        self::assertSame('text/plain; charset=utf-8', $request->getHeaderLine('Content-Type'));
        self::assertSame('exports.main = () => {}', (string) $request->getBody());
    }
}
