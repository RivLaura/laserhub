<?php

namespace App\Services\Ai\Providers;

use Closure;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\CurlFactory;
use GuzzleHttp\Handler\CurlFactoryInterface;
use GuzzleHttp\Handler\EasyHandle;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\RequestInterface;

/**
 * One factory per document request. CurlHandler uses it again on an internal resend.
 */
final class DocumentCurlFactory implements CurlFactoryInterface
{
    private ?int $deadline = null;

    public function __construct(
        private readonly CurlFactoryInterface $factory = new CurlFactory(3),
        private readonly ?Closure $clock = null,
    ) {}

    /**
     * @param  array<string, mixed>  $options
     */
    public function create(RequestInterface $request, array $options): EasyHandle
    {
        $now = $this->clock === null ? hrtime(true) : ($this->clock)();
        $this->deadline ??= $now + (int) ($options[RequestOptions::TIMEOUT] * 1_000_000_000);
        $milliseconds = intdiv($this->deadline - $now, 1_000_000);

        if ($milliseconds <= 0) {
            throw new ConnectException('cURL error 28: document embedding deadline exceeded.', $request);
        }

        $options[RequestOptions::TIMEOUT] = $milliseconds / 1000;

        return $this->factory->create($request, $options);
    }

    public function release(EasyHandle $easy): void
    {
        $this->factory->release($easy);
    }
}
