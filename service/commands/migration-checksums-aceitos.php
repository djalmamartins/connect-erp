<?php

// Versões antigas de migrations que mudaram só nos comentários (o SQL é o mesmo), ADR 0802.
// Quem aplicou a versão antiga recebia "Migration alterada depois de aplicada" e o lab parava.
// O database-migrate.php aceita estas somas antigas e grava a soma atual no lugar.
// Só entra aqui migration cujo SQL sem as linhas de comentário (--) é idêntico ao atual.
return [
    // ADR do Talk renumerado no comentário: 0744 → 0745 → 0759.
    '20261201_1900_talk_staff_sessions.sql' => [
        '7f4151af5f6af7deec6a566227e80ecad4b6bc01a93391ab81f66f75127d445c',
        '7027ec08b42c1ea5d0731909ce78b868c98d560537e72c17ba4f24391593e45d',
    ],
];
