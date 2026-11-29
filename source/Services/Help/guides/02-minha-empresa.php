<?php

declare(strict_types=1);

/*
 * Explicações das telas (ADR 0309) da Minha empresa (ADR 0703): o financeiro da própria Connect.
 * Conferido no código: Source\Services\Erp\CompanyFinance e Source\Controllers\Erp\Connect\CompanyFinanceScreens.
 */

$separate = 'É o dinheiro da própria Connect, separado do dinheiro dos condomínios: nada daqui aparece no financeiro, na prestação de contas nem no app do morador.';
$access = 'Só o Administrador global, com acesso a todos os condomínios, abre estas telas.';

return [
    'CN-016' => [
        'faz' => 'Mostra o financeiro da própria Connect no mês: quanto entrou, quanto saiu, quanto sobrou, o que ainda falta receber e pagar, os totais por categoria, o que precisa de atenção e os últimos 6 meses.',
        'por_tras' => [
            'Ao abrir o mês, o sistema cria sozinho as contas das contas fixas ativas e as entradas dos honorários ativos, sem repetir. Isso vai só até o mês seguinte ao atual.',
            'Entrou e saiu contam só o que foi marcado como recebido ou pago. Lançamentos cancelados não entram em nenhum total.',
            'Conta sem valor (luz e água, quando o valor varia) aparece em "Precisa de atenção" até alguém confirmar o valor.',
            $separate,
            $access,
        ],
    ],
    'CN-017' => [
        'faz' => 'Lista as entradas e saídas do mês da Connect. Os honorários dos condomínios e as contas fixas aparecem sozinhos; aqui você confirma o valor, marca o que foi pago ou recebido e lança uma receita ou despesa avulsa.',
        'por_tras' => [
            'O mês de cada lançamento é o mês do vencimento. Mudar o vencimento para outro mês muda o lançamento de mês.',
            'Saída com "Repetir todo mês" vira uma conta fixa no dia do vencimento, e os próximos meses aparecem sozinhos. Mudar o lançamento de um mês vale só para aquele mês: mudar a conta fixa depois não desfaz essa mudança.',
            'O honorário acompanha o valor do contrato enquanto estiver em aberto. Se o contrato deixa de estar ativo, o honorário em aberto do mês é cancelado.',
            'Um lançamento pago não muda: desfaça o pagamento antes. Cancelar pede o motivo, e a conta fixa ou o honorário cancelado não volta a aparecer naquele mês.',
            'Toda gravação entra no histórico (auditoria).',
            $access,
        ],
    ],
    'CN-018' => [
        'faz' => 'Guarda as contas que a Connect paga todo mês, como aluguel, Cemig, Copasa, telefone, contador, folha e os impostos, com o valor, o dia de vencimento e a forma de pagamento. Cada conta ativa vira a conta do mês em Entradas e saídas.',
        'por_tras' => [
            'A conta de valor que varia nasce todo mês sem valor, para confirmar quando a fatura chegar.',
            'Vencimento no dia 29, 30 ou 31 cai no último dia dos meses mais curtos.',
            'Mudar a conta atualiza as contas em aberto deste mês em diante, menos as que foram mudadas à mão só naquele mês. Pausar ou encerrar cancela as em aberto desses meses; as já pagas ficam como estão.',
            'Os nomes sugeridos são de Minas Gerais e servem só de ajuda: cada imposto é cadastrado conforme a guia que a Connect recebe.',
            $access,
        ],
    ],
];
