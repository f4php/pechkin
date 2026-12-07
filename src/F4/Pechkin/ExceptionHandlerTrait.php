<?php

declare(strict_types=1);

namespace F4\Pechkin;

use Closure,
    InvalidArgumentException,
    Throwable
;

use F4\Pechkin\{
    Context,
};

use function is_a;

trait ExceptionHandlerTrait
{
    protected array $exceptionHandlers = [];
    public function addExceptionHandler(string $exceptionClassName, Closure $exceptionHandler): static
    {
        if (!is_a(object_or_class: $exceptionClassName, class: Throwable::class, allow_string: true)) {
            throw new InvalidArgumentException(message: "{$exceptionClassName} is not throwable");
        }
        if (isset($this->exceptionHandlers[$exceptionClassName])) {
            throw new InvalidArgumentException(message: "{$exceptionClassName} handler is already set");
        }
        $this->exceptionHandlers[$exceptionClassName] = $exceptionHandler;
        return $this;
    }
    /**
     * The handler registered for exactly this exception class, or null.
     */
    public function getExceptionHandler(string $exceptionClass): ?Closure
    {
        return $this->exceptionHandlers[$exceptionClass] ?? null;
    }
    /**
     * Every handler, keyed by the exception class it was registered for, in registration order.
     *
     * @return array<class-string<Throwable>, Closure>
     */
    public function getExceptionHandlers(): array
    {
        return $this->exceptionHandlers;
    }
    public function onException(string $exceptionClassName, Closure $exceptionHandler): static
    {
        return $this->addExceptionHandler(exceptionClassName: $exceptionClassName, exceptionHandler: $exceptionHandler);
    }
    public function processException(Throwable $exception, Context $context): mixed
    {
        foreach ($this->exceptionHandlers as $className => $handler) {
            if ($exception instanceof $className) {
                return ($handler)($exception, $context);
            }
        }
        throw $exception;
    }
}
