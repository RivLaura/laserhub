<?php

use App\Services\Ai\Providers\DocumentCurlFactory;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\CurlFactory;
use GuzzleHttp\Handler\CurlFactoryInterface;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\Handler\EasyHandle;
use GuzzleHttp\Psr7\Request;

afterEach(fn () => Mockery::close());

test('las transferencias de un documento comparten un plazo y conservan el límite de conexión', function () {
    $clock = 1_000_000_000;
    $request = new Request('POST', 'http://synthetic.invalid/embed');
    $options = ['timeout' => 2, 'connect_timeout' => 1];
    $first = new EasyHandle;
    $second = new EasyHandle;
    $delegate = Mockery::mock(CurlFactoryInterface::class);
    $delegate->shouldReceive('create')->once()->with($request, ['timeout' => 2, 'connect_timeout' => 1])->andReturn($first);
    $delegate->shouldReceive('create')->once()->with($request, ['timeout' => 0.15, 'connect_timeout' => 1])->andReturn($second);
    $delegate->shouldReceive('release')->once()->with($first);
    $factory = new DocumentCurlFactory($delegate, function () use (&$clock): int {
        return $clock;
    });

    expect($factory->create($request, $options))->toBe($first);
    $factory->release($first);
    $clock += 1_850_000_000;
    expect($factory->create($request, $options))->toBe($second);
});

test('el reenvío interno de Guzzle no abre otra transferencia al agotarse el plazo', function () {
    $clock = 1_000_000_000;
    $request = new Request('POST', 'http://synthetic.invalid/embed', body: '{}');
    $nativeFactory = new CurlFactory(0);
    $delegate = Mockery::mock(CurlFactoryInterface::class);
    $delegate->shouldReceive('create')->once()->andReturnUsing($nativeFactory->create(...));
    $delegate->shouldReceive('release')->once()->andReturnUsing($nativeFactory->release(...));
    $factory = new DocumentCurlFactory($delegate, function () use (&$clock): int {
        return $clock;
    });
    $handler = new CurlHandler(['handle_factory' => $factory]);
    $transfer = $factory->create($request, ['timeout' => 2, 'connect_timeout' => 1]);

    $transfer->errno = 65;
    $clock += 1_999_500_000;

    expect(fn () => CurlFactory::finish($handler, $transfer, $factory))
        ->toThrow(ConnectException::class, 'cURL error 28');
});
