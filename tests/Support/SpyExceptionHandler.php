<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Support;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Throwable;

/**
 * Collects reported exceptions so tests can assert the dual-channel contract
 * (diagnostics event PLUS ExceptionHandler::report) without a booted app.
 */
final class SpyExceptionHandler implements ExceptionHandler
{
    /**
     * @var list<Throwable>
     */
    public array $reported = [];

    public function report(Throwable $e): void
    {
        $this->reported[] = $e;
    }

    public function shouldReport(Throwable $e): bool
    {
        return true;
    }

    public function render($request, Throwable $e): never
    {
        throw $e;
    }

    public function renderForConsole($output, Throwable $e): void {}
}
