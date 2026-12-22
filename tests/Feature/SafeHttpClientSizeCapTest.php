<?php

namespace Tests\Feature;

use App\Exceptions\ResponseTooLargeException;
use App\Services\Fetching\HostResolver;
use App\Services\Fetching\IpGuard;
use App\Services\Fetching\SafeHttpClient;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The size cap against a real server, which Http::fake() cannot show.
 *
 * @since 0.22.0
 */
class SafeHttpClientSizeCapTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function bodies(): array
    {
        return ['no Content-Length' => ['/streamed'], 'compressed' => ['/gzip']];
    }

    /**
     * @since 0.22.0
     */
    #[DataProvider('bodies')]
    public function test_an_oversized_body_is_reported_as_too_large(string $path): void
    {
        // A real request, to the loopback server started here.
        Http::preventStrayRequests(false);
        $router = tempnam(sys_get_temp_dir(), 'docket-router');
        file_put_contents($router, <<<'PHP'
            <?php
            if ($_SERVER['REQUEST_URI'] === '/gzip') {
                header('Content-Encoding: gzip');
                echo gzencode(str_repeat('a', 1024 * 1024));
            } else {
                for ($i = 0; $i < 64; $i++) {
                    echo str_repeat('a', 4096);
                    flush();
                }
            }
            PHP);

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $server = new Process([PHP_BINARY, '-S', "127.0.0.1:{$port}", $router]);
        $server->start();

        try {
            $up = false;

            for ($i = 0; $i < 100 && ! ($up = @fsockopen('127.0.0.1', $port)); $i++) {
                usleep(50000);
            }

            $this->assertNotFalse($up, 'The test server did not start.');
            fclose($up);

            // send() is what runs after the address check, which would refuse a loopback server.
            $client = new class(app(HostResolver::class), app(IpGuard::class)) extends SafeHttpClient
            {
                public function raw(string $url, int $port, int $maxBytes): Response
                {
                    return $this->send($url, '127.0.0.1', $port, '127.0.0.1', '*/*', $maxBytes, 5);
                }
            };

            $this->expectException(ResponseTooLargeException::class);
            $client->raw("http://127.0.0.1:{$port}{$path}", $port, 64 * 1024);
        } finally {
            $server->stop();
            unlink($router);
        }
    }
}
