<?php

declare(strict_types=1);

namespace Source\Services\Erp\Nfse;

/** Falta dado para emitir a nota (ADR 0764): a nota fica "bloqueada" com a mensagem e a próxima rodada tenta de novo. */
final class NfseMissingData extends \RuntimeException
{
}
