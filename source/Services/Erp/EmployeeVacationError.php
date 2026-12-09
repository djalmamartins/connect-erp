<?php

declare(strict_types=1);

namespace Source\Services\Erp;

/** Erro das férias dos funcionários (ADR 0809) com o código HTTP e o código que a tela e a API mostram. */
final class EmployeeVacationError extends \RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        public readonly array $extra = []
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $what = 'Registro'): self
    {
        return new self('not_found', "{$what} não encontrado no seu escopo.", 404);
    }
}
